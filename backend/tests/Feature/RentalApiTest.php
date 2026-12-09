<?php

namespace Tests\Feature;

use App\Enums\EquipmentCategory;
use App\Enums\EquipmentCondition;
use App\Enums\EquipmentStatus;
use App\Enums\EquipmentStockStatus;
use App\Enums\RentalStatus;
use App\Enums\Role;
use App\Models\Equipment;
use App\Models\Payment;
use App\Models\RentalTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class RentalApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_request_checks_equipment_and_rounds_daily_price_up_without_reserving_stock(): void
    {
        $equipment = $this->createEquipment();
        $customer = $this->createUser('rental-customer@example.test', Role::Customer);
        $token = $customer->createToken('test')->plainTextToken;

        $created = $this->withToken($token)
            ->postJson('/api/v1/rentals', [
                'equipment_ids' => [$equipment->id],
                'due_at' => now()->addHours(25)->toIso8601String(),
            ])
            ->assertCreated()
            ->assertJsonPath('data.rental.status', 'requested')
            ->assertJsonPath('data.rental.total_amount', '600.00')
            ->assertJsonPath('data.rental.items.0.price', '600.00')
            ->assertJsonPath('data.rental.items.0.equipment.is_available', true)
            ->assertJsonPath('data.rental.items.0.quantity', 1);

        $rentalId = $created->json('data.rental.id');
        $this->assertDatabaseHas('rental_transactions', [
            'id' => $rentalId,
            'user_id' => $customer->id,
            'status' => 'requested',
            'total_amount' => '600.00',
        ]);
        $this->assertSame(EquipmentStockStatus::LowStock, $equipment->fresh()->status);

        $this->getJson('/api/v1/equipment?available_only=true')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1);

        Auth::forgetGuards();
        $otherCustomer = $this->createUser('rental-other@example.test', Role::Customer);
        $otherToken = $otherCustomer->createToken('test')->plainTextToken;
        $this->withToken($otherToken)
            ->postJson('/api/v1/rentals', [
                'equipment_ids' => [$equipment->id],
                'due_at' => now()->addHours(3)->toIso8601String(),
            ])
            ->assertCreated();
    }

    public function test_rental_accepts_bank_transfer_with_a_reference(): void
    {
        $equipment = $this->createEquipment();
        $customer = $this->createUser('rental-bank-transfer@example.test', Role::Customer);
        $token = $customer->createToken('test')->plainTextToken;

        $rentalId = $this->withToken($token)
            ->postJson('/api/v1/rentals', [
                'equipment_ids' => [$equipment->id],
                'due_at' => now()->addDay()->toIso8601String(),
                'payment_method' => 'bank_transfer',
                'reference_no' => 'TRANSFER-REFERENCE',
            ])
            ->assertCreated()
            ->assertJsonPath('data.rental.payment_status', 'pending')
            ->assertJsonPath('data.rental.latest_payment.reference_no', 'TRANSFER-REFERENCE')
            ->json('data.rental.id');

        $this->assertDatabaseHas('payments', [
            'payable_type' => RentalTransaction::class,
            'payable_id' => $rentalId,
            'method' => 'bank_transfer',
            'reference_no' => 'TRANSFER-REFERENCE',
            'status' => 'pending',
        ]);
    }

    public function test_confirming_online_payment_updates_rental_balance_and_blocks_duplicate_checkout_payment(): void
    {
        $equipment = $this->createEquipment();
        $customer = $this->createUser('paid-rental-customer@example.test', Role::Customer);
        $staff = $this->createUser('paid-rental-staff@example.test', Role::Staff);
        $customerToken = $customer->createToken('test')->plainTextToken;
        $rental = $this->withToken($customerToken)
            ->postJson('/api/v1/rentals', [
                'equipment_ids' => [$equipment->id],
                'due_at' => now()->addDay()->toIso8601String(),
                'payment_method' => 'gcash',
                'reference_no' => 'GCASH-RENTAL-1',
            ])
            ->assertCreated()
            ->assertJsonPath('data.rental.payment_status', 'pending')
            ->json('data.rental');

        Auth::forgetGuards();
        $staffToken = $staff->createToken('test')->plainTextToken;
        $this->withToken($staffToken)
            ->postJson("/api/v1/payments/{$rental['latest_payment']['id']}/confirm")
            ->assertOk()
            ->assertJsonPath('data.payment.status', 'confirmed');

        $this->assertDatabaseHas('rental_transactions', [
            'id' => $rental['id'],
            'payment_status' => 'paid',
            'paid_amount' => $rental['total_amount'],
            'balance_due' => '0.00',
        ]);

        RentalTransaction::query()->findOrFail($rental['id'])->update([
            'balance_due' => $rental['total_amount'],
        ]);

        Auth::forgetGuards();
        $this->withToken($customerToken)
            ->getJson('/api/v1/rentals')
            ->assertOk()
            ->assertJsonPath('data.items.0.payment_status', 'paid')
            ->assertJsonPath('data.items.0.balance_due', '0.00');

        Auth::forgetGuards();
        $this->withToken($staffToken)
            ->patchJson("/api/v1/rentals/{$rental['id']}/checkout", [
                'mark_as_paid' => true,
                'payment_method' => 'cash',
                'amount_received' => $rental['total_amount'],
            ])
            ->assertStatus(409)
            ->assertJsonValidationErrors('payment');

        $this->assertDatabaseCount('payments', 1);
        $this->withToken($staffToken)
            ->patchJson("/api/v1/rentals/{$rental['id']}/checkout")
            ->assertOk()
            ->assertJsonPath('data.rental.status', 'checked_out')
            ->assertJsonPath('data.rental.payment_status', 'paid')
            ->assertJsonPath('data.rental.balance_due', '0.00');
        $this->assertDatabaseHas('rental_transactions', [
            'id' => $rental['id'],
            'balance_due' => '0.00',
        ]);
    }

    public function test_staff_checkout_and_return_update_equipment_from_recorded_condition(): void
    {
        $equipment = $this->createEquipment();
        $customer = $this->createUser('checkout-customer@example.test', Role::Customer);
        $staff = $this->createUser('checkout-staff@example.test', Role::Staff);
        $customerToken = $customer->createToken('test')->plainTextToken;
        $rentalId = $this->withToken($customerToken)
            ->postJson('/api/v1/rentals', [
                'equipment_ids' => [$equipment->id],
                'due_at' => now()->addHours(8)->toIso8601String(),
            ])
            ->assertCreated()
            ->json('data.rental.id');
        $this->withToken($customerToken)
            ->postJson("/api/v1/rentals/{$rentalId}/return", [
                'items' => [[
                    'equipment_id' => $equipment->id,
                    'return_condition' => 'good',
                ]],
            ])
            ->assertForbidden();

        Auth::forgetGuards();
        $staffToken = $staff->createToken('test')->plainTextToken;
        $this->withToken($staffToken)
            ->patchJson("/api/v1/rentals/{$rentalId}/checkout")
            ->assertOk()
            ->assertJsonPath('data.rental.status', 'checked_out')
            ->assertJsonPath('data.rental.handled_by', $staff->id);
        $this->assertSame(EquipmentStockStatus::OutOfStock, $equipment->fresh()->status);

        $this->withToken($staffToken)
            ->postJson("/api/v1/rentals/{$rentalId}/return", [
                'items' => [[
                    'equipment_id' => $equipment->id,
                    'return_condition' => 'damaged',
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('data.rental.status', 'returned')
            ->assertJsonPath('data.rental.items.0.return_condition', 'damaged')
            ->assertJsonPath('data.rental.items.0.equipment.status', 'out_of_stock');

        $this->assertSame(EquipmentCondition::Damaged, $equipment->fresh()->condition);
        $this->assertSame(EquipmentStockStatus::OutOfStock, $equipment->fresh()->status);
    }

    public function test_checkout_can_record_payment_atomically_and_rejects_a_second_checkout(): void
    {
        $equipment = $this->createEquipment();
        $customer = $this->createUser('paid-checkout-customer@example.test', Role::Customer);
        $staff = $this->createUser('paid-checkout-staff@example.test', Role::Staff);
        $customerToken = $customer->createToken('test')->plainTextToken;
        $rentalId = $this->withToken($customerToken)
            ->postJson('/api/v1/rentals', [
                'equipment_ids' => [$equipment->id],
                'due_at' => now()->addHours(8)->toIso8601String(),
            ])
            ->assertCreated()
            ->json('data.rental.id');

        Auth::forgetGuards();
        $staffToken = $staff->createToken('test')->plainTextToken;
        $this->withToken($staffToken)
            ->patchJson("/api/v1/rentals/{$rentalId}/checkout", [
                'mark_as_paid' => true,
                'payment_method' => 'cash',
                'amount_received' => '500.00',
            ])
            ->assertOk()
            ->assertJsonPath('data.rental.status', 'checked_out')
            ->assertJsonPath('data.rental.payment_status', 'paid')
            ->assertJsonPath('data.rental.payment_method', 'cash')
            ->assertJsonPath('data.rental.paid_amount', '300.00');

        $this->assertDatabaseHas('rental_transactions', [
            'id' => $rentalId,
            'status' => 'checked_out',
            'handled_by' => $staff->id,
            'payment_status' => 'paid',
            'payment_method' => 'cash',
            'paid_amount' => '300.00',
        ]);
        $this->assertSame(EquipmentStockStatus::OutOfStock, $equipment->fresh()->status);

        $this->withToken($staffToken)
            ->patchJson("/api/v1/rentals/{$rentalId}/checkout")
            ->assertStatus(409)
            ->assertJsonPath('success', false);
    }

    public function test_payment_is_staff_only_and_can_only_be_recorded_once(): void
    {
        $equipment = $this->createEquipment();
        $customer = $this->createUser('payment-customer@example.test', Role::Customer);
        $staff = $this->createUser('payment-staff@example.test', Role::Staff);
        $customerToken = $customer->createToken('test')->plainTextToken;
        $rentalId = $this->withToken($customerToken)
            ->postJson('/api/v1/rentals', [
                'equipment_ids' => [$equipment->id],
                'due_at' => now()->addHours(8)->toIso8601String(),
            ])
            ->assertCreated()
            ->json('data.rental.id');

        $this->withToken($customerToken)
            ->patchJson("/api/v1/rentals/{$rentalId}/payment", [
                'payment_method' => 'gcash',
                'amount_received' => '300.00',
            ])
            ->assertForbidden();

        Auth::forgetGuards();
        $staffToken = $staff->createToken('test')->plainTextToken;
        $this->withToken($staffToken)
            ->patchJson("/api/v1/rentals/{$rentalId}/checkout")
            ->assertOk();
        $this->withToken($staffToken)
            ->patchJson("/api/v1/rentals/{$rentalId}/payment", [
                'payment_method' => 'gcash',
                'amount_received' => '300.00',
            ])
            ->assertOk()
            ->assertJsonPath('data.rental.payment_status', 'paid')
            ->assertJsonPath('data.rental.payment_method', 'gcash')
            ->assertJsonPath('data.rental.paid_amount', '300.00');
        $this->withToken($staffToken)
            ->patchJson("/api/v1/rentals/{$rentalId}/payment", [
                'payment_method' => 'gcash',
                'amount_received' => '300.00',
            ])
            ->assertStatus(409)
            ->assertJsonPath('success', false);
    }

    public function test_admin_can_check_out_a_customer_rental(): void
    {
        $equipment = $this->createEquipment();
        $customer = $this->createUser('admin-checkout-customer@example.test', Role::Customer);
        $admin = $this->createUser('admin-checkout-admin@example.test', Role::Admin);
        $customerToken = $customer->createToken('test')->plainTextToken;
        $rentalId = $this->withToken($customerToken)
            ->postJson('/api/v1/rentals', [
                'equipment_ids' => [$equipment->id],
                'due_at' => now()->addHours(8)->toIso8601String(),
            ])
            ->assertCreated()
            ->json('data.rental.id');

        Auth::forgetGuards();
        $adminToken = $admin->createToken('test')->plainTextToken;
        $this->withToken($adminToken)
            ->patchJson("/api/v1/rentals/{$rentalId}/checkout", [
                'mark_as_paid' => true,
                'payment_method' => 'gcash',
                'amount_received' => '300.00',
            ])
            ->assertOk()
            ->assertJsonPath('data.rental.status', 'checked_out')
            ->assertJsonPath('data.rental.payment_status', 'paid');

        $this->assertSame(EquipmentStockStatus::OutOfStock, $equipment->fresh()->status);
    }

    public function test_checkout_returns_conflict_if_requested_equipment_is_not_available(): void
    {
        $equipment = $this->createEquipment();
        $customer = $this->createUser('unavailable-customer@example.test', Role::Customer);
        $staff = $this->createUser('unavailable-staff@example.test', Role::Staff);
        $customerToken = $customer->createToken('test')->plainTextToken;
        $rentalId = $this->withToken($customerToken)
            ->postJson('/api/v1/rentals', [
                'equipment_ids' => [$equipment->id],
                'due_at' => now()->addHours(8)->toIso8601String(),
            ])
            ->assertCreated()
            ->json('data.rental.id');
        $equipment->update([
            'condition' => EquipmentCondition::UnderMaintenance,
            'status' => EquipmentStatus::UnderMaintenance,
            'quantity_maintenance' => 1,
        ]);

        Auth::forgetGuards();
        $this->withToken($staff->createToken('test')->plainTextToken)
            ->patchJson("/api/v1/rentals/{$rentalId}/checkout")
            ->assertStatus(409)
            ->assertJsonPath('success', false);

        $this->assertDatabaseHas('rental_transactions', [
            'id' => $rentalId,
            'status' => 'requested',
        ]);
        $this->assertSame(EquipmentStockStatus::UnderMaintenance, $equipment->fresh()->status);
    }

    public function test_cancelling_a_paid_rental_keeps_it_paid_and_non_refundable(): void
    {
        $equipment = $this->createEquipment();
        $customer = $this->createUser('refund-customer@example.test', Role::Customer);
        $customerToken = $customer->createToken('test')->plainTextToken;
        $rentalId = $this->withToken($customerToken)
            ->postJson('/api/v1/rentals', [
                'equipment_ids' => [$equipment->id],
                'due_at' => now()->addHours(8)->toIso8601String(),
            ])
            ->assertCreated()
            ->json('data.rental.id');
        RentalTransaction::query()->findOrFail($rentalId)->update([
            'payment_status' => 'paid',
            'payment_method' => 'cash',
            'paid_amount' => '300.00',
            'paid_at' => now(),
        ]);
        Payment::query()->create([
            'payable_type' => RentalTransaction::class,
            'payable_id' => $rentalId,
            'amount' => '300.00',
            'method' => 'cash',
            'status' => 'confirmed',
            'paid_at' => now(),
        ]);

        $this->withToken($customerToken)
            ->postJson("/api/v1/rentals/{$rentalId}/cancel")
            ->assertOk()
            ->assertJsonPath('data.rental.payment_status', 'paid')
            ->assertJsonPath('data.rental.balance_due', '0.00');
    }

    public function test_cancelling_an_unpaid_rental_clears_its_balance_due(): void
    {
        $equipment = $this->createEquipment('CANCEL-UNPAID-SURF-001');
        $customer = $this->createUser('cancel-unpaid-customer@example.test', Role::Customer);
        $customerToken = $customer->createToken('test')->plainTextToken;
        $rentalId = $this->withToken($customerToken)
            ->postJson('/api/v1/rentals', [
                'equipment_ids' => [$equipment->id],
                'due_at' => now()->addHours(8)->toIso8601String(),
            ])
            ->assertCreated()
            ->json('data.rental.id');

        $this->withToken($customerToken)
            ->postJson("/api/v1/rentals/{$rentalId}/cancel")
            ->assertOk()
            ->assertJsonPath('data.rental.status', 'cancelled')
            ->assertJsonPath('data.rental.balance_due', '0.00');
    }

    public function test_returns_apply_each_condition_and_calculate_late_fee_per_overdue_hour(): void
    {
        $customer = $this->createUser('return-conditions-customer@example.test', Role::Customer);
        $staff = $this->createUser('return-conditions-staff@example.test', Role::Staff);
        $customerToken = $customer->createToken('test')->plainTextToken;
        $staffToken = $staff->createToken('test')->plainTextToken;
        $conditions = [
            'good' => EquipmentStockStatus::LowStock,
            'fair' => EquipmentStockStatus::LowStock,
            'damaged' => EquipmentStockStatus::OutOfStock,
            'under_maintenance' => EquipmentStockStatus::UnderMaintenance,
        ];

        $counter = 0;
        foreach ($conditions as $condition => $expectedStatus) {
            $counter++;
            $equipment = $this->createEquipment('RETURN-SURF-00'.$counter);
            Auth::forgetGuards();
            $rentalId = $this->withToken($customerToken)
                ->postJson('/api/v1/rentals', [
                    'equipment_ids' => [$equipment->id],
                    'due_at' => now()->addHours(8)->toIso8601String(),
                ])
                ->assertCreated()
                ->json('data.rental.id');

            Auth::forgetGuards();
            $this->withToken($staffToken)
                ->patchJson("/api/v1/rentals/{$rentalId}/checkout")
                ->assertOk();
            RentalTransaction::query()->findOrFail($rentalId)->update(['due_at' => now()->subMinutes(61)]);

            $this->withToken($staffToken)
                ->postJson("/api/v1/rentals/{$rentalId}/return", [
                    'items' => [[
                        'equipment_id' => $equipment->id,
                        'return_condition' => $condition,
                    ]],
                ])
                ->assertOk()
                ->assertJsonPath('data.rental.status', 'returned')
                ->assertJsonPath('data.rental.late_fee', '100.00');

            $this->assertSame($expectedStatus, $equipment->fresh()->status);
            $this->assertSame($condition, $equipment->fresh()->condition->value);
        }
    }

    public function test_staff_records_item_damage_and_late_fees_and_can_collect_them(): void
    {
        $equipment = $this->createEquipment('FEE-SURF-001');
        $customer = $this->createUser('fee-customer@example.test', Role::Customer);
        $staff = $this->createUser('fee-staff@example.test', Role::Staff);
        $customerToken = $customer->createToken('test')->plainTextToken;
        $staffToken = $staff->createToken('test')->plainTextToken;
        $rentalId = $this->withToken($customerToken)
            ->postJson('/api/v1/rentals', [
                'equipment_ids' => [$equipment->id],
                'due_at' => now()->addHours(8)->toIso8601String(),
            ])
            ->assertCreated()
            ->json('data.rental.id');

        Auth::forgetGuards();
        $this->withToken($staffToken)->patchJson("/api/v1/rentals/{$rentalId}/checkout")->assertOk();
        RentalTransaction::query()->findOrFail($rentalId)->update(['due_at' => now()->subMinutes(61)]);
        $this->withToken($staffToken)
            ->postJson("/api/v1/rentals/{$rentalId}/return", [
                'items' => [[
                    'equipment_id' => $equipment->id,
                    'return_condition' => 'damaged',
                    'damage_fee' => '175.00',
                    'damage_notes' => 'Cracked fin',
                ]],
                'late_fee' => '125.00',
            ])
            ->assertOk()
            ->assertJsonPath('data.rental.late_fee', '125.00')
            ->assertJsonPath('data.rental.damage_fee', '175.00')
            ->assertJsonPath('data.rental.items.0.damage_fee', '175.00')
            ->assertJsonPath('data.rental.items.0.damage_notes', 'Cracked fin')
            ->assertJsonPath('data.rental.additional_charges_total', '300.00')
            ->assertJsonPath('data.rental.balance_due', '600.00')
            ->assertJsonPath('data.rental.late_fee_payment_status', 'unpaid')
            ->assertJsonPath('data.rental.damage_fee_payment_status', 'unpaid');
        $this->assertTrue($customer->notifications()
            ->where('data->event', 'rental.returned')
            ->where('data->message', 'like', '%additional charges of PHP 300.00%')
            ->exists());

        Auth::forgetGuards();
        $this->withToken($customerToken)
            ->patchJson("/api/v1/rentals/{$rentalId}/fee-payment", [
                'fee_type' => 'damage_fee',
                'payment_method' => 'cash',
                'amount_received' => '175.00',
            ])
            ->assertForbidden();

        Auth::forgetGuards();
        $this->withToken($staffToken)
            ->patchJson("/api/v1/rentals/{$rentalId}/fee-payment", [
                'fee_type' => 'late_fee',
                'payment_method' => 'gcash',
                'amount_received' => '125.00',
            ])
            ->assertOk()
            ->assertJsonPath('data.rental.late_fee_payment_status', 'paid')
            ->assertJsonPath('data.rental.balance_due', '475.00');
        $this->withToken($staffToken)
            ->patchJson("/api/v1/rentals/{$rentalId}/fee-payment", [
                'fee_type' => 'damage_fee',
                'payment_method' => 'cash',
                'amount_received' => '200.00',
            ])
            ->assertOk()
            ->assertJsonPath('data.rental.damage_fee_payment_status', 'paid')
            ->assertJsonPath('data.rental.balance_due', '300.00');
        $this->withToken($staffToken)
            ->patchJson("/api/v1/rentals/{$rentalId}/fee-payment", [
                'fee_type' => 'damage_fee',
                'payment_method' => 'cash',
                'amount_received' => '175.00',
            ])
            ->assertStatus(409);
    }

    public function test_return_without_extra_charges_keeps_only_the_base_balance_due(): void
    {
        $equipment = $this->createEquipment('NO-FEE-SURF-001');
        $customer = $this->createUser('no-fee-customer@example.test', Role::Customer);
        $staff = $this->createUser('no-fee-staff@example.test', Role::Staff);
        $customerToken = $customer->createToken('test')->plainTextToken;
        $staffToken = $staff->createToken('test')->plainTextToken;
        $rentalId = $this->withToken($customerToken)
            ->postJson('/api/v1/rentals', [
                'equipment_ids' => [$equipment->id],
                'due_at' => now()->addHours(8)->toIso8601String(),
            ])
            ->assertCreated()
            ->json('data.rental.id');

        Auth::forgetGuards();
        $this->withToken($staffToken)->patchJson("/api/v1/rentals/{$rentalId}/checkout")->assertOk();
        $this->withToken($staffToken)
            ->postJson("/api/v1/rentals/{$rentalId}/return", [
                'items' => [[
                    'equipment_id' => $equipment->id,
                    'return_condition' => 'good',
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('data.rental.additional_charges_total', '0.00')
            ->assertJsonPath('data.rental.balance_due', '300.00')
            ->assertJsonPath('data.rental.items.0.damage_fee', '0.00');
    }

    public function test_staff_can_collect_return_balance_after_return(): void
    {
        $equipment = $this->createEquipment('BALANCE-SURF-001');
        $customer = $this->createUser('balance-customer@example.test', Role::Customer);
        $staff = $this->createUser('balance-staff@example.test', Role::Staff);
        $customerToken = $customer->createToken('test')->plainTextToken;
        $staffToken = $staff->createToken('test')->plainTextToken;
        $rentalId = $this->withToken($customerToken)
            ->postJson('/api/v1/rentals', [
                'equipment_ids' => [$equipment->id],
                'due_at' => now()->addHours(8)->toIso8601String(),
            ])
            ->assertCreated()
            ->json('data.rental.id');

        Auth::forgetGuards();
        $this->withToken($staffToken)->patchJson("/api/v1/rentals/{$rentalId}/checkout")->assertOk();
        $this->withToken($staffToken)
            ->postJson("/api/v1/rentals/{$rentalId}/return", [
                'items' => [[
                    'equipment_id' => $equipment->id,
                    'return_condition' => 'damaged',
                    'damage_fee' => '50.00',
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('data.rental.balance_due', '350.00');

        $this->withToken($staffToken)
            ->patchJson("/api/v1/rentals/{$rentalId}/payment", [
                'payment_method' => 'cash',
                'amount_received' => '350.00',
            ])
            ->assertOk()
            ->assertJsonPath('data.rental.payment_status', 'paid')
            ->assertJsonPath('data.rental.paid_amount', '300.00')
            ->assertJsonPath('data.rental.amount_paid_total', '350.00')
            ->assertJsonPath('data.rental.damage_fee_payment_status', 'paid')
            ->assertJsonPath('data.rental.balance_due', '0.00');
        $this->assertDatabaseCount('payments', 2);
        $this->assertDatabaseHas('payments', [
            'payable_type' => RentalTransaction::class,
            'payable_id' => $rentalId,
            'amount' => '350.00',
            'method' => 'cash',
            'status' => 'confirmed',
        ]);

        $this->withToken($staffToken)
            ->patchJson("/api/v1/rentals/{$rentalId}/payment", [
                'payment_method' => 'cash',
                'amount_received' => '350.00',
            ])
            ->assertStatus(409);
    }

    public function test_staff_can_collect_return_balance_in_the_return_request(): void
    {
        $equipment = $this->createEquipment('INLINE-BALANCE-SURF-001');
        $customer = $this->createUser('inline-balance-customer@example.test', Role::Customer);
        $staff = $this->createUser('inline-balance-staff@example.test', Role::Staff);
        $customerToken = $customer->createToken('test')->plainTextToken;
        $staffToken = $staff->createToken('test')->plainTextToken;
        $rentalId = $this->withToken($customerToken)
            ->postJson('/api/v1/rentals', [
                'equipment_ids' => [$equipment->id],
                'due_at' => now()->addHours(8)->toIso8601String(),
            ])
            ->assertCreated()
            ->json('data.rental.id');

        Auth::forgetGuards();
        $this->withToken($staffToken)->patchJson("/api/v1/rentals/{$rentalId}/checkout")->assertOk();
        $this->withToken($staffToken)
            ->postJson("/api/v1/rentals/{$rentalId}/return", [
                'items' => [[
                    'equipment_id' => $equipment->id,
                    'return_condition' => 'damaged',
                    'damage_fee' => '50.00',
                ]],
                'payment_method' => 'cash',
                'amount_received' => '350.00',
            ])
            ->assertOk()
            ->assertJsonPath('data.rental.status', 'returned')
            ->assertJsonPath('data.rental.payment_status', 'paid')
            ->assertJsonPath('data.rental.balance_due', '0.00')
            ->assertJsonPath('data.rental.amount_paid_total', '350.00')
            ->assertJsonPath('data.rental.damage_fee_payment_status', 'paid');
        $this->assertDatabaseHas('payments', [
            'payable_type' => RentalTransaction::class,
            'payable_id' => $rentalId,
            'amount' => '350.00',
            'method' => 'cash',
            'status' => 'confirmed',
        ]);
    }

    public function test_staff_can_check_out_equipment_to_a_guest_or_existing_customer(): void
    {
        $staff = $this->createUser('walk-in-staff@example.test', Role::Staff);
        $token = $staff->createToken('test')->plainTextToken;
        $guestEquipment = $this->createEquipment();

        $guestRental = $this->withToken($token)
            ->postJson('/api/v1/staff/rentals', [
                'equipment_ids' => [$guestEquipment->id],
                'due_at' => now()->addHours(8)->toIso8601String(),
                'customer_name' => 'Walk-in Customer',
                'phone' => '09171234567',
            ])
            ->assertCreated()
            ->assertJsonPath('data.rental.status', 'checked_out')
            ->assertJsonPath('data.rental.guest_name', 'Walk-in Customer')
            ->assertJsonPath('data.rental.guest_phone', '09171234567')
            ->assertJsonPath('data.rental.items.0.equipment.status', 'out_of_stock');

        $this->assertDatabaseHas('rental_transactions', [
            'id' => $guestRental->json('data.rental.id'),
            'user_id' => null,
            'guest_name' => 'Walk-in Customer',
            'guest_phone' => '09171234567',
            'status' => 'checked_out',
            'handled_by' => $staff->id,
        ]);
        $this->assertSame(EquipmentStockStatus::OutOfStock, $guestEquipment->fresh()->status);

        Auth::forgetGuards();
        $customer = $this->createUser('existing-rental-customer@example.test', Role::Customer);
        $customerEquipment = $this->createEquipment('TEST-SURF-002');
        $this->withToken($token)
            ->postJson('/api/v1/staff/rentals', [
                'equipment_ids' => [$customerEquipment->id],
                'due_at' => now()->addHours(8)->toIso8601String(),
                'customer_id' => $customer->id,
            ])
            ->assertCreated()
            ->assertJsonPath('data.rental.user.id', $customer->id)
            ->assertJsonPath('data.rental.guest_name', null);
    }

    public function test_staff_customer_search_only_returns_customer_accounts(): void
    {
        $customer = $this->createUser('lookup-customer@example.test', Role::Customer);
        $customer->update(['name' => 'Lookup Guest']);
        $this->createUser('lookup-staff@example.test', Role::Staff)->update(['name' => 'Lookup Staff']);
        $staff = $this->createUser('lookup-operator@example.test', Role::Staff);
        $staffToken = $staff->createToken('test')->plainTextToken;

        $this->withToken($staffToken)
            ->getJson('/api/v1/staff/customers?search=Lookup')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.id', $customer->id)
            ->assertJsonPath('data.items.0.role', 'customer');

        Auth::forgetGuards();
        $customerToken = $customer->createToken('test')->plainTextToken;
        $this->withToken($customerToken)
            ->getJson('/api/v1/staff/customers?search=Lookup')
            ->assertForbidden();
    }

    public function test_staff_condition_updates_follow_equipment_state_transitions(): void
    {
        $equipment = $this->createEquipment();
        $customer = $this->createUser('condition-customer@example.test', Role::Customer);
        $staff = $this->createUser('condition-staff@example.test', Role::Staff);
        $customerToken = $customer->createToken('test')->plainTextToken;
        $staffToken = $staff->createToken('test')->plainTextToken;

        $this->withToken($customerToken)
            ->patchJson("/api/v1/equipment/{$equipment->id}/condition", ['condition' => 'damaged'])
            ->assertForbidden();

        Auth::forgetGuards();
        $this->withToken($staffToken)
            ->patchJson("/api/v1/equipment/{$equipment->id}/condition", ['condition' => 'damaged'])
            ->assertOk()
            ->assertJsonPath('data.equipment.status', 'out_of_stock');

        $this->withToken($staffToken)
            ->patchJson("/api/v1/equipment/{$equipment->id}/condition", ['condition' => 'good'])
            ->assertOk()
            ->assertJsonPath('data.equipment.status', 'low_stock');
    }

    public function test_only_rental_owner_and_staff_can_access_rental_records(): void
    {
        $equipment = $this->createEquipment();
        $owner = $this->createUser('rental-owner@example.test', Role::Customer);
        $otherCustomer = $this->createUser('rental-not-owner@example.test', Role::Customer);
        $ownerToken = $owner->createToken('test')->plainTextToken;
        $rentalId = $this->withToken($ownerToken)
            ->postJson('/api/v1/rentals', [
                'equipment_ids' => [$equipment->id],
                'due_at' => now()->addHours(8)->toIso8601String(),
            ])
            ->assertCreated()
            ->json('data.rental.id');

        Auth::forgetGuards();
        $otherToken = $otherCustomer->createToken('test')->plainTextToken;
        $this->withToken($otherToken)
            ->getJson("/api/v1/rentals/{$rentalId}")
            ->assertForbidden();
        $this->withToken($otherToken)
            ->postJson("/api/v1/rentals/{$rentalId}/cancel")
            ->assertForbidden();

        Auth::forgetGuards();
        $this->withToken($ownerToken)
            ->postJson("/api/v1/rentals/{$rentalId}/cancel")
            ->assertOk()
            ->assertJsonPath('data.rental.status', 'cancelled');

        $this->getJson('/api/v1/equipment?available_only=1')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1);
        $this->assertSame(RentalStatus::Cancelled, RentalTransaction::findOrFail($rentalId)->status);
    }

    public function test_admin_equipment_crud_and_rental_history_protection(): void
    {
        $admin = $this->createUser('equipment-admin@example.test', Role::Admin);
        $token = $admin->createToken('test')->plainTextToken;
        $payload = [
            'name' => 'Test Surfboard',
            'category' => EquipmentCategory::Surfboard->value,
            'rental_price' => 300,
            'condition' => EquipmentCondition::Good->value,
            'status' => EquipmentStatus::Available->value,
            'quantity_total' => 1,
            'low_stock_threshold' => 2,
        ];

        $created = $this->withToken($token)
            ->postJson('/api/v1/equipment', $payload)
            ->assertCreated();

        $equipmentId = $created->json('data.equipment.id');
        $this->withToken($token)
            ->putJson("/api/v1/equipment/{$equipmentId}", [...$payload, 'name' => 'Updated Surfboard'])
            ->assertOk()
            ->assertJsonPath('data.equipment.name', 'Updated Surfboard');

        Auth::forgetGuards();
        $customer = $this->createUser('equipment-renter@example.test', Role::Customer);
        $customerToken = $customer->createToken('test')->plainTextToken;
        $this->withToken($customerToken)
            ->postJson('/api/v1/rentals', [
                'equipment_ids' => [$equipmentId],
                'due_at' => now()->addHours(8)->toIso8601String(),
            ])
            ->assertCreated();

        Auth::forgetGuards();
        $this->withToken($token)
            ->deleteJson("/api/v1/equipment/{$equipmentId}")
            ->assertUnprocessable()
            ->assertJsonPath('errors.equipment.0', 'Equipment with rental history cannot be deleted.');
    }

    public function test_rental_request_rejects_quantity_above_current_availability(): void
    {
        $equipment = $this->createEquipment('LIMITED-SURF-001', 2);
        $customer = $this->createUser('limited-rental-customer@example.test', Role::Customer);

        $this->withToken($customer->createToken('test')->plainTextToken)
            ->postJson('/api/v1/rentals', [
                'items' => [['equipment_id' => $equipment->id, 'quantity' => 3]],
                'due_at' => now()->addHours(8)->toIso8601String(),
            ])
            ->assertStatus(409)
            ->assertJsonPath('success', false);

        $this->assertSame(0, RentalTransaction::query()->count());
        $this->assertSame(2, $equipment->fresh()->quantity_available);
    }

    public function test_competing_checkouts_cannot_oversell_and_return_updates_stock_counts(): void
    {
        $equipment = $this->createEquipment('BULK-SURF-001', 5);
        $customer = $this->createUser('bulk-rental-customer@example.test', Role::Customer);
        $staff = $this->createUser('bulk-rental-staff@example.test', Role::Staff);
        $customerToken = $customer->createToken('test')->plainTextToken;
        $staffToken = $staff->createToken('test')->plainTextToken;
        $firstId = $this->withToken($customerToken)
            ->postJson('/api/v1/rentals', [
                'items' => [['equipment_id' => $equipment->id, 'quantity' => 3]],
                'due_at' => now()->addHours(8)->toIso8601String(),
            ])
            ->assertCreated()
            ->assertJsonPath('data.rental.total_amount', '900.00')
            ->json('data.rental.id');
        $secondId = $this->withToken($customerToken)
            ->postJson('/api/v1/rentals', [
                'items' => [['equipment_id' => $equipment->id, 'quantity' => 3]],
                'due_at' => now()->addHours(8)->toIso8601String(),
            ])
            ->assertCreated()
            ->json('data.rental.id');

        $this->assertSame(5, $equipment->fresh()->quantity_available);
        Auth::forgetGuards();
        $this->withToken($staffToken)->patchJson("/api/v1/rentals/{$firstId}/checkout")->assertOk();
        $this->withToken($staffToken)
            ->patchJson("/api/v1/rentals/{$secondId}/checkout")
            ->assertStatus(409)
            ->assertJsonPath('success', false);
        $this->assertSame(3, $equipment->fresh()->quantity_rented);
        $this->assertSame(2, $equipment->fresh()->quantity_available);
        $this->withToken($staffToken)
            ->getJson('/api/v1/staff/equipment')
            ->assertOk()
            ->assertJsonPath('data.items.0.quantity_rented', 3)
            ->assertJsonPath('data.items.0.quantity_damaged', 0)
            ->assertJsonPath('data.items.0.quantity_maintenance', 0);

        Auth::forgetGuards();
        $this->withToken($staffToken)
            ->postJson("/api/v1/rentals/{$firstId}/return", [
                'items' => [[
                    'equipment_id' => $equipment->id,
                    'returned_good_qty' => 1,
                    'returned_damaged_qty' => 1,
                    'returned_maintenance_qty' => 1,
                    'damage_fee' => '50.00',
                    'damage_notes' => 'Broken buckle',
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('data.rental.items.0.quantity', 3)
            ->assertJsonPath('data.rental.items.0.returned_good_qty', 1)
            ->assertJsonPath('data.rental.items.0.returned_damaged_qty', 1)
            ->assertJsonPath('data.rental.items.0.returned_maintenance_qty', 1)
            ->assertJsonPath('data.rental.items.0.damage_fee', '50.00');
        $this->assertSame(0, $equipment->fresh()->quantity_rented);
        $this->assertSame(1, $equipment->fresh()->quantity_damaged);
        $this->assertSame(1, $equipment->fresh()->quantity_maintenance);
        $this->assertSame(3, $equipment->fresh()->quantity_available);
        $this->withToken($staffToken)
            ->getJson('/api/v1/staff/equipment')
            ->assertOk()
            ->assertJsonPath('data.items.0.quantity_rented', 0)
            ->assertJsonPath('data.items.0.quantity_damaged', 1)
            ->assertJsonPath('data.items.0.quantity_maintenance', 1);

        Auth::forgetGuards();
        $this->withToken($customerToken)
            ->patchJson("/api/v1/equipment/{$equipment->id}/repair", ['source' => 'damaged', 'quantity' => 1])
            ->assertForbidden();
        Auth::forgetGuards();
        $this->withToken($staffToken)
            ->patchJson("/api/v1/equipment/{$equipment->id}/repair", ['source' => 'damaged', 'quantity' => 1])
            ->assertOk()
            ->assertJsonPath('data.equipment.quantity_damaged', 0);
        $this->withToken($staffToken)
            ->patchJson("/api/v1/equipment/{$equipment->id}/repair", ['source' => 'under_maintenance', 'quantity' => 1])
            ->assertOk()
            ->assertJsonPath('data.equipment.quantity_maintenance', 0)
            ->assertJsonPath('data.equipment.quantity_available', 5);
    }

    public function test_equipment_total_cannot_be_reduced_below_rented_damaged_and_maintenance_units(): void
    {
        $equipment = $this->createEquipment('TOTAL-GUARD-SURF-001', 4);
        $customer = $this->createUser('total-guard-customer@example.test', Role::Customer);
        $staff = $this->createUser('total-guard-staff@example.test', Role::Staff);
        $admin = $this->createUser('total-guard-admin@example.test', Role::Admin);
        $customerToken = $customer->createToken('test')->plainTextToken;
        $staffToken = $staff->createToken('test')->plainTextToken;
        $adminToken = $admin->createToken('test')->plainTextToken;
        $rentalId = $this->withToken($customerToken)
            ->postJson('/api/v1/rentals', [
                'items' => [['equipment_id' => $equipment->id, 'quantity' => 2]],
                'due_at' => now()->addHours(8)->toIso8601String(),
            ])
            ->assertCreated()
            ->json('data.rental.id');
        Auth::forgetGuards();
        $this->withToken($staffToken)->patchJson("/api/v1/rentals/{$rentalId}/checkout")->assertOk();

        Auth::forgetGuards();
        $this->withToken($adminToken)
            ->putJson("/api/v1/equipment/{$equipment->id}", [
                'name' => $equipment->name,
                'category' => $equipment->category->value,
                'rental_price' => $equipment->rental_price,
                'condition' => 'good',
                'status' => 'available',
                'quantity_total' => 1,
                'low_stock_threshold' => 2,
            ])
            ->assertStatus(409)
            ->assertJsonPath('success', false);

        $this->assertSame(4, $equipment->fresh()->quantity_total);
        $this->assertSame(2, $equipment->fresh()->quantity_rented);
    }

    public function test_low_stock_notification_fires_once_when_checkout_crosses_the_threshold(): void
    {
        $equipment = $this->createEquipment('LOW-STOCK-SURF-001', 4, 2);
        $admin = $this->createUser('low-stock-admin@example.test', Role::Admin);
        $customer = $this->createUser('low-stock-customer@example.test', Role::Customer);
        $staff = $this->createUser('low-stock-staff@example.test', Role::Staff);
        $customerToken = $customer->createToken('test')->plainTextToken;
        $staffToken = $staff->createToken('test')->plainTextToken;
        $rentalIds = [];

        for ($index = 0; $index < 3; $index++) {
            $rentalIds[] = $this->withToken($customerToken)
                ->postJson('/api/v1/rentals', [
                    'items' => [['equipment_id' => $equipment->id, 'quantity' => 1]],
                    'due_at' => now()->addHours(8)->toIso8601String(),
                ])
                ->assertCreated()
                ->json('data.rental.id');
        }

        Auth::forgetGuards();
        foreach ($rentalIds as $rentalId) {
            $this->withToken($staffToken)->patchJson("/api/v1/rentals/{$rentalId}/checkout")->assertOk();
        }

        $this->assertSame(
            1,
            $admin->notifications()->where('data->event', 'equipment.low_availability')
                ->where('data->related_id', $equipment->id)->count(),
        );
        $this->assertSame(1, $equipment->fresh()->quantity_available);
    }

    private function createEquipment(string $name = 'Test Surfboard', int $quantityTotal = 1, int $threshold = 2): Equipment
    {
        return Equipment::query()->create([
            'name' => 'Test Surfboard '.$name,
            'category' => EquipmentCategory::Surfboard,
            'rental_price' => '300.00',
            'condition' => EquipmentCondition::Good,
            'status' => EquipmentStatus::Available,
            'quantity_total' => $quantityTotal,
            'low_stock_threshold' => $threshold,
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
}
