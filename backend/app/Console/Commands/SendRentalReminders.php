<?php

namespace App\Console\Commands;

use App\Enums\RentalStatus;
use App\Models\RentalTransaction;
use App\Services\NotificationDeliveryService;
use Illuminate\Console\Command;

class SendRentalReminders extends Command
{
    protected $signature = 'rentals:send-reminders';

    protected $description = 'Notify customers when rentals are due soon or overdue.';

    public function handle(NotificationDeliveryService $notifications): int
    {
        $now = now();
        $dueSoon = 0;
        $overdue = 0;

        RentalTransaction::query()
            ->with('user')
            ->where('status', RentalStatus::CheckedOut->value)
            ->whereNotNull('due_at')
            ->where('due_at', '<=', $now->copy()->addHours(24))
            ->orderBy('id')
            ->chunkById(100, function ($rentals) use ($notifications, $now, &$dueSoon, &$overdue): void {
                foreach ($rentals as $rental) {
                    if ($rental->user === null) {
                        continue;
                    }

                    if ($rental->due_at->lessThanOrEqualTo($now)) {
                        $notifications->sendToUser(
                            $rental->user,
                            'rental.overdue',
                            'Rental overdue',
                            'Rental #'.$rental->id.' is overdue. Please return the equipment as soon as possible.',
                            '/bookings',
                            'equipment',
                            'rental',
                            $rental->id,
                            'rental-overdue:'.$rental->id,
                        );
                        $overdue++;

                        continue;
                    }

                    $notifications->sendToUser(
                        $rental->user,
                        'rental.due_soon',
                        'Rental due soon',
                        'Rental #'.$rental->id.' is due by '.$rental->due_at->format('M j, g:i A').'.',
                        '/bookings',
                        'equipment',
                        'rental',
                        $rental->id,
                        'rental-due-soon:'.$rental->id.':'.$rental->due_at->timestamp,
                    );
                    $dueSoon++;
                }
            });

        $this->info("Processed {$dueSoon} due-soon and {$overdue} overdue rental(s).");

        return self::SUCCESS;
    }
}
