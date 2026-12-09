<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use App\Notifications\WaveConnectNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class NotificationApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_users_can_list_read_and_delete_only_their_own_notifications(): void
    {
        $owner = User::factory()->create(['role' => Role::Customer]);
        $other = User::factory()->create(['role' => Role::Customer]);
        $owner->notify(new WaveConnectNotification(
            'reservation.confirmed',
            'Reservation confirmed',
            'Your reservation is confirmed.',
            '/bookings',
            'calendar',
            'reservation',
            12,
        ));
        $other->notify(new WaveConnectNotification(
            'queue.called',
            "It's your turn",
            'Please proceed to the service area.',
            '/queue',
            'queue',
        ));
        $token = $owner->createToken('test')->plainTextToken;
        $ownedId = $owner->notifications()->latest()->value('id');
        $otherId = $other->notifications()->latest()->value('id');

        $this->withToken($token)
            ->getJson('/api/v1/notifications?unread=1')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.title', 'Reservation confirmed')
            ->assertJsonPath('data.items.0.related_type', 'reservation');

        $this->withToken($token)
            ->getJson('/api/v1/notifications/unread-count')
            ->assertOk()
            ->assertJsonPath('data.count', 1);

        $readResponse = $this->withToken($token)
            ->patchJson("/api/v1/notifications/{$ownedId}/read")
            ->assertOk();
        $this->assertNotNull($readResponse->json('data.notification.read_at'));

        $this->withToken($token)
            ->patchJson('/api/v1/notifications/read-all')
            ->assertOk()
            ->assertJsonPath('data.updated', 0);

        $this->withToken($token)
            ->deleteJson("/api/v1/notifications/{$otherId}")
            ->assertNotFound();

        $this->withToken($token)
            ->deleteJson("/api/v1/notifications/{$ownedId}")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('notifications', ['id' => $otherId, 'notifiable_id' => $other->id]);
    }

    public function test_mark_all_read_updates_only_the_authenticated_user_notifications(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $owner->notify(new WaveConnectNotification('test', 'Owned', 'Message', '/', 'bell'));
        $other->notify(new WaveConnectNotification('test', 'Other', 'Message', '/', 'bell'));

        $this->withToken($owner->createToken('test')->plainTextToken)
            ->patchJson('/api/v1/notifications/read-all')
            ->assertOk()
            ->assertJsonPath('data.updated', 1);

        $this->assertSame(0, $owner->unreadNotifications()->count());
        $this->assertSame(1, $other->unreadNotifications()->count());
    }

    public function test_notification_list_is_paginated_and_accepts_string_unread_filters_for_every_role(): void
    {
        foreach ([Role::Customer, Role::Staff, Role::Admin] as $role) {
            $user = User::factory()->create(['role' => $role]);

            for ($index = 1; $index <= 12; $index++) {
                $user->notify(new WaveConnectNotification(
                    'test.event',
                    "Notice {$index}",
                    'Notification message.',
                    '/notifications',
                    'bell',
                ));
            }

            $user->notifications()->latest()->take(3)->get()->each->markAsRead();
            $token = $user->createToken('test')->plainTextToken;
            $response = $this->withToken($token)
                ->getJson('/api/v1/notifications?per_page=5&page=2')
                ->assertOk()
                ->assertJsonPath('data.pagination.current_page', 2)
                ->assertJsonPath('data.pagination.last_page', 3)
                ->assertJsonPath('data.pagination.per_page', 5)
                ->assertJsonPath('data.pagination.total', 12);

            $this->assertCount(5, $response->json('data.items'));

            $this->withToken($token)
                ->getJson('/api/v1/notifications?unread=true')
                ->assertOk()
                ->assertJsonPath('data.pagination.total', 9);

            $this->withToken($token)
                ->getJson('/api/v1/notifications?unread=false')
                ->assertOk()
                ->assertJsonPath('data.pagination.total', 12);
        }
    }

    public function test_notification_with_null_data_is_rendered_with_safe_defaults(): void
    {
        $user = User::factory()->create(['role' => Role::Staff]);
        $user->notify(new WaveConnectNotification('test.event', 'A title', 'A message', '/', 'bell'));
        $notificationId = $user->notifications()->latest()->value('id');
        DB::table('notifications')->where('id', $notificationId)->update(['data' => 'null']);

        $this->withToken($user->createToken('test')->plainTextToken)
            ->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('data.items.0.title', 'WaveConnect update')
            ->assertJsonPath('data.items.0.message', '')
            ->assertJsonPath('data.items.0.icon', 'bell');
    }

    public function test_historical_queue_notifications_are_hidden_without_being_deleted(): void
    {
        $user = User::factory()->create(['role' => Role::Customer]);
        $user->notify(new WaveConnectNotification(
            'queue.called',
            "It's your turn",
            'Please proceed to the service area.',
            '/queue',
            'queue',
        ));
        $user->notify(new WaveConnectNotification(
            'reservation.confirmed',
            'Reservation confirmed',
            'Your reservation is confirmed.',
            '/bookings',
            'calendar',
        ));
        $queueNotificationId = $user->notifications()
            ->where('data->event', 'queue.called')
            ->value('id');
        $token = $user->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/notifications?unread=1')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.event', 'reservation.confirmed');
        $this->withToken($token)
            ->getJson('/api/v1/notifications/unread-count')
            ->assertOk()
            ->assertJsonPath('data.count', 1);
        $this->withToken($token)
            ->patchJson('/api/v1/notifications/read-all')
            ->assertOk()
            ->assertJsonPath('data.updated', 1);

        $this->assertDatabaseHas('notifications', [
            'id' => $queueNotificationId,
            'notifiable_id' => $user->id,
            'read_at' => null,
        ]);
    }
}
