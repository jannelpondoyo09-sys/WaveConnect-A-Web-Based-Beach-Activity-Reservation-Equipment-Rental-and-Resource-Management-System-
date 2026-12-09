<?php

namespace Database\Seeders;

use App\Enums\EquipmentCategory;
use App\Enums\EquipmentCondition;
use App\Enums\RentalStatus;
use App\Enums\ReservationStatus;
use App\Enums\Role;
use App\Models\Activity;
use App\Models\ActivitySchedule;
use App\Models\Equipment;
use App\Models\Instructor;
use App\Models\RentalTransaction;
use App\Models\Reservation;
use App\Models\User;
use App\Services\NotificationDeliveryService;
use App\Services\RentalService;
use App\Services\ReservationService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use LogicException;

class DemoDataSeeder extends Seeder
{
    /**
     * @var list<string>
     */
    private array $notificationIdsBefore = [];

    public function run(): void
    {
        $this->assertWaveConnectMySql();
        if (! Schema::hasTable('demo_data_records')) {
            throw new LogicException('Run the additive demo-data registry migration before seeding.');
        }

        $this->notificationIdsBefore = DB::table('notifications')->pluck('id')->all();

        DB::transaction(function (): void {
            Model::withoutEvents(function (): void {
                $accounts = $this->seedUsers();
                $activities = $this->seedActivities();
                $instructors = $this->seedInstructors();
                $equipment = $this->seedEquipment();
                $schedules = $this->seedSchedules($activities, $instructors);
                $reservations = $this->seedReservations($accounts['customers'], $schedules);
                $rentals = $this->seedRentals($accounts['customers'], $accounts['staff'], $equipment);
                $schedules = array_map(
                    fn (ActivitySchedule $schedule): ActivitySchedule => $schedule->fresh(),
                    $schedules,
                );

                $this->seedNotifications($accounts, $reservations, $rentals, $equipment);
                $this->seedExpenses($accounts['admin']);
                $this->trackNotificationsCreatedDuringRun();
                $this->assertCounts($accounts, $equipment, $schedules, $rentals);
                $this->printCounts($accounts);
            });
        });
    }

    private function assertWaveConnectMySql(): void
    {
        $connection = DB::connection();
        if (
            config('database.default') !== 'mysql'
            || $connection->getDriverName() !== 'mysql'
            || $connection->getDatabaseName() !== 'waveconnect'
        ) {
            throw new LogicException('DemoDataSeeder only runs with DB_CONNECTION=mysql and database waveconnect.');
        }
    }

