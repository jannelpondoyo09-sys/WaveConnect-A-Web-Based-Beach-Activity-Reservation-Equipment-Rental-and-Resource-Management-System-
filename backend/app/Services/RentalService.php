<?php

namespace App\Services;

use App\Enums\EquipmentCondition;
use App\Enums\RentalStatus;
use App\Enums\Role;
use App\Models\RentalItem;
use App\Models\RentalTransaction;
use App\Models\User;
use App\Repositories\EquipmentRepository;
use App\Repositories\RentalRepository;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

class RentalService
{
    public function __construct(
        private readonly EquipmentRepository $equipment,
        private readonly RentalRepository $rentals,
        private readonly NotificationDeliveryService $notifications,
    ) {}

    /**
     * @param  array{items:list<array{equipment_id:int,quantity:int}>, due_at:string}  $attributes
     */
    public function request(User $user, array $attributes): RentalTransaction
    {
        return DB::transaction(function () use ($user, $attributes): RentalTransaction {
            $rental = $this->createRental($attributes, $user->id);
            $this->notifications->sendToRole(
                Role::Staff,
                'rental.requested',
                'New rental request',
                'A customer submitted rental request #'.$rental->id.'.',
                '/staff/equipment',
                'equipment',
                'rental',
                $rental->id,
                dedupeKey: 'rental-requested:'.$rental->id,
            );

            return $rental;
        }, attempts: 3);
    }

