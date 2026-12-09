<?php

namespace Tests\Feature;

use App\Enums\QueueStatus;
use App\Models\QueueEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QueueApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_queue_routes_are_removed_without_dropping_existing_queue_data(): void
    {
        $entry = QueueEntry::query()->create([
            'customer_name' => 'Legacy Queue Customer',
            'phone' => '09171234567',
            'queue_date' => today()->toDateString(),
            'queue_number' => 1,
            'status' => QueueStatus::Waiting,
            'estimated_wait_minutes' => 10,
        ]);

        $this->getJson('/api/v1/queue/board')->assertNotFound();
        $this->getJson('/api/v1/queue')->assertNotFound();
        $this->postJson('/api/v1/queue')->assertNotFound();
        $this->postJson('/api/v1/queue/call-next')->assertNotFound();
        $this->getJson('/api/v1/analytics/queue')->assertNotFound();

        $this->assertDatabaseHas('queue_entries', [
            'id' => $entry->id,
            'customer_name' => 'Legacy Queue Customer',
            'status' => QueueStatus::Waiting->value,
        ]);
    }
}