    /**
     * @return array{customers:Collection<int, User>,staff:Collection<int, User>,admin:User}
     */
    private function seedUsers(): array
    {
        $specifications = [
            'customers' => [
                ['first_name' => 'Maria', 'middle_name' => 'Angelica', 'last_name' => 'Reyes'],
                ['first_name' => 'Jose', 'middle_name' => 'Miguel', 'last_name' => 'Dela Cruz'],
                ['first_name' => 'Angela', 'middle_name' => 'Mae', 'last_name' => 'Bautista'],
                ['first_name' => 'Carlo', 'middle_name' => 'Luis', 'last_name' => 'Mendoza'],
                ['first_name' => 'Bianca', 'middle_name' => 'Rose', 'last_name' => 'Santos'],
                ['first_name' => 'Rafael', 'middle_name' => 'Gabriel', 'last_name' => 'Villanueva', 'suffix' => 'Jr.'],
            ],
            'staff' => [
                ['first_name' => 'Noel', 'middle_name' => 'Andres', 'last_name' => 'Castillo'],
                ['first_name' => 'Liza', 'middle_name' => 'Marie', 'last_name' => 'Manalo'],
                ['first_name' => 'Enzo', 'middle_name' => 'Miguel', 'last_name' => 'Abad'],
            ],
            'admin' => [
                ['first_name' => 'Patricia', 'middle_name' => 'Anne', 'last_name' => 'Dela Cruz'],
            ],
        ];
        $users = ['customers' => collect(), 'staff' => collect(), 'admin' => null];
        $phoneNumber = 1;

        foreach ($specifications as $group => $people) {
            foreach ($people as $index => $person) {
                $role = match ($group) {
                    'customers' => Role::Customer,
                    'staff' => Role::Staff,
                    default => Role::Admin,
                };
                $email = match ($group) {
                    'customers' => 'demo.data.customer'.str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT).'@waveconnect.test',
                    'staff' => 'demo.data.staff'.str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT).'@waveconnect.test',
                    default => 'demo.data.admin@waveconnect.test',
                };
                $phone = '0918001'.str_pad((string) $phoneNumber, 4, '0', STR_PAD_LEFT);
                $phoneNumber++;
                $existing = User::query()->where('email', $email)->first();

                if ($existing === null) {
                    if (User::query()->where('phone', $phone)->exists()) {
                        throw new LogicException("The assigned phone for {$email} is already in use.");
                    }

                    $fullName = implode(' ', array_filter([
                        $person['first_name'],
                        $person['middle_name'] ?? null,
                        $person['last_name'],
                        $person['suffix'] ?? null,
                    ]));
                    $user = User::factory()->state([
                        ...$person,
                        'name' => $fullName,
                        'email' => $email,
                        'phone' => $phone,
                        'role' => $role,
                        'password' => 'Demo@1234!',
                        'remember_token' => substr(hash('sha256', $email), 0, 10),
                    ])->create();
                    $this->rememberCreated($user, 'user:'.$email);
                } else {
                    $user = $existing;
                }

                if ($user->role !== $role) {
                    throw new LogicException("The demo login {$email} already exists with a different role.");
                }

                if ($group === 'admin') {
                    $users['admin'] = $user;
                } else {
                    $users[$group]->push($user);
                }
            }
        }

        return $users;
    }

    /**
     * @return Collection<int, Activity>
     */
    private function seedActivities(): Collection
    {
        $specifications = [
            ['seed_key' => 'activity:01', 'name' => 'Beginner Surfing Lesson', 'type' => 'surfing', 'description' => 'A friendly first lesson covering ocean safety, board control, and catching small waves.', 'price' => 650, 'duration_minutes' => 60, 'max_participants' => 4, 'image_url' => '/images/activities/surfing-beginner.jpg', 'is_active' => true],
            ['seed_key' => 'activity:02', 'name' => 'Intermediate Surfing Lesson', 'type' => 'surfing', 'description' => 'A coaching session for surfers practicing turns, paddling, and wave selection.', 'price' => 900, 'duration_minutes' => 90, 'max_participants' => 3, 'image_url' => '/images/activities/surfing-intermediate.jpg', 'is_active' => true],
            ['seed_key' => 'activity:03', 'name' => 'Skimboarding Lesson', 'type' => 'skimboarding', 'description' => 'Learn safe starts, balance, and shoreline skimboarding techniques.', 'price' => 500, 'duration_minutes' => 45, 'max_participants' => 5, 'image_url' => '/images/activities/skimboarding.jpg', 'is_active' => true],
            ['seed_key' => 'activity:guided-snorkeling-tour', 'name' => 'Guided Snorkeling Tour', 'type' => 'snorkeling', 'description' => 'A guided reef visit with a safety briefing and basic snorkeling instruction.', 'price' => 900, 'duration_minutes' => 90, 'max_participants' => 8, 'image_url' => '/images/activities/snorkeling.jpg', 'is_active' => true],
            ['seed_key' => 'activity:05', 'name' => 'Island Hopping', 'type' => 'other', 'description' => 'A half-day guided coastal trip with scheduled swimming and rest stops.', 'price' => 1800, 'duration_minutes' => 240, 'max_participants' => 10, 'image_url' => '/images/activities/island-hopping.jpg', 'is_active' => true],
            ['seed_key' => 'activity:06', 'name' => 'Stand-Up Paddle Session', 'type' => 'other', 'description' => 'A guided paddle session for beginners and returning paddlers.', 'price' => 700, 'duration_minutes' => 60, 'max_participants' => 6, 'image_url' => '/images/activities/stand-up-paddle.jpg', 'is_active' => true],
            ['seed_key' => 'activity:07', 'name' => 'Kayaking Tour', 'type' => 'other', 'description' => 'A calm-water kayak outing with equipment fitting and paddling guidance.', 'price' => 750, 'duration_minutes' => 75, 'max_participants' => 6, 'image_url' => '/images/activities/kayaking.jpg', 'is_active' => true],
            ['seed_key' => 'activity:10', 'name' => 'Kids Surf Class', 'type' => 'surfing', 'description' => 'A supervised introductory surf class for children with age-appropriate safety equipment.', 'price' => 550, 'duration_minutes' => 45, 'max_participants' => 4, 'image_url' => '/images/activities/kids-surf-class.jpg', 'is_active' => true],
        ];
        $activities = collect();

        foreach ($specifications as $specification) {
            $seedKey = $specification['seed_key'];
            unset($specification['seed_key']);
            $activity = $this->findTrackedModel($seedKey, Activity::class);
            if ($activity === null) {
                $activity = Activity::query()->firstOrCreate(
                    ['name' => $specification['name']],
                    $specification,
                );
                if ($activity->wasRecentlyCreated) {
                    $this->rememberCreated($activity, $seedKey);
                }
            }
            $activity->update($specification);
            $activities->push($activity->fresh());
        }

        return $activities;
    }

    /**
     * @return Collection<int, Instructor>
     */
    private function seedInstructors(): Collection
    {
        $specifications = [
            ['first_name' => 'Mia', 'middle_name' => 'Teresa', 'last_name' => 'Santos', 'phone' => '09180020001', 'qualifications' => 'Certified surf instructor; first aid trained.', 'specialties' => ['Surfing', 'Beginner lessons'], 'is_available' => true],
            ['first_name' => 'Ramon', 'middle_name' => 'Luis', 'last_name' => 'Dela Cruz', 'phone' => '09180020002', 'qualifications' => 'Local water-sports guide; open-water safety trained.', 'specialties' => ['Snorkeling', 'Island hopping'], 'is_available' => true],
            ['first_name' => 'Liza', 'middle_name' => 'Mae', 'last_name' => 'Manalo', 'phone' => '09180020003', 'qualifications' => 'Paddleboarding instructor; CPR certified.', 'specialties' => ['Paddleboarding', 'Kayaking'], 'is_available' => true],
            ['first_name' => 'Paolo', 'middle_name' => 'Jose', 'last_name' => 'Garcia', 'phone' => '09180020004', 'qualifications' => 'Skimboarding coach; beach safety trained.', 'specialties' => ['Skimboarding', 'Surfing'], 'is_available' => true],
            ['first_name' => 'Ana', 'middle_name' => 'Rosa', 'last_name' => 'Villanueva', 'phone' => '09180020005', 'qualifications' => 'Licensed tour guide; first aid trained.', 'specialties' => ['Island hopping', 'Snorkeling'], 'is_available' => true],
            ['first_name' => 'Marco', 'middle_name' => 'Andres', 'last_name' => 'Reyes', 'phone' => '09180020006', 'qualifications' => 'Surf safety instructor with youth coaching experience.', 'specialties' => ['Kids surf class', 'Beginner lessons'], 'is_available' => true],
            ['first_name' => 'Celine', 'middle_name' => 'Joy', 'last_name' => 'Bautista', 'phone' => '09180020007', 'qualifications' => 'Yoga teacher; beach movement and wellness facilitator.', 'specialties' => ['Beach yoga', 'Mobility'], 'is_available' => true],
            ['first_name' => 'Diego', 'middle_name' => 'Rafael', 'last_name' => 'Mendoza', 'phone' => '09180020008', 'qualifications' => 'Kayak guide; water rescue and first aid trained.', 'specialties' => ['Kayaking', 'Coastal tours'], 'is_available' => true],
            ['first_name' => 'Sofia', 'middle_name' => 'Isabel', 'last_name' => 'Castillo', 'phone' => '09180020009', 'qualifications' => 'Senior surf coach; advanced rescue certification.', 'specialties' => ['Intermediate surfing', 'Sunrise sessions'], 'is_available' => false],
            ['first_name' => 'Jose', 'middle_name' => 'Miguel', 'last_name' => 'Abad', 'phone' => '09180020010', 'qualifications' => 'Dive and snorkeling guide; marine-life interpretation.', 'specialties' => ['Snorkeling', 'Reef awareness'], 'is_available' => false],
        ];
        $instructors = collect();

        foreach ($specifications as $index => $specification) {
            $name = implode(' ', array_filter([
                $specification['first_name'],
                $specification['middle_name'] ?? null,
                $specification['last_name'],
            ]));
            $instructor = Instructor::query()->firstOrCreate(
                ['name' => $name],
                ['name' => $name, ...$specification],
            );
            $this->rememberCreated($instructor, 'instructor:'.str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT));
            $instructors->push($instructor);
        }

        return $instructors;
    }

    /**
     * @return Collection<int, Equipment>
     */
    private function seedEquipment(): Collection
    {
        $specifications = [
            ['name' => 'Longboard', 'category' => EquipmentCategory::Surfboard, 'rental_price' => 450, 'quantity_total' => 3, 'quantity_damaged' => 0, 'quantity_maintenance' => 0, 'image_path' => 'images/equipment/longboard.svg'],
            ['name' => 'Shortboard', 'category' => EquipmentCategory::Surfboard, 'rental_price' => 400, 'quantity_total' => 3, 'quantity_damaged' => 1, 'quantity_maintenance' => 1, 'image_path' => 'images/equipment/shortboard.svg'],
            ['name' => 'Skimboard', 'category' => EquipmentCategory::Skimboard, 'rental_price' => 220, 'quantity_total' => 6, 'quantity_damaged' => 0, 'quantity_maintenance' => 0, 'image_path' => 'images/equipment/skimboard.svg'],
            ['name' => 'Snorkeling Mask', 'category' => EquipmentCategory::Mask, 'rental_price' => 150, 'quantity_total' => 10, 'quantity_damaged' => 0, 'quantity_maintenance' => 0, 'image_path' => 'images/equipment/snorkel-mask.svg'],
            ['name' => 'Snorkel', 'category' => EquipmentCategory::Snorkel, 'rental_price' => 160, 'quantity_total' => 10, 'quantity_damaged' => 1, 'quantity_maintenance' => 0, 'image_path' => 'images/equipment/snorkel.svg'],
            ['name' => 'Swim Fins', 'category' => EquipmentCategory::Fins, 'rental_price' => 130, 'quantity_total' => 10, 'quantity_damaged' => 0, 'quantity_maintenance' => 0, 'image_path' => 'images/equipment/fins.svg'],
            ['name' => 'Adult Life Jacket', 'category' => EquipmentCategory::LifeJacket, 'rental_price' => 120, 'quantity_total' => 8, 'quantity_damaged' => 0, 'quantity_maintenance' => 0, 'image_path' => 'images/equipment/life-jacket-adult.svg'],
            ['name' => 'Kids Life Jacket', 'category' => EquipmentCategory::LifeJacket, 'rental_price' => 110, 'quantity_total' => 5, 'quantity_damaged' => 0, 'quantity_maintenance' => 0, 'image_path' => 'images/equipment/life-jacket-kids.svg'],
            ['name' => 'Rash Guard', 'category' => EquipmentCategory::Other, 'rental_price' => 100, 'quantity_total' => 6, 'quantity_damaged' => 0, 'quantity_maintenance' => 1, 'image_path' => 'images/equipment/rash-guard.svg'],
        ];
        $equipment = collect();

        foreach ($specifications as $specification) {
            $seedKey = 'equipment:'.$specification['category']->value.':'.Equipment::normalizeName($specification['name']);
            $item = $this->findTrackedModel($seedKey, Equipment::class);

            if ($item === null) {
                $item = Equipment::query()
                    ->matchingName($specification['name'], $specification['category'])
                    ->orderBy('id')
                    ->first();

                if ($item === null) {
                    $item = Equipment::query()->create([
                        ...$specification,
                        'condition' => EquipmentCondition::Good,
                        'status' => 'available',
                        'quantity_rented' => 0,
                        'low_stock_threshold' => 2,
                        'is_active' => true,
                    ]);
                    $this->rememberCreated($item, $seedKey);
                }
            }

            if ($item->exists && ! $item->wasRecentlyCreated) {
                $item->update([
                    'name' => $specification['name'],
                    'category' => $specification['category'],
                    'rental_price' => $specification['rental_price'],
                    'image_path' => $specification['image_path'],
                    'is_active' => true,
                ]);
            }
            $equipment->push($item->fresh());
        }

        return $equipment;
    }

    /**
     * @param  Collection<int, Activity>  $activities
     * @param  Collection<int, Instructor>  $instructors
     * @return list<ActivitySchedule>
     */
    private function seedSchedules(Collection $activities, Collection $instructors): array
    {
        $activeActivities = $activities->where('is_active', true)->values();
        $availableInstructors = $instructors->where('is_available', true)->values();
        $schedules = [];
        $today = Carbon::today();

        $number = 0;
        for ($day = 1; $day <= 14; $day++) {
            foreach ([8, 13] as $hour) {
                $number++;
                $seedKey = 'schedule:upcoming:'.str_pad((string) $number, 2, '0', STR_PAD_LEFT);
                $activity = $activeActivities[($number - 1) % $activeActivities->count()];
                $instructor = $availableInstructors[($number - 1) % $availableInstructors->count()];
                $date = $today->copy()->addDays($day)->toDateString();
                $startTime = sprintf('%02d:00:00', $hour);
                $duration = (int) ceil(((int) $activity->duration_minutes) / 60);
                $endTime = sprintf('%02d:00:00', $hour + max(1, $duration));
                $schedule = $this->findTrackedModel($seedKey, ActivitySchedule::class);

                if ($schedule !== null) {
                    if (! $schedule->reservations()->where('status', ReservationStatus::Completed->value)->exists()) {
                        $schedule->update([
                            'date' => $date,
                            'activity_id' => $activity->id,
                            'instructor_id' => $instructor->id,
                            'start_time' => $startTime,
                            'end_time' => $endTime,
                            'capacity' => $activity->max_participants,
                        ]);
                    }
                } else {
                    $schedule = ActivitySchedule::query()->firstOrCreate(
                        [
                            'activity_id' => $activity->id,
                            'instructor_id' => $instructor->id,
                            'date' => $date,
                            'start_time' => $startTime,
                        ],
                        [
                            'end_time' => $endTime,
                            'capacity' => $activity->max_participants,
                            'booked_count' => 0,
                        ],
                    );
                    $this->rememberCreated($schedule, $seedKey);
                }

                $schedules[$number] = $schedule->fresh();
            }
        }

        return $schedules;
    }

    /**
     * @param  Collection<int, User>  $customers
     * @param  list<ActivitySchedule>  $schedules
     * @return list<Reservation>
     */
    private function seedReservations(Collection $customers, array $schedules): array
    {
        $service = app(ReservationService::class);
        $plans = [
            ['status' => ReservationStatus::Pending],
            ['status' => ReservationStatus::Pending],
            ['status' => ReservationStatus::Confirmed],
            ['status' => ReservationStatus::Confirmed, 'paid' => true],
            ['status' => ReservationStatus::Rejected],
            ['status' => ReservationStatus::Rejected],
            ['status' => ReservationStatus::Completed, 'paid' => true, 'historical' => true],
            ['status' => ReservationStatus::Completed, 'historical' => true],
            ['status' => ReservationStatus::Cancelled],
            ['status' => ReservationStatus::Cancelled, 'paid' => true],
        ];
        $reservations = [];

        foreach ($plans as $index => $plan) {
            $number = $index + 1;
            $seedKey = 'reservation:'.str_pad((string) $number, 2, '0', STR_PAD_LEFT);
            $notes = 'DEMO-DATA:reservation:'.str_pad((string) $number, 2, '0', STR_PAD_LEFT);
            $customer = $customers[$index % $customers->count()];
            $schedule = $schedules[$number];
            $reservation = $this->findTrackedModel($seedKey, Reservation::class)
                ?? Reservation::query()->where('user_id', $customer->id)->where('notes', $notes)->first();

            if ($reservation === null) {
                $reservation = $service->create($customer, [
                    'activity_schedule_id' => $schedule->id,
                    'participants' => 1,
                    'notes' => null,
                ]);
                $this->rememberRecord('reservations', (string) $reservation->id, $seedKey);
                $reservation = $reservation->refresh();

                $targetStatus = $plan['status'];
                if (
                    $targetStatus === ReservationStatus::Confirmed
                    || $targetStatus === ReservationStatus::Completed
                    || ($targetStatus === ReservationStatus::Cancelled && ($plan['paid'] ?? false))
                ) {
                    $reservation = $service->transition($reservation, ReservationStatus::Confirmed);
                } elseif ($targetStatus === ReservationStatus::Rejected || $targetStatus === ReservationStatus::Cancelled) {
                    $reservation = $service->transition($reservation, $targetStatus);
                }

                if ($plan['paid'] ?? false) {
                    $reservation = $service->recordPayment($reservation, [
                        'payment_method' => 'cash',
                        'amount_received' => (string) $reservation->total_amount,
                    ]);
                }

                if ($targetStatus === ReservationStatus::Completed) {
                    $reservation = $service->transition($reservation, ReservationStatus::Completed);
                } elseif ($targetStatus === ReservationStatus::Cancelled && ($plan['paid'] ?? false)) {
                    $reservation = $service->transition($reservation, ReservationStatus::Cancelled);
                }

                if ($plan['historical'] ?? false) {
                    $pastDate = Carbon::today()->subDays($number - 5);
                    DB::table('activity_schedules')->where('id', $schedule->id)->update([
                        'date' => $pastDate->toDateString(),
                        'updated_at' => now(),
                    ]);
                    DB::table('reservations')->where('id', $reservation->id)->update([
                        'created_at' => $pastDate->copy()->setTime(8, 0),
                        'updated_at' => now(),
                        ...(($plan['paid'] ?? false) ? ['paid_at' => $pastDate->copy()->setTime(8, 20)] : []),
                    ]);
                }
            }

            if ($reservation->notes === $notes) {
                $reservation->update(['notes' => null]);
            }
            $reservations[$number] = $reservation->fresh();
        }

        return $reservations;
    }

    /**
     * @param  Collection<int, User>  $customers
     * @param  Collection<int, User>  $staff
     * @param  Collection<int, Equipment>  $equipment
     * @return list<RentalTransaction>
     */
    private function seedRentals(Collection $customers, Collection $staff, Collection $equipment): array
    {
        $service = app(RentalService::class);
        $plans = [
            ['mode' => 'requested', 'equipment' => 0],
            ['mode' => 'requested', 'equipment' => 1],
            ['mode' => 'cancel_paid', 'equipment' => 2],
            ['mode' => 'overdue_unpaid', 'equipment' => 8],
            ['mode' => 'overdue_paid', 'equipment' => 8],
            ['mode' => 'checked_out', 'equipment' => 6],
            ['mode' => 'returned_good_paid', 'equipment' => 7],
            ['mode' => 'returned_good_unpaid', 'equipment' => 5],
            ['mode' => 'returned_damaged_paid', 'equipment' => 0],
            ['mode' => 'returned_late_paid', 'equipment' => 1],
            ['mode' => 'cancel_unpaid', 'equipment' => 4],
            ['mode' => 'returned_maintenance_paid', 'equipment' => 9],
        ];
        $rentals = [];
        $notificationManager = Notification::getFacadeRoot();

        foreach ($plans as $index => $plan) {
            $number = $index + 1;
            $seedKey = 'rental:'.str_pad((string) $number, 2, '0', STR_PAD_LEFT);
            $marker = 'DEMO-DATA-RENTAL-'.str_pad((string) $number, 2, '0', STR_PAD_LEFT);
            $rental = $this->findTrackedModel($seedKey, RentalTransaction::class)
                ?? RentalTransaction::query()->where('guest_name', $marker)->first();

            if ($rental?->guest_name === $marker) {
                $rental->update(['guest_name' => null]);
            }

            if ($rental === null) {
                $customer = $customers[$index % $customers->count()];
                Notification::fake();
                try {
                    $rental = $service->request($customer, [
                        'items' => [[
                            'equipment_id' => $equipment[$plan['equipment']]->id,
                            'quantity' => 1,
                        ]],
                        'due_at' => now()->addDay()->toIso8601String(),
                    ]);
                } finally {
                    Notification::swap($notificationManager);
                }
                $this->rememberRecord('rental_transactions', (string) $rental->id, $seedKey);

                foreach ($rental->items()->get() as $item) {
                    $this->rememberRecord(
                        'rental_items',
                        (string) $item->id,
                        $seedKey.':item:'.$item->equipment_id,
                    );
                }

                $mode = $plan['mode'];
                if ($mode === 'cancel_paid') {
                    $rental->update([
                        'payment_status' => 'paid',
                        'payment_method' => 'cash',
                        'paid_amount' => $rental->total_amount,
                        'paid_at' => now(),
                        'balance_due' => '0.00',
                    ]);
                    $rental = $service->cancel($rental);
                } elseif ($mode === 'cancel_unpaid') {
                    $rental = $service->cancel($rental);
                } elseif (in_array($mode, ['requested'], true)) {
                    // Requested rentals intentionally remain available for staff checkout.
                } else {
                    $payment = str_ends_with($mode, '_paid') || $mode === 'overdue_paid'
                        ? [
                            'payment_method' => 'cash',
                            'amount_received' => (string) $rental->total_amount,
                        ]
                        : null;
                    $rental = $service->checkout($rental, $staff[0], $payment);

                    if (str_starts_with($mode, 'overdue_')) {
                        $rental->update(['due_at' => now()->subHours(2)]);
                    } elseif (str_starts_with($mode, 'returned_')) {
                        if ($mode === 'returned_late_paid') {
                            $rental->update(['due_at' => now()->subHours(3)]);
                        }

                        $returnItem = [
                            'equipment_id' => $equipment[$plan['equipment']]->id,
                            'returned_good_qty' => $mode === 'returned_damaged_paid' || $mode === 'returned_maintenance_paid' ? 0 : 1,
                            'returned_damaged_qty' => $mode === 'returned_damaged_paid' ? 1 : 0,
                            'returned_maintenance_qty' => $mode === 'returned_maintenance_paid' ? 1 : 0,
                        ];
                        if ($mode === 'returned_damaged_paid') {
                            $returnItem['damage_fee'] = '250.00';
                            $returnItem['damage_notes'] = 'Returned with damage to the board.';
                        }

                        $rental = $service->returnRental($rental, $staff[0], ['items' => [$returnItem]]);
                        if ($mode === 'returned_late_paid' && (float) $rental->late_fee > 0) {
                            $rental = $service->recordFeePayment($rental, [
                                'fee_type' => 'late_fee',
                                'payment_method' => 'cash',
                                'amount_received' => (string) $rental->late_fee,
                            ]);
                        }
                    }
                }
            }

            $rental->items()
                ->where('damage_notes', 'Demo damage charge for seeded return.')
                ->update(['damage_notes' => 'Returned with damage to the board.']);
            $rentals[$number] = $rental->fresh();
        }

        return $rentals;
    }

    /**
     * @param  array{customers:Collection<int, User>,staff:Collection<int, User>,admin:User}  $accounts
     * @param  list<Reservation>  $reservations
     * @param  list<RentalTransaction>  $rentals
     * @param  Collection<int, Equipment>  $equipment
     */
    private function seedNotifications(
        array $accounts,
        array $reservations,
        array $rentals,
        Collection $equipment,
    ): void {
        $events = [
            [
                'event' => 'reservation.confirmed',
                'title' => 'Reservation confirmed',
                'message' => 'Your activity reservation has been confirmed.',
                'url' => '/bookings',
                'icon' => 'calendar',
                'related_type' => 'reservation',
                'related_id' => $reservations[3]->id,
            ],
            [
                'event' => 'rental.due_soon',
                'title' => 'Rental due soon',
                'message' => 'A rental is approaching its due time.',
                'url' => '/bookings',
                'icon' => 'equipment',
                'related_type' => 'rental',
                'related_id' => $rentals[6]->id,
            ],
            [
                'event' => 'reservation.confirmed',
                'title' => 'Reservation confirmed',
                'message' => 'Your activity reservation has been confirmed.',
                'url' => '/bookings',
                'icon' => 'calendar',
                'related_type' => 'reservation',
                'related_id' => $reservations[2]->id,
            ],
            [
                'event' => 'equipment.returned_damaged',
                'title' => 'Damaged equipment returned',
                'message' => 'A rental includes an item returned damaged.',
                'url' => '/staff/equipment',
                'icon' => 'equipment',
                'related_type' => 'rental',
                'related_id' => $rentals[9]->id,
            ],
            [
                'event' => 'equipment.low_stock',
                'title' => 'Equipment is low on stock',
                'message' => 'An equipment item has reached its low-stock threshold.',
                'url' => '/staff/equipment',
                'icon' => 'equipment',
                'related_type' => 'equipment',
                'related_id' => $equipment[2]->id,
            ],
            [
                'event' => 'user.created',
                'title' => 'New customer account',
                'message' => 'A customer account was created for a booking.',
                'url' => '/notifications',
                'icon' => 'users',
                'related_type' => 'user',
                'related_id' => $accounts['customers'][0]->id,
            ],
            [
                'event' => 'reservation.requested',
                'title' => 'New reservation request',
                'message' => 'A customer submitted an activity reservation.',
                'url' => '/staff/reservations',
                'icon' => 'calendar',
                'related_type' => 'reservation',
                'related_id' => $reservations[1]->id,
            ],
            [
                'event' => 'rental.returned',
                'title' => 'Rental returned',
                'message' => 'A rental was returned.',
                'url' => '/bookings',
                'icon' => 'equipment',
                'related_type' => 'rental',
                'related_id' => $rentals[7]->id,
            ],
            [
                'event' => 'rental.payment_received',
                'title' => 'Payment received',
                'message' => 'A rental payment was recorded.',
                'url' => '/bookings',
                'icon' => 'receipt',
                'related_type' => 'rental',
                'related_id' => $rentals[7]->id,
            ],
            [
                'event' => 'reservation.completed',
                'title' => 'Activity completed',
                'message' => 'An activity reservation has been completed.',
                'url' => '/bookings',
                'icon' => 'calendar',
                'related_type' => 'reservation',
                'related_id' => $reservations[4]->id,
            ],
        ];
        $delivery = app(NotificationDeliveryService::class);
        $groups = [
            'customer' => $accounts['customers'],
            'staff' => $accounts['staff'],
            'admin' => collect([$accounts['admin']]),
        ];

        foreach ($groups as $role => $recipients) {
            foreach ($events as $index => $event) {
                $notificationNumber = $index + 1;
                $recipient = $recipients[$index % $recipients->count()];
                $dedupeKey = 'demo-data:'.$role.':'.str_pad((string) $notificationNumber, 2, '0', STR_PAD_LEFT);

                $delivery->sendToUser(
                    $recipient,
                    $event['event'],
                    $event['title'],
                    $event['message'],
                    $event['url'],
                    $event['icon'],
                    $event['related_type'],
                    $event['related_id'],
                    $dedupeKey,
                );

                $notification = $recipient->notifications()
                    ->where('data->dedupe_key', $dedupeKey)
                    ->first();
                if ($notification !== null) {
                    $data = $notification->data;
                    $data['title'] = $event['title'];
                    $data['message'] = $event['message'];
                    $notification->forceFill(['data' => $data])->save();
                }

                if ($notificationNumber % 2 === 0) {
                    $recipient->notifications()
                        ->where('data->dedupe_key', $dedupeKey)
                        ->update(['read_at' => now()->subDays($notificationNumber % 4)]);
                }
            }
        }
    }

    private function seedExpenses(User $admin): void
    {
        if (! Schema::hasTable('expenses')) {
            $this->command?->line('Expenses skipped: the expenses table is not installed.');

            return;
        }

        $descriptions = [
            'Surfboard repair materials',
            'Instructor first-aid training',
            'Snorkel cleaning supplies',
            'Kayak maintenance',
            'Life jacket replacements',
            'Beach yoga mats',
            'Paddleboard fin replacements',
            'Island tour fuel',
            'Skimboard wax and supplies',
            'Water safety equipment',
        ];
        $categories = ['instructor_pay', 'maintenance', 'supplies', 'other'];
        for ($index = 1; $index <= 10; $index++) {
            $seedKey = 'expense:'.str_pad((string) $index, 2, '0', STR_PAD_LEFT);
            $description = $descriptions[$index - 1];
            $trackedRecord = DB::table('demo_data_records')->where('seed_key', $seedKey)->first();
            if ($trackedRecord !== null) {
                DB::table('expenses')->where('id', $trackedRecord->record_id)->update([
                    'description' => $description,
                    'updated_at' => now(),
                ]);

                continue;
            }

            $existing = DB::table('expenses')->where('description', $description)->first();

            if ($existing !== null) {
                continue;
            }

            $id = DB::table('expenses')->insertGetId([
                'description' => $description,
                'category' => $categories[($index - 1) % count($categories)],
                'amount' => 500 + ($index * 125),
                'expense_date' => Carbon::today()->subDays($index),
                'recorded_by' => $admin->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->rememberRecord('expenses', (string) $id, $seedKey);
        }
    }

    private function trackNotificationsCreatedDuringRun(): void
    {
        $query = DB::table('notifications');
        if ($this->notificationIdsBefore !== []) {
            $query->whereNotIn('id', $this->notificationIdsBefore);
        }

        foreach ($query->pluck('id') as $id) {
            $this->rememberRecord('notifications', (string) $id, 'notification:'.(string) $id);
        }
    }

    private function assertCounts(
        array $accounts,
        Collection $equipment,
        array $schedules,
        array $rentals,
    ): void {
        $requiredCounts = [
            'users' => 10,
            'activities' => 8,
            'instructors' => 10,
            'equipment' => 9,
            'activity_schedules' => 10,
            'reservations' => 10,
            'rental_transactions' => 10,
            'rental_items' => 10,
            'notifications' => 30,
        ];
        if (Schema::hasTable('expenses')) {
            $requiredCounts['expenses'] = 10;
        }

        foreach ($requiredCounts as $table => $minimum) {
            if (DB::table($table)->count() < $minimum) {
                throw new LogicException("The {$table} table is below its required sample-data count.");
            }
        }

        foreach ([
            'customers' => 6,
            'staff' => 3,
        ] as $group => $minimum) {
            if ($accounts[$group]->count() < $minimum) {
                throw new LogicException("DemoDataSeeder did not create enough {$group} accounts.");
            }
        }

        if (! $accounts['admin'] instanceof User) {
            throw new LogicException('DemoDataSeeder did not create an admin account.');
        }

        $demoEquipmentIds = $equipment->pluck('id')->all();
        $invalidStock = Equipment::query()
            ->whereIn('id', $demoEquipmentIds)
            ->whereRaw('quantity_rented + quantity_damaged + quantity_maintenance > quantity_total')
            ->exists();
        if ($invalidStock) {
            throw new LogicException('Demo equipment has an inconsistent stock count.');
        }

        $lowStockItem = $equipment[1] ?? null;
        if (
            $lowStockItem === null
            || $lowStockItem->quantity_available < 1
            || $lowStockItem->quantity_available > $lowStockItem->low_stock_threshold
        ) {
            throw new LogicException('The demo low-stock equipment item is not at its configured threshold.');
        }

        $upcomingScheduleCount = 0;
        foreach ($schedules as $schedule) {
            $expectedBooked = (int) Reservation::query()
                ->where('activity_schedule_id', $schedule->id)
                ->whereIn('status', [
                    ReservationStatus::Pending->value,
                    ReservationStatus::Confirmed->value,
                    ReservationStatus::Completed->value,
                ])
                ->sum('participants');
            if ($schedule->booked_count !== $expectedBooked) {
                throw new LogicException("Schedule {$schedule->id} has a booked count that does not match reservations.");
            }

            if (
                $schedule->date->greaterThanOrEqualTo(Carbon::tomorrow())
                && $schedule->date->lessThanOrEqualTo(Carbon::today()->addDays(14))
            ) {
                $upcomingScheduleCount++;
            }
        }
        if ($upcomingScheduleCount < 10) {
            throw new LogicException('Fewer than 10 demo schedules fall within the next 14 days.');
        }

        $overdueCheckedOut = collect($rentals)
            ->filter(fn (RentalTransaction $rental): bool => (
                $rental->status === RentalStatus::CheckedOut
                && $rental->due_at !== null
                && $rental->due_at->isPast()
            ))
            ->count();
        if ($overdueCheckedOut < 1 || $overdueCheckedOut > 2) {
            throw new LogicException('Demo rentals must include one or two overdue checked-out records.');
        }

        $rentalStatuses = collect($rentals)->pluck('status')->map(fn ($status) => $status->value)->unique();
        if (! collect(['requested', 'checked_out', 'returned', 'cancelled'])->every(
            fn (string $status): bool => $rentalStatuses->contains($status),
        )) {
            throw new LogicException('Demo rentals are missing one or more required lifecycle states.');
        }

        $paymentStatuses = collect($rentals)->pluck('payment_status')->unique();
        if (! collect(['paid', 'unpaid', 'refunded'])->every(
            fn (string $status): bool => $paymentStatuses->contains($status),
        )) {
            throw new LogicException('Demo rentals are missing a required payment state.');
        }

        foreach (['customer', 'staff', 'admin'] as $role) {
            $users = match ($role) {
                'customer' => $accounts['customers'],
                'staff' => $accounts['staff'],
                default => collect([$accounts['admin']]),
            };
            $demoNotificationCount = $users
                ->flatMap(fn (User $user) => $user->notifications()->get())
                ->filter(fn ($notification): bool => str_starts_with(
                    (string) ($notification->data['dedupe_key'] ?? ''),
                    'demo-data:'.$role.':',
                ))
                ->count();
            if ($demoNotificationCount < 10) {
                throw new LogicException("The demo {$role} role has fewer than 10 demo notifications.");
            }
        }
    }

    private function printCounts(array $accounts): void
    {
        if ($this->command === null) {
            return;
        }

        $tables = [
            'users',
            'activities',
            'instructors',
            'equipment',
            'activity_schedules',
            'reservations',
            'rental_transactions',
            'rental_items',
            'notifications',
        ];
        if (Schema::hasTable('expenses')) {
            $tables[] = 'expenses';
        }

        $this->command->table(
            ['Table', 'Total rows'],
            collect($tables)->map(fn (string $table): array => [$table, DB::table($table)->count()])->all(),
        );
        $this->command->table(
            ['Role', 'New demo accounts'],
            [
                ['customer', $accounts['customers']->count()],
                ['staff', $accounts['staff']->count()],
                ['admin', 1],
            ],
        );
    }

    private function findTrackedModel(string $seedKey, string $modelClass): ?Model
    {
        $record = DB::table('demo_data_records')->where('seed_key', $seedKey)->first();
        if ($record === null) {
            return null;
        }

        $model = $modelClass::query()->find($record->record_id);
        if ($model === null) {
            throw new LogicException("Registered demo record {$seedKey} is missing; use demo:reset before reseeding.");
        }

        return $model;
    }

    private function rememberCreated(Model $model, string $seedKey): void
    {
        if ($model->wasRecentlyCreated) {
            $this->rememberRecord($model->getTable(), (string) $model->getKey(), $seedKey);
        }
    }

    private function rememberRecord(string $table, string $recordId, string $seedKey): void
    {
        $existing = DB::table('demo_data_records')->where('seed_key', $seedKey)->first();
        if ($existing !== null) {
            if ($existing->table_name !== $table || (string) $existing->record_id !== $recordId) {
                throw new LogicException("Demo registry key {$seedKey} already points to another record.");
            }

            return;
        }

        DB::table('demo_data_records')->insert([
            'seed_key' => $seedKey,
            'table_name' => $table,
            'record_id' => $recordId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
