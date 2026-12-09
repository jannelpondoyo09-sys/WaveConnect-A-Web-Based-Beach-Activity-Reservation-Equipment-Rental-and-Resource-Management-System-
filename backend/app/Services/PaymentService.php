<?php

namespace App\Services;

use App\Enums\Role;
use App\Enums\ReservationStatus;
use App\Enums\RentalStatus;
use App\Models\Payment;
use App\Models\RentalTransaction;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class PaymentService
{
    public function __construct(private readonly NotificationDeliveryService $notifications) {}

    public function createOnline(
        Reservation|RentalTransaction $payable,
        array $attributes,
        ?UploadedFile $proof,
    ): Payment {
        return $this->submitOnline($payable, $attributes, $proof, false);
    }

    public function resubmit(
        Reservation|RentalTransaction $payable,
        array $attributes,
        ?UploadedFile $proof,
    ): Payment {
        return $this->submitOnline($payable, $attributes, $proof, true);
    }

    private function submitOnline(
        Reservation|RentalTransaction $payable,
        array $attributes,
        ?UploadedFile $proof,
        bool $resubmission,
    ): Payment {
        return DB::transaction(function () use ($payable, $attributes, $proof, $resubmission): Payment {
            $payable = $payable->newQuery()->lockForUpdate()->findOrFail($payable->getKey());
            $latestPayment = $payable->payments()->latest('id')->first();

            if ($resubmission && $latestPayment?->status !== 'rejected') {
                $this->throwConflict('payment', 'Only a rejected payment can be resubmitted.');
            }
            if (! $resubmission && $latestPayment !== null) {
                $this->throwConflict('payment', 'A payment record already exists for this request.');
            }
            if ($latestPayment?->status === 'pending' || $latestPayment?->status === 'confirmed') {
                $this->throwConflict('payment', 'A payment is already awaiting verification or has been confirmed.');
            }
            if (
                ($payable instanceof Reservation && in_array($payable->status, [ReservationStatus::Cancelled, ReservationStatus::Rejected], true))
                || ($payable instanceof RentalTransaction && $payable->status === RentalStatus::Cancelled)
            ) {
                $this->throwConflict('status', 'Payment cannot be submitted for a cancelled or rejected request.');
            }

            $proofPath = $proof?->store('payments', 'public');
            if ($proof !== null && $proofPath === false) {
                throw new \RuntimeException('Unable to store the payment proof image.');
            }

            try {
                $payment = $payable->payments()->create([
                    'amount' => $payable->total_amount,
                    'method' => $attributes['payment_method'],
                    'reference_no' => $attributes['reference_no'] ?? null,
                    'proof_path' => $proofPath,
                    'status' => 'pending',
                ]);
                $payable->update([
                    'payment_status' => 'pending',
                    'payment_method' => $payment->method,
                    'payment_reference' => $payment->reference_no,
                ]);

                $this->notifyStaff($payment);

                return $payment;
            } catch (Throwable $exception) {
                if (is_string($proofPath)) {
                    Storage::disk('public')->delete($proofPath);
                }

                throw $exception;
            }
        }, attempts: 3);
    }

    public function confirm(Payment $payment, User $receiver): Payment
    {
        return DB::transaction(function () use ($payment, $receiver): Payment {
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($payment->status !== 'pending') {
                throw ValidationException::withMessages(['status' => 'Only pending payments can be confirmed.'])->status(409);
            }

            $payable = $payment->payable()->lockForUpdate()->firstOrFail();
            if (
                ($payable instanceof Reservation && ! in_array($payable->status, [ReservationStatus::Pending, ReservationStatus::Confirmed], true))
                || ($payable instanceof RentalTransaction && $payable->status === RentalStatus::Cancelled)
            ) {
                $this->throwConflict('status', 'This payment cannot be confirmed because its request is no longer active.');
            }

            $payment->update([
                'status' => 'confirmed',
                'received_by' => $receiver->id,
                'paid_at' => now(),
                'rejection_reason' => null,
            ]);

            $payableChanges = [
                'payment_status' => 'paid',
                'payment_method' => $payment->method,
                'payment_reference' => $payment->reference_no,
                'paid_amount' => $payment->amount,
                'paid_at' => now(),
            ];
            if ($payable instanceof RentalTransaction) {
                $payableChanges['balance_due'] = $this->fromCents(max(
                    0,
                    $this->toCents((string) $payable->balance_due) - $this->toCents((string) $payment->amount),
                ));
            }
            $payable->update($payableChanges);

            if ($payable instanceof Reservation) {
                if ($payable->status === ReservationStatus::Pending) {
                    $payable->update(['status' => ReservationStatus::Confirmed]);
                }
            }

            $this->notifyCustomer($payable, $payment, 'confirmed');

            return $payment->refresh();
        }, attempts: 3);
    }

    /**
     * @param  array{payment_method:string,amount_received:string|int|float,reference_no?:string|null}  $attributes
     */
    public function recordByStaff(
        Reservation|RentalTransaction $payable,
        User $receiver,
        array $attributes,
        ?UploadedFile $proof,
    ): Payment {
        return DB::transaction(function () use ($payable, $receiver, $attributes, $proof): Payment {
            $payable = $payable->newQuery()->lockForUpdate()->findOrFail($payable->getKey());

            if ($payable->payments()->whereIn('status', ['pending', 'confirmed'])->exists()) {
                $this->throwConflict('payment', 'A pending or confirmed payment record already exists.');
            }
            if (
                ($payable instanceof Reservation && in_array($payable->status, [ReservationStatus::Cancelled, ReservationStatus::Rejected], true))
                || ($payable instanceof RentalTransaction && $payable->status === RentalStatus::Cancelled)
            ) {
                $this->throwConflict('status', 'Payment cannot be recorded for a cancelled or rejected request.');
            }

            $totalCents = $this->toCents((string) $payable->total_amount);
            $paidCents = $this->toCents((string) $payable->paid_amount);
            $amountCents = max(0, $totalCents - $paidCents);
            if ($amountCents === 0) {
                $amountCents = $totalCents;
            }
            $receivedCents = $this->toCents((string) $attributes['amount_received']);

            if ($receivedCents < $amountCents) {
                throw ValidationException::withMessages([
                    'amount_received' => 'The amount received must cover the outstanding amount.',
                ]);
            }
            if ($attributes['payment_method'] !== 'cash' && $receivedCents !== $amountCents) {
                throw ValidationException::withMessages([
                    'amount_received' => 'For online payment, enter the exact outstanding amount.',
                ]);
            }

            $proofPath = $proof?->store('payments', 'public');
            if ($proof !== null && $proofPath === false) {
                throw new \RuntimeException('Unable to store the payment proof image.');
            }

            try {
                $payment = $payable->payments()->create([
                    'amount' => $this->fromCents($amountCents),
                    'method' => $attributes['payment_method'],
                    'reference_no' => $attributes['reference_no'] ?? null,
                    'proof_path' => $proofPath,
                    'status' => 'confirmed',
                    'received_by' => $receiver->id,
                    'paid_at' => now(),
                ]);

                $changes = [
                    'payment_status' => 'paid',
                    'payment_method' => $payment->method,
                    'payment_reference' => $payment->reference_no,
                    'paid_amount' => $this->fromCents($totalCents),
                    'paid_at' => now(),
                ];
                if ($payable instanceof RentalTransaction) {
                    $changes['balance_due'] = $this->fromCents(max(
                        0,
                        $this->toCents((string) $payable->balance_due) - $amountCents,
                    ));
                }
                if ($payable instanceof Reservation && $payable->status === ReservationStatus::Pending) {
                    $changes['status'] = ReservationStatus::Confirmed;
                }
                $payable->update($changes);

                $this->notifyCustomer($payable, $payment, 'confirmed');

                return $payment;
            } catch (Throwable $exception) {
                if (is_string($proofPath)) {
                    Storage::disk('public')->delete($proofPath);
                }

                throw $exception;
            }
        }, attempts: 3);
    }

    /**
     * Add a staff-recorded payment row after the payable's payment fields have been updated.
     */
    public function recordStaffPaymentEntry(
        Reservation|RentalTransaction $payable,
        User $receiver,
        array $attributes,
        string $amount,
        ?UploadedFile $proof,
    ): Payment {
        return DB::transaction(function () use ($payable, $receiver, $attributes, $amount, $proof): Payment {
            $payable = $payable->newQuery()->lockForUpdate()->findOrFail($payable->getKey());
            if ($payable->payments()->where('status', 'pending')->exists()) {
                $this->throwConflict('payment', 'Review the pending payment before recording another payment.');
            }

            $proofPath = $proof?->store('payments', 'public');
            if ($proof !== null && $proofPath === false) {
                throw new \RuntimeException('Unable to store the payment proof image.');
            }

            try {
                $payment = $payable->payments()->create([
                    'amount' => $amount,
                    'method' => $attributes['payment_method'],
                    'reference_no' => $attributes['reference_no'] ?? null,
                    'proof_path' => $proofPath,
                    'status' => 'confirmed',
                    'received_by' => $receiver->id,
                    'paid_at' => now(),
                ]);
                $this->notifyCustomer($payable, $payment, 'confirmed');

                return $payment;
            } catch (Throwable $exception) {
                if (is_string($proofPath)) {
                    Storage::disk('public')->delete($proofPath);
                }

                throw $exception;
            }
        }, attempts: 3);
    }

    public function reject(Payment $payment, User $receiver, string $reason): Payment
    {
        return DB::transaction(function () use ($payment, $receiver, $reason): Payment {
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($payment->status !== 'pending') {
                throw ValidationException::withMessages(['status' => 'Only pending payments can be rejected.'])->status(409);
            }

            $payment->update([
                'status' => 'rejected',
                'received_by' => $receiver->id,
                'rejection_reason' => $reason,
            ]);

            $payable = $payment->payable()->firstOrFail();
            $payable->update(['payment_status' => 'rejected']);

            if ($payable->user) {
                $this->notifications->sendToUser(
                    $payable->user,
                    'payment.rejected',
                    'Payment needs resubmission',
                    'Your '.$payment->method.' payment was rejected: '.$reason,
                    $payable instanceof Reservation ? '/bookings' : '/bookings',
                    'receipt',
                    'payment',
                    $payment->id,
                    dedupeKey: 'payment-rejected:'.$payment->id,
                );
            }

            return $payment->refresh();
        }, attempts: 3);
    }

    private function notifyStaff(Payment $payment): void
    {
        $this->notifications->sendToRole(
            Role::Staff,
            'payment.submitted',
            'New online payment',
            'A '.$payment->method.' payment of '.$payment->amount.' was submitted.',
            '/staff/payments',
            'receipt',
            'payment',
            $payment->id,
            dedupeKey: 'payment-submitted:'.$payment->id,
        );
    }

    private function notifyCustomer(Reservation|RentalTransaction $payable, Payment $payment, string $status): void
    {
        if (! $payable->user) {
            return;
        }

        $this->notifications->sendToUser(
            $payable->user,
            'payment.'.$status,
            'Payment confirmed',
            'Your '.$payment->method.' payment was confirmed.',
            '/bookings',
            'receipt',
            'payment',
            $payment->id,
            dedupeKey: 'payment-confirmed:'.$payment->id,
        );
    }

    private function toCents(string $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '0');

        return ((int) $whole * 100) + (int) str_pad(substr($fraction, 0, 2), 2, '0', STR_PAD_RIGHT);
    }

    private function fromCents(int $amount): string
    {
        return intdiv($amount, 100).'.'.str_pad((string) ($amount % 100), 2, '0', STR_PAD_LEFT);
    }

    private function throwConflict(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message])->status(409);
    }
}
