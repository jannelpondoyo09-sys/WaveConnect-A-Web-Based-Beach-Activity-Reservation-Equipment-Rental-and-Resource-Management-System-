<?php

namespace Database\Seeders;

use App\Enums\EquipmentCategory;
use App\Enums\EquipmentCondition;
use App\Enums\EquipmentStatus;
use App\Enums\Role;
use App\Models\Activity;
use App\Models\ActivitySchedule;
use App\Models\Equipment;
use App\Models\Instructor;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['name' => 'Surfing Lesson', 'type' => 'surfing', 'description' => 'Learn to ride Dahican’s waves with a local instructor.', 'price' => 750, 'duration_minutes' => 60, 'max_participants' => 4, 'image_url' => null, 'is_active' => true],
            ['name' => 'Skimboarding Lesson', 'type' => 'skimboarding', 'description' => 'Get started skimboarding on Dahican’s shoreline.', 'price' => 500, 'duration_minutes' => 45, 'max_participants' => 5, 'image_url' => null, 'is_active' => true],
            ['name' => 'Snorkeling Tour', 'type' => 'snorkeling', 'description' => 'Explore the clear water and marine life with a local guide.', 'price' => 900, 'duration_minutes' => 90, 'max_participants' => 6, 'image_url' => null, 'is_active' => true],
            ['name' => 'Stand-Up Paddleboarding', 'type' => 'paddleboarding', 'description' => 'Enjoy a guided paddle along the coast.', 'price' => 650, 'duration_minutes' => 60, 'max_participants' => 4, 'image_url' => null, 'is_active' => true],
        ] as $activity) {
            Activity::updateOrCreate(['name' => $activity['name']], $activity);
        }

        foreach ([
            ['name' => 'Mia Santos', 'phone' => '09171230001', 'qualifications' => 'Certified surf instructor; first aid trained', 'specialties' => ['Surfing', 'Beginner lessons'], 'is_available' => true],
            ['name' => 'Ramon Dela Cruz', 'phone' => '09171230002', 'qualifications' => 'Local water-sports guide; first aid trained', 'specialties' => ['Skimboarding', 'Snorkeling'], 'is_available' => true],
            ['name' => 'Liza Manalo', 'phone' => '09171230003', 'qualifications' => 'Paddleboarding instructor; water safety trained', 'specialties' => ['Stand-up paddleboarding', 'Snorkeling'], 'is_available' => true],
        ] as $instructor) {
            Instructor::updateOrCreate(['name' => $instructor['name']], $instructor);
        }

        foreach ([
            ['name' => 'Longboard', 'category' => EquipmentCategory::Surfboard, 'rental_price' => 350, 'quantity_total' => 3, 'condition' => EquipmentCondition::Good, 'status' => EquipmentStatus::Available],
            ['name' => 'Shortboard', 'category' => EquipmentCategory::Surfboard, 'rental_price' => 350, 'quantity_total' => 3, 'condition' => EquipmentCondition::Good, 'status' => EquipmentStatus::Available],
            ['name' => 'Skimboard', 'category' => EquipmentCategory::Skimboard, 'rental_price' => 200, 'quantity_total' => 6, 'condition' => EquipmentCondition::Good, 'status' => EquipmentStatus::Available],
            ['name' => 'Snorkeling Mask', 'category' => EquipmentCategory::Mask, 'rental_price' => 150, 'quantity_total' => 10, 'condition' => EquipmentCondition::Good, 'status' => EquipmentStatus::Available],
            ['name' => 'Snorkel', 'category' => EquipmentCategory::Snorkel, 'rental_price' => 150, 'quantity_total' => 10, 'condition' => EquipmentCondition::Fair, 'status' => EquipmentStatus::Available],
            ['name' => 'Swim Fins', 'category' => EquipmentCategory::Fins, 'rental_price' => 100, 'quantity_total' => 10, 'condition' => EquipmentCondition::Good, 'status' => EquipmentStatus::Available],
            ['name' => 'Adult Life Jacket', 'category' => EquipmentCategory::LifeJacket, 'rental_price' => 100, 'quantity_total' => 8, 'condition' => EquipmentCondition::Good, 'status' => EquipmentStatus::Available],
            ['name' => 'Kids Life Jacket', 'category' => EquipmentCategory::LifeJacket, 'rental_price' => 100, 'quantity_total' => 5, 'condition' => EquipmentCondition::Good, 'status' => EquipmentStatus::Available],
            ['name' => 'Rash Guard', 'category' => EquipmentCategory::Other, 'rental_price' => 100, 'quantity_total' => 6, 'condition' => EquipmentCondition::Good, 'status' => EquipmentStatus::Available],
        ] as $equipment) {
            $item = Equipment::query()
                ->matchingName($equipment['name'], $equipment['category'])
                ->first() ?? new Equipment();
            $item->fill($equipment);
            $item->save();
        }

        foreach ([
            ['first_name' => 'Ava', 'middle_name' => 'Maria', 'last_name' => 'Santos', 'email' => 'customer@waveconnect.test', 'phone' => '09170000001', 'role' => Role::Customer],
            ['first_name' => 'Noel', 'middle_name' => null, 'last_name' => 'Reyes', 'email' => 'staff@waveconnect.test', 'phone' => '09170000002', 'role' => Role::Staff],
            ['first_name' => 'Kai', 'middle_name' => 'Dela', 'last_name' => 'Cruz', 'email' => 'admin@waveconnect.test', 'phone' => '09170000003', 'role' => Role::Admin],
        ] as $user) {
            User::updateOrCreate(
                ['email' => $user['email']],
                [...$user, 'password' => 'Demo@1234!'],
            );
        }

        $instructors = Instructor::query()->orderBy('id')->get();
        $activities = Activity::query()->orderBy('id')->get();
        $day = Carbon::today()->addDay();
        $slots = [
            ['start' => '08:00:00', 'end' => '09:00:00', 'instructor' => 0],
            ['start' => '09:30:00', 'end' => '10:15:00', 'instructor' => 1],
            ['start' => '11:00:00', 'end' => '12:30:00', 'instructor' => 1],
            ['start' => '13:00:00', 'end' => '14:00:00', 'instructor' => 2],
        ];

        foreach ($slots as $index => $slot) {
            $activity = $activities->get($index);
            $instructor = $instructors->get($slot['instructor']);

            if ($activity === null || $instructor === null) {
                continue;
            }

            ActivitySchedule::updateOrCreate(
                [
                    'activity_id' => $activity->id,
                    'date' => $day->toDateString(),
                    'start_time' => $slot['start'],
                ],
                [
                    'instructor_id' => $instructor->id,
                    'end_time' => $slot['end'],
                    'capacity' => $activity->max_participants,
                    'booked_count' => 0,
                ],
            );
        }
    }
}
