<?php

namespace App\Observers;

use App\Enums\RentalStatus;
use App\Enums\Role;
use App\Models\RentalTransaction;
use App\Services\NotificationDeliveryService;
use LogicException;

class RentalObserver
{
    public function __construct(private readonly NotificationDeliveryService $notifications) {}

    public function updated(RentalTransaction $rental): void
    {
        $statusChanged = $rental->wasChanged('status');

        $items = collect();
        if ($statusChanged && $rental->status === RentalStatus::Returned) {
            $items = $rental->items()->with('equipment')->orderBy('equipment_id')->get();

            if ($items->isEmpty()) {
                throw new LogicException('A returned rental must contain equipment items.');
            }

            foreach ($items as $item) {
                if ($item->return_condition === null) {
                    throw new LogicException("Rental item {$item->id} has no recorded return condition.");
                }
            }
        }

        $customer = $rental->user;
        $paymentChanged = $rental->wasChanged('paid_amount')
            || $rental->wasChanged('late_fee_payment_status')
            || $rental->wasChanged('damage_fee_payment_status');
        if ($customer !== null && $paymentChanged) {
            $this->notifications->sendToUser(
                $customer,
                'rental.payment_received',
                'Payment received',
                'Payment for rental #'.$rental->id.' was recorded.',
                '/bookings',
                'receipt',
                'rental',
                $rental->id,
                'rental-payment-received:'.$rental->id.':'.now()->format('YmdHis.u'),
            );
        }

        if ($statusChanged && $customer !== null && $rental->status === RentalStatus::CheckedOut) {
            $this->notifications->sendToUser(
                $customer,
                'rental.checked_out',
                'Rental checked out',
                'Your rental #'.$rental->id.' has been checked out.',
                '/bookings',
                'equipment',
                'rental',
                $rental->id,
                'rental-checked-out:'.$rental->id,
            );
        } elseif ($statusChanged && $customer !== null && $rental->status === RentalStatus::Returned) {
            $additionalCharges = (float) $rental->additional_charges_total;
            $description = $additionalCharges > 0
                ? 'Your rental #'.$rental->id.' was returned with additional charges of PHP '.number_format($additionalCharges, 2)
                    .'. See My Bookings for the charge details.'
                : 'Your rental #'.$rental->id.' has been marked as returned.';

            $this->notifications->sendToUser(
                $customer,
                'rental.returned',
                'Rental returned',
                $description,
                '/bookings',
                'equipment',
                'rental',
                $rental->id,
                'rental-returned:'.$rental->id,
            );
        }

        if ($statusChanged && $rental->status === RentalStatus::Returned && $items->contains(
            fn ($item): bool => $item->returned_damaged_qty > 0,
        )) {
            $this->notifications->sendToRole(
                Role::Staff,
                'equipment.returned_damaged',
                'Equipment returned damaged',
                'Rental #'.$rental->id.' includes '.$items->sum('returned_damaged_qty').' unit(s) recorded as damaged.',
                '/staff/equipment',
                'equipment',
                'rental',
                $rental->id,
                dedupeKey: 'damaged-return:'.$rental->id,
            );
        }
    }
}
