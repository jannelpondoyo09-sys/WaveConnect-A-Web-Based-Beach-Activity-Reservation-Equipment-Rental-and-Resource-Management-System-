<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Activity;
use App\Models\ActivitySchedule;
use App\Models\Instructor;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class ActivityScheduleApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_activity_listing_only_returns_active_activities(): void
    {
        $this->createActivity('Public Surfing', true);
        $this->createActivity('Private Activity', false);

        $this->getJson('/api/v1/activities')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.name', 'Public Surfing');
    }

    public function test_only_admins_can_include_inactive_activities_in_listing(): void
    {
        $this->createActivity('Public Surfing', true);
        $this->createActivity('Hidden Activity', false);

        $this->getJson('/api/v1/activities')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1);

        $customer = $this->createUser('inactive-list-customer@example.test', Role::Customer);
        $customerToken = $customer->createToken('test')->plainTextToken;
        $this->withToken($customerToken)
            ->getJson('/api/v1/admin/activities')
            ->assertForbidden();

        Auth::forgetGuards();
        $admin = $this->createUser('inactive-list-admin@example.test', Role::Admin);
        $adminToken = $admin->createToken('test')->plainTextToken;
        $this->withToken($adminToken)
            ->getJson('/api/v1/admin/activities')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 2);
    }

    public function test_public_activity_listing_can_filter_by_type_and_returns_the_type(): void
    {
        $this->createActivity('Surfing Lesson', true, 'surfing');
        $this->createActivity('Snorkeling Tour', true, 'snorkeling');

        $this->getJson('/api/v1/activities?type=surfing')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.name', 'Surfing Lesson')
            ->assertJsonPath('data.items.0.type', 'surfing');
    }

    public function test_only_admins_can_create_activities(): void
    {
        $customer = $this->createUser('activity-customer@example.test', Role::Customer);
        $customerToken = $customer->createToken('test')->plainTextToken;
        $payload = $this->activityPayload('New Activity');

        $this->withToken($customerToken)
            ->postJson('/api/v1/activities', $payload)
            ->assertForbidden();

        Auth::forgetGuards();
        $admin = $this->createUser('activity-admin@example.test', Role::Admin);
        $adminToken = $admin->createToken('test')->plainTextToken;

        $this->withToken($adminToken)
            ->postJson('/api/v1/activities', $payload)
            ->assertCreated()
            ->assertJsonPath('data.activity.name', 'New Activity');
    }

    public function test_only_admins_can_manage_instructors(): void
    {
        $customer = $this->createUser('instructor-customer@example.test', Role::Customer);
        $customerToken = $customer->createToken('test')->plainTextToken;
        $payload = [
            'name' => 'Ari Instructor',
            'phone' => '09171234567',
            'qualifications' => 'Water safety trained',
            'specialties' => ['Surfing'],
            'is_available' => true,
        ];

        $this->withToken($customerToken)
            ->postJson('/api/v1/instructors', $payload)
            ->assertForbidden();

        Auth::forgetGuards();
        $admin = $this->createUser('instructor-admin@example.test', Role::Admin);
        $adminToken = $admin->createToken('test')->plainTextToken;
        $created = $this->withToken($adminToken)
            ->postJson('/api/v1/instructors', $payload)
            ->assertCreated()
            ->assertJsonPath('data.instructor.name', 'Ari Instructor');

        $instructorId = $created->json('data.instructor.id');
        $this->withToken($adminToken)
            ->getJson('/api/v1/instructors')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1);
        $this->withToken($adminToken)
            ->putJson("/api/v1/instructors/{$instructorId}", [...$payload, 'is_available' => false])
            ->assertOk()
            ->assertJsonPath('data.instructor.is_available', false);
        $this->withToken($adminToken)
            ->deleteJson("/api/v1/instructors/{$instructorId}")
            ->assertOk();
    }

    public function test_schedule_service_rejects_overlaps_but_allows_adjacent_sessions(): void
    {
        $activity = $this->createActivity('Surfing');
        $instructor = $this->createInstructor();
        $staff = $this->createUser('schedule-staff@example.test', Role::Staff);
        $token = $staff->createToken('test')->plainTextToken;
        $date = Carbon::tomorrow()->toDateString();

        $firstSchedule = $this->withToken($token)
            ->postJson('/api/v1/schedules', $this->schedulePayload($activity, $instructor, $date, '09:00', '10:00'))
            ->assertCreated()
            ->assertJsonPath('data.schedule.remaining_capacity', 4);

        $this->withToken($token)
            ->postJson('/api/v1/schedules', $this->schedulePayload($activity, $instructor, $date, '09:30', '10:30'))
            ->assertUnprocessable()
            ->assertJsonPath('errors.instructor_id.0', 'The instructor already has a schedule during this time.');

        $this->withToken($token)
            ->postJson('/api/v1/schedules', $this->schedulePayload($activity, $instructor, $date, '10:00', '11:00'))
            ->assertCreated();

        $overCapacityPayload = $this->schedulePayload($activity, $instructor, $date, '12:00', '13:00');
        $overCapacityPayload['capacity'] = $activity->max_participants + 1;
        $this->withToken($token)
            ->postJson('/api/v1/schedules', $overCapacityPayload)
            ->assertUnprocessable()
            ->assertJsonPath('errors.capacity.0', 'Schedule capacity cannot exceed the activity participant limit.');

        $this->getJson("/api/v1/instructors/{$instructor->id}/availability?date={$date}&start_time=09:30&end_time=10:30")
            ->assertOk()
            ->assertJsonPath('data.available_for_requested_time', false);

        $this->getJson("/api/v1/instructors/{$instructor->id}/availability?date={$date}&start_time=11:00&end_time=12:00")
            ->assertOk()
            ->assertJsonPath('data.available_for_requested_time', true);

        $this->withToken($token)
            ->patchJson(
                "/api/v1/schedules/{$firstSchedule->json('data.schedule.id')}/instructor",
                ['instructor_id' => null],
            )
            ->assertOk()
            ->assertJsonPath('data.schedule.instructor_id', null);
    }

    public function test_staff_session_list_includes_assigned_instructor_and_active_and_completed_participants(): void
    {
        $activity = $this->createActivity('Staff Session Surfing');
        $instructor = $this->createInstructor();
        $schedule = ActivitySchedule::query()->create([
            'activity_id' => $activity->id,
            'instructor_id' => $instructor->id,
            'date' => Carbon::today()->toDateString(),
            'start_time' => '10:00',
            'end_time' => '11:00',
            'capacity' => 4,
            'booked_count' => 2,
        ]);
        $customer = $this->createUser('session-participant@example.test', Role::Customer);
        Reservation::query()->create([
            'user_id' => $customer->id,
            'activity_schedule_id' => $schedule->id,
            'participants' => 2,
            'status' => 'confirmed',
        ]);
        $pastCustomer = $this->createUser('session-completed-participant@example.test', Role::Customer);
        Reservation::query()->create([
            'user_id' => $pastCustomer->id,
            'activity_schedule_id' => $schedule->id,
            'participants' => 1,
            'status' => 'completed',
        ]);
        $staff = $this->createUser('session-list-staff@example.test', Role::Staff);
        $token = $staff->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/staff/sessions')
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $schedule->id)
            ->assertJsonPath('data.items.0.instructor.name', 'Test Instructor')
            ->assertJsonCount(2, 'data.items.0.participants')
            ->assertJsonFragment(['participants' => 2, 'status' => 'confirmed'])
            ->assertJsonFragment(['participants' => 1, 'status' => 'completed']);

        Auth::forgetGuards();
        $customerToken = $customer->createToken('test')->plainTextToken;
        $this->withToken($customerToken)
            ->getJson('/api/v1/staff/sessions')
            ->assertForbidden();
    }

    public function test_staff_session_list_includes_all_upcoming_schedules_by_default(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-09 14:00:00'));

        try {
            $activity = $this->createActivity('Future Staff Session');
            $instructor = $this->createInstructor();
            foreach (['2026-12-12', '2026-12-20', '2026-12-26'] as $date) {
                ActivitySchedule::query()->create([
                    'activity_id' => $activity->id,
                    'instructor_id' => $instructor->id,
                    'date' => $date,
                    'start_time' => '10:00',
                    'end_time' => '11:00',
                    'capacity' => 4,
                    'booked_count' => 0,
                ]);
            }

            $staff = $this->createUser('future-session-staff@example.test', Role::Staff);
            $token = $staff->createToken('test')->plainTextToken;

            $this->withToken($token)
                ->getJson('/api/v1/staff/sessions')
                ->assertOk()
                ->assertJsonPath('data.pagination.total', 3)
                ->assertJsonPath('data.items.2.date', '2026-12-26');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_staff_session_list_supports_walk_in_participants_without_a_user_account(): void
    {
        $activity = $this->createActivity('Staff Session Walk-in');
        $schedule = ActivitySchedule::query()->create([
            'activity_id' => $activity->id,
            'instructor_id' => null,
            'date' => Carbon::today()->toDateString(),
            'start_time' => '10:00',
            'end_time' => '11:00',
            'capacity' => 4,
            'booked_count' => 1,
        ]);
        Reservation::query()->create([
            'user_id' => null,
            'activity_schedule_id' => $schedule->id,
            'participants' => 1,
            'status' => 'confirmed',
            'walk_in_name' => 'Walk-in Customer',
            'walk_in_phone' => '09171234567',
        ]);
        $staff = $this->createUser('walk-in-session-staff@example.test', Role::Staff);
        $token = $staff->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/staff/sessions')
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $schedule->id)
            ->assertJsonPath('data.items.0.participants.0.name', 'Walk-in Customer');
    }

    public function test_schedule_creation_rejects_unavailable_instructors(): void
    {
        $activity = $this->createActivity('Snorkeling');
        $instructor = $this->createInstructor(false);
        $staff = $this->createUser('unavailable-staff@example.test', Role::Staff);
        $token = $staff->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->postJson(
                '/api/v1/schedules',
                $this->schedulePayload($activity, $instructor, Carbon::tomorrow()->toDateString(), '09:00', '10:00'),
            )
            ->assertUnprocessable()
            ->assertJsonPath('errors.instructor_id.0', 'The selected instructor is not currently available.');
    }

    public function test_activity_participant_limit_cannot_be_lowered_below_schedule_capacity(): void
    {
        $activity = $this->createActivity('Surfing');
        $instructor = $this->createInstructor();
        $staff = $this->createUser('capacity-staff@example.test', Role::Staff);
        $staffToken = $staff->createToken('test')->plainTextToken;
        $this->withToken($staffToken)
            ->postJson(
                '/api/v1/schedules',
                $this->schedulePayload($activity, $instructor, Carbon::tomorrow()->toDateString(), '09:00', '10:00'),
            )
            ->assertCreated();

        Auth::forgetGuards();
        $admin = $this->createUser('capacity-admin@example.test', Role::Admin);
        $adminToken = $admin->createToken('test')->plainTextToken;
        $payload = $this->activityPayload($activity->name);
        $payload['max_participants'] = $activity->max_participants - 1;

        $this->withToken($adminToken)
            ->putJson("/api/v1/activities/{$activity->id}", $payload)
            ->assertUnprocessable()
            ->assertJsonPath(
                'errors.max_participants.0',
                'The participant limit cannot be lower than an existing schedule capacity.',
            );
    }

    public function test_schedule_dates_endpoint_marks_dates_with_open_capacity(): void
    {
        $activity = $this->createActivity('Calendar Surfing', true, 'surfing');
        $date = Carbon::tomorrow()->toDateString();
        ActivitySchedule::query()->create([
            'activity_id' => $activity->id,
            'instructor_id' => null,
            'date' => $date,
            'start_time' => '09:00',
            'end_time' => '10:00',
            'capacity' => 4,
            'booked_count' => 1,
        ]);

        $month = substr($date, 0, 7);
        $this->getJson("/api/v1/activities/{$activity->id}/schedule-dates?month={$month}")
            ->assertOk()
            ->assertJsonPath('data.items.0.date', $date)
            ->assertJsonPath('data.items.0.open_spots', 3)
            ->assertJsonPath('data.next_date', $date);
    }

    public function test_activity_schedule_listing_excludes_sessions_that_have_already_started(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-09 11:00:00'));

        try {
            $activity = $this->createActivity('Future Session Surfing');

            ActivitySchedule::query()->create([
                'activity_id' => $activity->id,
                'instructor_id' => null,
                'date' => '2026-12-09',
                'start_time' => '10:00',
                'end_time' => '11:00',
                'capacity' => 4,
                'booked_count' => 0,
            ]);
            ActivitySchedule::query()->create([
                'activity_id' => $activity->id,
                'instructor_id' => null,
                'date' => '2026-12-09',
                'start_time' => '12:00',
                'end_time' => '13:00',
                'capacity' => 4,
                'booked_count' => 0,
            ]);

            $this->getJson("/api/v1/activities/{$activity->id}/schedules?date=2026-12-09")
                ->assertOk()
                ->assertJsonPath('data.pagination.total', 1)
                ->assertJsonPath('data.items.0.start_time', '12:00:00');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_missing_resources_use_the_standard_not_found_envelope(): void
    {
        $this->getJson('/api/v1/instructors/9999/availability?date='.Carbon::tomorrow()->toDateString())
            ->assertNotFound()
            ->assertJsonPath('success', false)
            ->assertJsonPath('data', null)
            ->assertJsonStructure(['success', 'message', 'data', 'errors']);
    }

    private function createActivity(string $name, bool $isActive = true, string $type = 'other'): Activity
    {
        return Activity::query()->create([
            'name' => $name,
            'type' => $type,
            'description' => 'A Dahican beach activity.',
            'price' => 500,
            'duration_minutes' => 60,
            'max_participants' => 4,
            'is_active' => $isActive,
        ]);
    }

    private function createInstructor(bool $isAvailable = true): Instructor
    {
        return Instructor::query()->create([
            'name' => 'Test Instructor',
            'specialties' => ['Surfing'],
            'is_available' => $isAvailable,
        ]);
    }

    private function createUser(string $email, Role $role): User
    {
        return User::query()->create([
            'name' => 'Test User',
            'email' => $email,
            'password' => 'safe-password',
            'role' => $role,
        ]);
    }

    private function activityPayload(string $name): array
    {
        return [
            'name' => $name,
            'description' => 'A new beach activity.',
            'price' => 500,
            'duration_minutes' => 60,
            'max_participants' => 4,
            'is_active' => true,
        ];
    }

    private function schedulePayload(
        Activity $activity,
        Instructor $instructor,
        string $date,
        string $startTime,
        string $endTime,
    ): array {
        return [
            'activity_id' => $activity->id,
            'instructor_id' => $instructor->id,
            'date' => $date,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'capacity' => $activity->max_participants,
        ];
    }
}
