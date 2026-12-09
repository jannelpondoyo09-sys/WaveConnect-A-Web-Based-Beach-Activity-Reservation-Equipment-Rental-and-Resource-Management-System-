<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QueueAnalyticsApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_queue_analytics_endpoint_is_removed(): void
    {
        $this->getJson('/api/v1/analytics/queue')->assertNotFound();
    }
}
