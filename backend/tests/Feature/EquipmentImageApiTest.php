<?php

namespace Tests\Feature;

use App\Enums\EquipmentCategory;
use App\Enums\EquipmentCondition;
use App\Enums\Role;
use App\Models\Equipment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EquipmentImageApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_create_equipment_with_a_valid_image(): void
    {
        Storage::fake('public');
        Sanctum::actingAs($this->user(Role::Staff));

        $response = $this->post('/api/v1/equipment', [
            ...$this->equipmentAttributes(),
            'image' => $this->pngFile('snorkel-mask.png'),
        ], ['Accept' => 'application/json']);

        $response->assertCreated();
        $path = Equipment::query()->firstOrFail()->image_path;
        Storage::disk('public')->assertExists($path);
        $this->assertStringContainsString('/storage/equipment/', $response->json('data.equipment.image_url'));
    }

    public function test_equipment_image_upload_rejects_unsupported_and_oversized_files(): void
    {
        Storage::fake('public');
        Sanctum::actingAs($this->user(Role::Staff));

        $this->post('/api/v1/equipment', [
            ...$this->equipmentAttributes(),
            'image' => UploadedFile::fake()->create('notes.txt', 10, 'text/plain'),
        ], ['Accept' => 'application/json'])->assertUnprocessable();

        $this->post('/api/v1/equipment', [
            ...$this->equipmentAttributes(),
            'image' => $this->pngFile('large.png', 2 * 1024 * 1024),
        ], ['Accept' => 'application/json'])->assertUnprocessable();

        $this->assertDatabaseCount('equipment', 0);
        $this->assertSame([], Storage::disk('public')->allFiles('equipment'));
    }

    public function test_replacing_an_equipment_image_removes_the_previous_file(): void
    {
        Storage::fake('public');
        $oldPath = 'equipment/old-image.jpg';
        Storage::disk('public')->put($oldPath, 'old image');
        $equipment = $this->equipment(['image_path' => $oldPath]);
        Sanctum::actingAs($this->user(Role::Admin));

        $response = $this->post('/api/v1/equipment/'.$equipment->id, [
            '_method' => 'PUT',
            ...$this->equipmentAttributes($equipment->id),
            'image' => $this->pngFile('replacement.png'),
        ], ['Accept' => 'application/json']);

        $response->assertOk();
        Storage::disk('public')->assertMissing($oldPath);
        $newPath = $equipment->fresh()->image_path;
        $this->assertNotSame($oldPath, $newPath);
        Storage::disk('public')->assertExists($newPath);
    }

    public function test_deleting_equipment_removes_its_uploaded_image(): void
    {
        Storage::fake('public');
        $imagePath = 'equipment/to-delete.png';
        Storage::disk('public')->put($imagePath, 'image');
        $equipment = $this->equipment(['image_path' => $imagePath]);
        Sanctum::actingAs($this->user(Role::Admin));

        $this->deleteJson('/api/v1/equipment/'.$equipment->id)->assertOk();

        $this->assertDatabaseMissing('equipment', ['id' => $equipment->id]);
        Storage::disk('public')->assertMissing($imagePath);
    }

    public function test_customer_cannot_upload_equipment_images(): void
    {
        Sanctum::actingAs($this->user(Role::Customer));

        $this->post('/api/v1/equipment', [
            ...$this->equipmentAttributes(),
            'image' => $this->pngFile('mask.png'),
        ], ['Accept' => 'application/json'])->assertForbidden();

        $this->assertDatabaseCount('equipment', 0);
    }

    public function test_staff_cannot_create_or_rename_equipment_to_a_normalized_duplicate(): void
    {
        $existing = $this->equipment();
        $staff = $this->user(Role::Staff);
        Sanctum::actingAs($staff);

        $this->postJson('/api/v1/equipment', [
            ...$this->equipmentAttributes(),
            'name' => '  TEST   SNORKELING mask ',
        ])
            ->assertStatus(409)
            ->assertJsonPath('errors.equipment.0', 'This equipment already exists. Add quantity to it?')
            ->assertJsonPath('errors.equipment_id.0', (string) $existing->id);

        $other = $this->equipment([
            'name' => 'Another Mask',
            'category' => EquipmentCategory::Mask,
        ]);
        $this->putJson('/api/v1/equipment/'.$other->id, [
            ...$this->equipmentAttributes($other->id),
            'name' => 'test snorkeling MASK',
        ])
            ->assertStatus(409)
            ->assertJsonPath('errors.equipment.0', 'This equipment already exists. Add quantity to it?');

        $this->assertSame('Another Mask', $other->fresh()->name);
    }

    public function test_staff_can_add_stock_without_creating_another_equipment_row(): void
    {
        $equipment = $this->equipment(['quantity_total' => 5]);
        Sanctum::actingAs($this->user(Role::Staff));

        $this->postJson('/api/v1/equipment/'.$equipment->id.'/stock', ['quantity' => 4])
            ->assertOk()
            ->assertJsonPath('data.equipment.quantity_total', 9)
            ->assertJsonPath('data.equipment.quantity_available', 9);

        $this->assertDatabaseCount('equipment', 1);
    }

    /**
     * @return array<string, mixed>
     */
    private function equipmentAttributes(?int $id = null): array
    {
        return [
            'name' => 'Test Snorkeling Mask',
            'category' => EquipmentCategory::Mask->value,
            'rental_price' => 150,
            'quantity_total' => 5,
            'low_stock_threshold' => 1,
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function equipment(array $overrides = []): Equipment
    {
        return Equipment::query()->create([
            'name' => 'Test Snorkeling Mask',
            'category' => EquipmentCategory::Mask,
            'rental_price' => 150,
            'condition' => EquipmentCondition::Good,
            'status' => 'available',
            'quantity_total' => 5,
            'quantity_rented' => 0,
            'quantity_damaged' => 0,
            'quantity_maintenance' => 0,
            'low_stock_threshold' => 1,
            'is_active' => true,
            ...$overrides,
        ]);
    }

    private function user(Role $role): User
    {
        return User::query()->create([
            'name' => 'Test User',
            'email' => 'equipment-'.strtolower($role->value).'-'.fake()->unique()->numerify('####').'@example.test',
            'password' => 'test-password',
            'role' => $role,
        ]);
    }

    private function pngFile(string $name, int $paddingBytes = 0): UploadedFile
    {
        $image = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADUlEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC',
            true,
        );
        if ($image === false) {
            throw new \LogicException('The embedded test image could not be decoded.');
        }

        return UploadedFile::fake()->createWithContent($name, $image.str_repeat('x', $paddingBytes));
    }
}