    /**
     * @param  array{items:list<array{equipment_id:int,quantity:int}>, due_at:string, customer_id?:int, customer_name?:string, phone?:string}  $attributes
     */
    public function createStaffCheckout(User $staff, array $attributes): RentalTransaction
    {
        return DB::transaction(function () use ($staff, $attributes): RentalTransaction {
            $rental = $this->createRental(
                $attributes,
                isset($attributes['customer_id']) ? (int) $attributes['customer_id'] : null,
                $attributes['customer_name'] ?? null,
                $attributes['phone'] ?? null,
            );

            $rental = $this->checkoutLocked($rental, $staff);

            if (filter_var($attributes['mark_as_paid'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $rental = $this->recordPaymentLocked($rental, $attributes);
            }

            return $rental;
        }, attempts: 3);
    }

    /**
     * @param  array{payment_method:string, amount_received:string|int|float, mark_as_paid?:bool}|null  $payment
     */
    public function checkout(RentalTransaction $rental, User $staff, ?array $payment = null): RentalTransaction
    {
        return DB::transaction(function () use ($rental, $staff, $payment): RentalTransaction {
            $rental = $this->rentals->lockForUpdate($rental->id);
            if (
                $payment !== null
                && $this->priceToCents((string) $rental->paid_amount) >= $this->priceToCents((string) $rental->total_amount)
            ) {
                throw ValidationException::withMessages([
                    'payment' => 'This rental has already been paid.',
                ])->status(409);
            }

            $rental = $this->checkoutLocked($rental, $staff);

            if ($payment !== null) {
                $rental = $this->recordPaymentLocked($rental, $payment);
            }

            return $rental->refresh();
        }, attempts: 3);
    }

    /**
     * @param  array{payment_method:string, amount_received:string|int|float}  $payment
     */
    public function recordPayment(RentalTransaction $rental, array $payment): RentalTransaction
    {
        return DB::transaction(function () use ($rental, $payment): RentalTransaction {
            $rental = $this->rentals->lockForUpdate($rental->id);

            if (! in_array($rental->status, [RentalStatus::CheckedOut, RentalStatus::Returned], true)) {
                $this->throwConflict('status', 'Payment can only be recorded for a checked-out or returned rental.');
            }

            return $this->recordPaymentLocked($rental, $payment);
        }, attempts: 3);
    }

    /**
     * @param  array{
     *     items:list<array{equipment_id:int, returned_good_qty:int, returned_damaged_qty:int, returned_maintenance_qty:int, damage_fee?:string|int|float, damage_notes?:string|null}>,
     *     late_fee?:string|int|float,
     *     payment_method?:string,
     *     amount_received?:string|int|float
     * }  $returnData
     */
    public function returnRental(
        RentalTransaction $rental,
        User $staff,
        array $returnData,
    ): RentalTransaction {
        return DB::transaction(function () use ($rental, $staff, $returnData): RentalTransaction {
            $rental = $this->rentals->lockForUpdate($rental->id);
            $rental->status->assertCanTransitionTo(RentalStatus::Returned);
            $items = $rental->items()->orderBy('equipment_id')->get();

            if ($items->isEmpty()) {
                throw new LogicException('A rental cannot be returned without equipment items.');
            }

            $itemIds = $items->pluck('equipment_id')->map(fn ($id): int => (int) $id)->sort()->values()->all();
            $returnItems = array_map(function (array $item): array {
                if (isset($item['returned_good_qty'], $item['returned_damaged_qty'], $item['returned_maintenance_qty'])) {
                    return $item;
                }

                return $item + [
                    'returned_good_qty' => in_array($item['return_condition'] ?? null, ['good', 'fair'], true) ? 1 : 0,
                    'returned_damaged_qty' => ($item['return_condition'] ?? null) === 'damaged' ? 1 : 0,
                    'returned_maintenance_qty' => ($item['return_condition'] ?? null) === 'under_maintenance' ? 1 : 0,
                ];
            }, $returnData['items']);
            $returnItemsByEquipment = collect($returnItems)->keyBy('equipment_id');
            $providedIds = $returnItemsByEquipment->keys()->map(fn ($id): int => (int) $id)->sort()->values()->all();

            if ($itemIds !== $providedIds) {
                throw ValidationException::withMessages([
                    'items' => 'Provide returned quantities for every item in this rental, and no others.',
                ]);
            }

            $equipment = $this->equipment->lockMany($itemIds);
            $items = $rental->items()->orderBy('equipment_id')->lockForUpdate()->get();
            $lateSeconds = $rental->due_at !== null && now()->greaterThan($rental->due_at)
                ? (int) $rental->due_at->diffInSeconds(now())
                : 0;
            $lateHours = $lateSeconds > 0 ? (int) ceil($lateSeconds / 3600) : 0;
            $configuredLateRate = (string) config('rentals.late_fee_per_hour', 50);
            $calculatedLateFeeCents = $lateHours * $this->priceToCents($configuredLateRate);
            $lateFeeCents = array_key_exists('late_fee', $returnData)
                ? $this->priceToCents((string) $returnData['late_fee'])
                : $calculatedLateFeeCents;
            if ($lateSeconds === 0 && $lateFeeCents > 0) {
                throw ValidationException::withMessages([
                    'late_fee' => 'A late fee can only be recorded after the rental due time.',
                ]);
            }
            $damageFeeCents = 0;

            foreach ($items as $item) {
                $equipmentItem = $equipment->get($item->equipment_id);
                $itemData = $returnItemsByEquipment->get($item->equipment_id);
                $returnedGood = (int) $itemData['returned_good_qty'];
                $returnedDamaged = (int) $itemData['returned_damaged_qty'];
                $returnedMaintenance = (int) $itemData['returned_maintenance_qty'];

                if ($returnedGood + $returnedDamaged + $returnedMaintenance !== $item->quantity) {
                    throw ValidationException::withMessages([
                        'items' => "Returned quantities for {$equipmentItem->name} must equal the rented quantity of {$item->quantity}.",
                    ]);
                }

                if ($equipmentItem->quantity_rented < $item->quantity) {
                    throw new LogicException("Equipment {$equipmentItem->name} has fewer rented units than this return.");
                }

                $damageFeePerUnitCents = $this->priceToCents((string) ($itemData['damage_fee'] ?? '0'));
                if ($returnedDamaged === 0 && $damageFeePerUnitCents > 0) {
                    throw ValidationException::withMessages([
                        'items' => 'Damage fees can only be added to units returned as damaged.',
                    ]);
                }
                if ($returnedDamaged > 0 && $damageFeePerUnitCents > intdiv(9_999_999_999, $returnedDamaged)) {
                    throw ValidationException::withMessages([
                        'items' => 'Damage fees exceed the maximum supported amount.',
                    ]);
                }

                $itemDamageFeeCents = $damageFeePerUnitCents * $returnedDamaged;
                $damageFeeCents += $itemDamageFeeCents;
                $condition = $returnedDamaged > 0
                    ? EquipmentCondition::Damaged
                    : ($returnedMaintenance > 0
                        ? EquipmentCondition::UnderMaintenance
                        : (($itemData['return_condition'] ?? null) === EquipmentCondition::Fair->value
                            ? EquipmentCondition::Fair
                            : EquipmentCondition::Good));
                $item->update([
                    'return_condition' => $condition,
                    'returned_good_qty' => $returnedGood,
                    'returned_damaged_qty' => $returnedDamaged,
                    'returned_maintenance_qty' => $returnedMaintenance,
                    'damage_fee' => $this->formatCents($itemDamageFeeCents),
                    'damage_notes' => ($returnedDamaged > 0 || $returnedMaintenance > 0)
                        ? ($itemData['damage_notes'] ?? null)
                        : null,
                ]);
                $equipmentItem->update([
                    'quantity_rented' => $equipmentItem->quantity_rented - $item->quantity,
                    'quantity_damaged' => $equipmentItem->quantity_damaged + $returnedDamaged,
                    'quantity_maintenance' => $equipmentItem->quantity_maintenance + $returnedMaintenance,
                    ...($equipmentItem->quantity_total === 1 ? ['condition' => $condition] : []),
                ]);
            }

            $additionalChargesCents = $lateFeeCents + $damageFeeCents;
            if ($additionalChargesCents > 9_999_999_999) {
                throw ValidationException::withMessages([
                    'items' => 'The additional charges exceed the maximum supported amount.',
                ]);
            }

            $paidAmountCents = $this->priceToCents((string) $rental->paid_amount);
            $balanceDueCents = max(
                0,
                $this->priceToCents((string) $rental->total_amount) + $additionalChargesCents - $paidAmountCents,
            );

            $rental->update([
                'status' => RentalStatus::Returned,
                'returned_at' => now(),
                'handled_by' => $staff->id,
                'late_fee' => $this->formatCents($lateFeeCents),
                'late_fee_payment_status' => $lateFeeCents > 0 ? 'unpaid' : 'paid',
                'damage_fee' => $this->formatCents($damageFeeCents),
                'damage_fee_payment_status' => $damageFeeCents > 0 ? 'unpaid' : 'paid',
                'additional_charges_total' => $this->formatCents($additionalChargesCents),
                'balance_due' => $this->formatCents($balanceDueCents),
            ]);

            if (isset($returnData['payment_method'], $returnData['amount_received'])) {
                if ($balanceDueCents <= 0) {
                    $this->throwConflict('payment', 'This rental has no outstanding balance.');
                }

                $rental->refresh();
                $rental = $this->recordPaymentLocked($rental, $returnData);
            }

            return $rental->refresh();
        }, attempts: 3);
    }

    public function cancel(RentalTransaction $rental): RentalTransaction
    {
        return DB::transaction(function () use ($rental): RentalTransaction {
            $rental = $this->rentals->lockForUpdate($rental->id);
            $rental->status->assertCanTransitionTo(RentalStatus::Cancelled);
            $changes = [
                'status' => RentalStatus::Cancelled,
                'balance_due' => '0.00',
            ];

            $rental->update($changes);

            return $rental->refresh();
        }, attempts: 3);
    }

    /**
     * @param  array{fee_type:string,payment_method:string,amount_received:string|int|float}  $payment
     */
    public function recordFeePayment(RentalTransaction $rental, array $payment): RentalTransaction
    {
        return DB::transaction(function () use ($rental, $payment): RentalTransaction {
            $rental = $this->rentals->lockForUpdate($rental->id);

            if ($rental->status !== RentalStatus::Returned) {
                $this->throwConflict('status', 'Fees can only be collected after the rental is returned.');
            }

            $feeType = $payment['fee_type'];
            $amountField = $feeType;
            $statusField = $feeType.'_payment_status';
            $methodField = $feeType.'_payment_method';
            $paidAtField = $feeType.'_paid_at';
            $dueCents = $this->priceToCents((string) $rental->{$amountField});

            if ($dueCents <= 0) {
                $this->throwConflict('fee_type', 'This rental has no outstanding fee of that type.');
            }

            if ($rental->{$statusField} !== 'unpaid') {
                $this->throwConflict('fee_type', 'This fee has already been paid.');
            }

            $receivedCents = $this->priceToCents((string) $payment['amount_received']);
            if ($receivedCents < $dueCents) {
                throw ValidationException::withMessages([
                    'amount_received' => 'The amount received must cover the fee total.',
                ]);
            }

            if ($payment['payment_method'] !== 'cash' && $receivedCents !== $dueCents) {
                throw ValidationException::withMessages([
                    'amount_received' => 'For GCash or other payment, enter the exact fee total.',
                ]);
            }

            $rental->fill([
                $statusField => 'paid',
                $methodField => $payment['payment_method'],
                $paidAtField => now(),
            ]);
            $rental->balance_due = $rental->calculatedBalanceDue();
            $rental->save();

            return $rental->refresh();
        }, attempts: 3);
    }

    private function priceToCents(string $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '0');

        return ((int) $whole * 100) + (int) str_pad(substr($fraction, 0, 2), 2, '0');
    }

    private function formatCents(int $amount): string
    {
        return intdiv($amount, 100).'.'.str_pad((string) ($amount % 100), 2, '0', STR_PAD_LEFT);
    }

    private function createRental(
        array $attributes,
        ?int $userId,
        ?string $guestName = null,
        ?string $guestPhone = null,
    ): RentalTransaction {
        $requestedInput = $attributes['items'] ?? array_map(
            fn (int $equipmentId): array => ['equipment_id' => $equipmentId, 'quantity' => 1],
            $attributes['equipment_ids'] ?? [],
        );
        $requestedItems = collect($requestedInput)
            ->map(fn (array $item): array => [
                'equipment_id' => (int) $item['equipment_id'],
                'quantity' => (int) $item['quantity'],
            ])
            ->values()
            ->all();
        $equipmentIds = array_values(array_unique(array_column($requestedItems, 'equipment_id')));

        if ($equipmentIds === []) {
            throw ValidationException::withMessages([
                'items' => 'Select at least one equipment item.',
            ]);
        }

        sort($equipmentIds);
        $equipment = $this->equipment->lockMany($equipmentIds);

        foreach ($requestedItems as $requestedItem) {
            $equipmentId = $requestedItem['equipment_id'];
            $item = $equipment->get($equipmentId);

            if (! $item->is_active) {
                $this->throwConflict('items', "Equipment {$item->name} is no longer available for rental.");
            }

            if ($requestedItem['quantity'] > $item->quantity_available) {
                $this->throwConflict(
                    'items',
                    "Only {$item->quantity_available} units of {$item->name} are currently available.",
                );
            }
        }

        $dueAt = Carbon::parse($attributes['due_at']);
        $secondsUntilDue = $dueAt->getTimestamp() - now()->getTimestamp();

        if ($secondsUntilDue <= 0) {
            throw ValidationException::withMessages([
                'due_at' => 'The due time must be in the future.',
            ]);
        }

        $billableDays = max(1, (int) ceil($secondsUntilDue / 86400));
        $totalCents = 0;
        $prices = [];

        foreach ($requestedItems as $requestedItem) {
            $equipmentId = $requestedItem['equipment_id'];
            $unitCents = $this->priceToCents($equipment->get($equipmentId)->rental_price);
            if ($unitCents > 0 && $requestedItem['quantity'] > intdiv(9_999_999_999, $unitCents)) {
                throw ValidationException::withMessages([
                    'items' => 'The selected items exceed the maximum supported rental total.',
                ]);
            }
            $quantityCents = $unitCents * $requestedItem['quantity'];
            if ($quantityCents > 0 && $billableDays > intdiv(9_999_999_999, $quantityCents)) {
                throw ValidationException::withMessages([
                    'due_at' => 'The rental duration exceeds the maximum supported total.',
                ]);
            }
            $itemCents = $quantityCents * $billableDays;

            if ($itemCents > 9_999_999_999) {
                throw ValidationException::withMessages([
                    'due_at' => 'The rental duration exceeds the maximum supported total.',
                ]);
            }

            $prices[$equipmentId] = $itemCents;
            $totalCents += $itemCents;
        }

        if ($totalCents > 9_999_999_999) {
            throw ValidationException::withMessages([
                'items' => 'The selected items exceed the maximum supported rental total.',
            ]);
        }

        $rental = RentalTransaction::query()->create([
            'user_id' => $userId,
            'guest_name' => $guestName,
            'guest_phone' => $guestPhone,
            'status' => RentalStatus::Requested,
            'total_amount' => $this->formatCents($totalCents),
            'payment_status' => 'unpaid',
            'balance_due' => $this->formatCents($totalCents),
            'additional_charges_total' => '0.00',
            'due_at' => $dueAt,
        ]);

        foreach ($requestedItems as $requestedItem) {
            $equipmentId = $requestedItem['equipment_id'];
            RentalItem::query()->create([
                'rental_transaction_id' => $rental->id,
                'equipment_id' => $equipmentId,
                'quantity' => $requestedItem['quantity'],
                'price' => $this->formatCents($prices[$equipmentId]),
            ]);
        }

        return $rental->refresh();
    }

    private function checkoutLocked(RentalTransaction $rental, User $staff): RentalTransaction
    {
        $rental = $this->rentals->lockForUpdate($rental->id);

        if ($rental->status !== RentalStatus::Requested) {
            $this->throwConflict('status', 'This rental is no longer waiting to be checked out.');
        }

        $rental->status->assertCanTransitionTo(RentalStatus::CheckedOut);
        $items = $rental->items()->orderBy('equipment_id')->get();

        if ($items->isEmpty()) {
            throw new LogicException('A rental cannot be checked out without equipment items.');
        }

        $equipmentIds = $items->pluck('equipment_id')->map(fn ($id): int => (int) $id)->all();
        $equipment = $this->equipment->lockMany($equipmentIds);

        foreach ($items as $rentalItem) {
            $equipmentId = (int) $rentalItem->equipment_id;
            $item = $equipment->get($equipmentId);

            if ($rentalItem->quantity > $item->quantity_available) {
                $this->throwConflict(
                    'equipment',
                    "Only {$item->quantity_available} units of {$item->name} are currently available for checkout.",
                );
            }

            $item->update(['quantity_rented' => $item->quantity_rented + $rentalItem->quantity]);
        }

        $rental->items()->orderBy('equipment_id')->lockForUpdate()->get();
        $rental->update([
            'status' => RentalStatus::CheckedOut,
            'handled_by' => $staff->id,
            'checked_out_at' => now(),
            'balance_due' => $rental->calculatedBalanceDue(),
        ]);

        return $rental->refresh();
    }

    /**
     * @param  array{payment_method:string, amount_received:string|int|float}  $payment
     */
    private function recordPaymentLocked(RentalTransaction $rental, array $payment): RentalTransaction
    {
        $amountReceivedCents = $this->priceToCents((string) $payment['amount_received']);
        $balanceDueCents = $this->priceToCents($rental->calculatedBalanceDue());

        if ($balanceDueCents <= 0) {
            $this->throwConflict('payment', 'This rental has no outstanding balance.');
        }

        if ($amountReceivedCents < $balanceDueCents) {
            throw ValidationException::withMessages([
                'amount_received' => 'The amount received must cover the outstanding balance.',
            ]);
        }

        if ($payment['payment_method'] !== 'cash' && $amountReceivedCents !== $balanceDueCents) {
            throw ValidationException::withMessages([
                'amount_received' => 'For GCash or other payment, enter the exact outstanding balance.',
            ]);
        }

        $totalAmountCents = $this->priceToCents((string) $rental->total_amount);
        $currentPaidCents = $this->priceToCents((string) $rental->paid_amount);
        $paidTowardBaseCents = min($balanceDueCents, max(0, $totalAmountCents - $currentPaidCents));
        $newPaidAmountCents = min($totalAmountCents, $currentPaidCents + $paidTowardBaseCents);
        $changes = [
            'payment_status' => $newPaidAmountCents >= $totalAmountCents ? 'paid' : 'unpaid',
            'paid_amount' => $this->formatCents($newPaidAmountCents),
            'balance_due' => '0.00',
        ];

        if ($paidTowardBaseCents > 0) {
            $changes['payment_method'] = $payment['payment_method'];
            $changes['paid_at'] = now();
        }

        foreach (['late_fee', 'damage_fee'] as $feeType) {
            if (
                $rental->{$feeType.'_payment_status'} === 'unpaid'
                && $this->priceToCents((string) $rental->{$feeType}) > 0
            ) {
                $changes[$feeType.'_payment_status'] = 'paid';
                $changes[$feeType.'_payment_method'] = $payment['payment_method'];
                $changes[$feeType.'_paid_at'] = now();
            }
        }

        $rental->update([
            ...$changes,
        ]);

        return $rental->refresh();
    }

    private function throwConflict(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message])->status(409);
    }
}
