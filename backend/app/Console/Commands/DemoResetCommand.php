<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;

class DemoResetCommand extends Command
{
    protected $signature = 'demo:reset {--dry-run : Show the registered demo rows without deleting anything}';

    protected $description = 'Remove only rows registered as created by DemoDataSeeder';

    private const DELETE_ORDER = [
        'notifications',
        'rental_items',
        'expenses',
        'rental_transactions',
        'reservations',
        'activity_schedules',
        'equipment',
        'instructors',
        'activities',
        'users',
    ];

    public function handle(): int
    {
        $connection = DB::connection();
        if ($connection->getDriverName() !== 'mysql' || $connection->getDatabaseName() !== 'waveconnect') {
            $this->error('Refusing to reset demo data outside MySQL waveconnect.');

            return self::FAILURE;
        }

        if (! Schema::hasTable('demo_data_records')) {
            $this->error('The demo data registry is not installed; no rows were changed.');

            return self::FAILURE;
        }

        $records = DB::table('demo_data_records')->orderBy('table_name')->orderBy('record_id')->get();
        if ($records->isEmpty()) {
            $this->info('No DemoDataSeeder records are registered.');

            return self::SUCCESS;
        }

        $counts = $records->countBy('table_name');
        $this->table(
            ['Table', 'Registered rows'],
            $counts->map(fn (int $count, string $table): array => [$table, $count])->values()->all(),
        );

        if ($this->option('dry-run')) {
            $this->info('Dry run only; no rows were deleted.');

            return self::SUCCESS;
        }

        $this->warn('This removes only rows recorded in demo_data_records. It does not reset or truncate any table.');
        if (! $this->confirm('Continue with removing those demo-created rows?')) {
            $this->info('Reset cancelled; no rows were deleted.');

            return self::SUCCESS;
        }

        if ($this->ask('Type RESET DEMO DATA to confirm') !== 'RESET DEMO DATA') {
            $this->info('Confirmation did not match; no rows were deleted.');

            return self::SUCCESS;
        }

        try {
            DB::transaction(function () use ($records): void {
                $this->assertNoUntrackedDependencies($records);
                $idsByTable = $records
                    ->groupBy('table_name')
                    ->map(fn (Collection $rows): array => $rows->pluck('record_id')->all());

                foreach (self::DELETE_ORDER as $table) {
                    if (! isset($idsByTable[$table]) || ! Schema::hasTable($table)) {
                        continue;
                    }

                    DB::table($table)->whereIn('id', $idsByTable[$table])->delete();
                }

                DB::table('demo_data_records')->delete();
            });
        } catch (\Throwable $exception) {
            $this->error('Reset stopped without deleting demo rows: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Demo-created rows were removed. Existing unregistered data was preserved.');

        return self::SUCCESS;
    }

    private function assertNoUntrackedDependencies(Collection $records): void
    {
        $idsByTable = $records
            ->groupBy('table_name')
            ->map(fn (Collection $rows): array => $rows->pluck('record_id')->all());

        foreach ([
            ['users', 'queue_entries', 'registered_by'],
            ['activities', 'queue_entries', 'activity_id'],
        ] as [$parent, $child, $foreignKey]) {
            if (
                Schema::hasTable($parent)
                && Schema::hasTable($child)
                && ! empty($idsByTable[$parent])
                && DB::table($child)->whereIn($foreignKey, $idsByTable[$parent])->exists()
            ) {
                throw new LogicException("Preserved queue entries still reference demo {$parent} rows.");
            }
        }

        foreach ([
            ['users', 'reservations', 'user_id'],
            ['users', 'rental_transactions', 'user_id'],
            ['users', 'rental_transactions', 'handled_by'],
            ['users', 'queue_entries', 'registered_by'],
            ['activities', 'activity_schedules', 'activity_id'],
            ['activities', 'queue_entries', 'activity_id'],
            ['instructors', 'activity_schedules', 'instructor_id'],
            ['activity_schedules', 'reservations', 'activity_schedule_id'],
            ['equipment', 'rental_items', 'equipment_id'],
            ['rental_transactions', 'rental_items', 'rental_transaction_id'],
            ['users', 'expenses', 'recorded_by'],
        ] as [$parent, $child, $foreignKey]) {
            if (! Schema::hasTable($parent) || ! Schema::hasTable($child) || empty($idsByTable[$parent])) {
                continue;
            }

            $query = DB::table($child)->whereIn($foreignKey, $idsByTable[$parent]);
            if (! empty($idsByTable[$child])) {
                $query->whereNotIn('id', $idsByTable[$child]);
            }

            if ($query->exists()) {
                throw new LogicException("Unregistered {$child} rows still reference demo {$parent} rows.");
            }
        }

        if (empty($idsByTable['users'])) {
            return;
        }

        $trackedNotifications = $idsByTable['notifications'] ?? [];
        $untrackedNotifications = DB::table('notifications')
            ->where('notifiable_type', User::class)
            ->whereIn('notifiable_id', $idsByTable['users'])
            ->when($trackedNotifications !== [], fn ($query) => $query->whereNotIn('id', $trackedNotifications))
            ->exists();
        if ($untrackedNotifications) {
            throw new LogicException('Unregistered notifications still belong to demo users.');
        }

        if (Schema::hasTable('personal_access_tokens') && DB::table('personal_access_tokens')
            ->where('tokenable_type', User::class)
            ->whereIn('tokenable_id', $idsByTable['users'])
            ->exists()) {
            throw new LogicException('Demo users have personal access tokens; revoke them before resetting demo data.');
        }

        if (Schema::hasTable('sessions') && DB::table('sessions')
            ->whereIn('user_id', $idsByTable['users'])
            ->exists()) {
            throw new LogicException('Demo users have active sessions; sign them out before resetting demo data.');
        }
    }
}
