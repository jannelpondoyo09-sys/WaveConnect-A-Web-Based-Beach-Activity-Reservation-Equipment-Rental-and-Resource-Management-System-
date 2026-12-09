<?php

namespace Tests\Unit;

use App\Enums\EquipmentStatus;
use App\Enums\QueueStatus;
use App\Enums\RentalStatus;
use App\Enums\ReservationStatus;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StatusTransitionTest extends TestCase
{
    public function test_each_domain_status_accepts_a_valid_transition(): void
    {
        $this->assertTrue(ReservationStatus::Pending->canTransitionTo(ReservationStatus::Confirmed));
        $this->assertTrue(QueueStatus::Waiting->canTransitionTo(QueueStatus::Called));
        $this->assertTrue(RentalStatus::Requested->canTransitionTo(RentalStatus::CheckedOut));
        $this->assertTrue(EquipmentStatus::Available->canTransitionTo(EquipmentStatus::Rented));
    }

    public function test_invalid_transition_throws_a_validation_exception(): void
    {
        $this->expectException(ValidationException::class);

        ReservationStatus::Completed->assertCanTransitionTo(ReservationStatus::Pending);
    }

    public function test_queue_status_does_not_allow_skipping_or_reversing_states(): void
    {
        $this->assertFalse(QueueStatus::Called->canTransitionTo(QueueStatus::Waiting));
        $this->assertFalse(QueueStatus::InProgress->canTransitionTo(QueueStatus::Cancelled));
        $this->assertTrue(QueueStatus::Called->canTransitionTo(QueueStatus::Cancelled));

        $this->expectException(ValidationException::class);
        QueueStatus::Waiting->assertCanTransitionTo(QueueStatus::Completed);
    }
}
