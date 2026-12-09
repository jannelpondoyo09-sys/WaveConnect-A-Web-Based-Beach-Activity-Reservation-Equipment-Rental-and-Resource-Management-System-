<?php

namespace App\Services;

use App\Enums\EquipmentCondition;
use App\Enums\EquipmentStatus;
use App\Models\Equipment;
use App\Repositories\EquipmentRepository;
use Illuminate\Http\UploadedFile;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class EquipmentService
{
    public function __construct(private readonly EquipmentRepository $equipment) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Equipment
    {
        $quantityTotal = (int) $attributes['quantity_total'];
        $condition = EquipmentCondition::tryFrom($attributes['condition'] ?? 'good') ?? EquipmentCondition::Good;
        $status = EquipmentStatus::tryFrom($attributes['status'] ?? 'available') ?? EquipmentStatus::Available;

        if ($status === EquipmentStatus::Rented) {
            $this->throwConflict('status', 'Equipment must be checked out through a rental.');
        }

        $this->assertConditionMatchesStatus($condition, $status);

        [$attributes, $storedImagePath] = $this->prepareImageAttributes($attributes);
        $attributes['quantity_rented'] = 0;
        $attributes['quantity_damaged'] = $condition === EquipmentCondition::Damaged ? $quantityTotal : 0;
        $attributes['quantity_maintenance'] = $condition === EquipmentCondition::UnderMaintenance ? $quantityTotal : 0;
        $attributes['low_stock_threshold'] ??= 2;
        $attributes['condition'] = $condition;
        $attributes['status'] = $status === EquipmentStatus::Available
            ? EquipmentStatus::Available
            : $status;

        try {
            return DB::transaction(function () use ($attributes): Equipment {
                $duplicate = Equipment::query()
                    ->matchingName($attributes['name'], $attributes['category'])
                    ->lockForUpdate()
                    ->first();

                if ($duplicate !== null) {
                    $this->throwDuplicate($duplicate);
                }

                return $this->equipment->create($attributes);
            }, attempts: 3);
        } catch (QueryException $exception) {
            $this->discardUploadedImage($storedImagePath);
            if ($this->isUniqueConstraintViolation($exception)) {
                $duplicate = Equipment::query()
                    ->matchingName($attributes['name'], $attributes['category'])
                    ->first();
                if ($duplicate !== null) {
                    $this->throwDuplicate($duplicate);
                }
            }

            throw $exception;
        } catch (Throwable $exception) {
            $this->discardUploadedImage($storedImagePath);
            throw $exception;
        }
    }

    public function addStock(Equipment $equipment, int $quantity): Equipment
    {
        return DB::transaction(function () use ($equipment, $quantity): Equipment {
            $equipment = $this->equipment->findForUpdate($equipment->id);

            if ($equipment->quantity_total + $quantity > 1_000_000) {
                throw ValidationException::withMessages([
                    'quantity' => 'The resulting equipment total cannot exceed 1,000,000.',
                ]);
            }

            $equipment->increment('quantity_total', $quantity);

            return $this->equipment->find($equipment->id);
        }, attempts: 3);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Equipment $equipment, array $attributes): Equipment
    {
        [$attributes, $storedImagePath, $removeImage] = $this->prepareImageAttributes($attributes);
        $oldImagePath = null;

        try {
            $updated = DB::transaction(function () use ($equipment, $attributes, &$oldImagePath): Equipment {
                $equipment = $this->equipment->findForUpdate($equipment->id);
                $oldImagePath = $equipment->image_path;
                $name = $attributes['name'] ?? $equipment->name;
                $category = $attributes['category'] ?? $equipment->category;
                $duplicate = Equipment::query()
                    ->matchingName($name, $category)
                    ->where('id', '<>', $equipment->id)
                    ->lockForUpdate()
                    ->first();

                if ($duplicate !== null) {
                    $this->throwDuplicate($duplicate);
                }

                $quantityTotal = (int) ($attributes['quantity_total'] ?? $equipment->quantity_total);
                $unavailable = $equipment->quantity_rented
                    + $equipment->quantity_damaged
                    + $equipment->quantity_maintenance;

                if ($quantityTotal < $unavailable) {
                    $this->throwConflict(
                        'quantity_total',
                        'Total quantity cannot be lower than the number of rented, damaged, and maintenance units.',
                    );
                }

                $attributes['quantity_total'] = $quantityTotal;
                unset($attributes['condition'], $attributes['status']);

                return $this->equipment->update($equipment, $attributes);
            }, attempts: 3);
        } catch (QueryException $exception) {
            $this->discardUploadedImage($storedImagePath);
            if ($this->isUniqueConstraintViolation($exception)) {
                $name = $attributes['name'] ?? $equipment->name;
                $category = $attributes['category'] ?? $equipment->category;
                $duplicate = Equipment::query()
                    ->matchingName($name, $category)
                    ->where('id', '<>', $equipment->id)
                    ->first();
                if ($duplicate !== null) {
                    $this->throwDuplicate($duplicate);
                }
            }

            throw $exception;
        } catch (Throwable $exception) {
            $this->discardUploadedImage($storedImagePath);
            throw $exception;
        }

        if ($storedImagePath !== null || $removeImage) {
            $this->deleteUploadedImage($oldImagePath);
        }

        return $updated;
    }

    public function updateCondition(Equipment $equipment, EquipmentCondition $condition): Equipment
    {
        return DB::transaction(function () use ($equipment, $condition): Equipment {
            $equipment = $this->equipment->findForUpdate($equipment->id);

            if ($equipment->quantity_total !== 1 || $equipment->quantity_rented > 0) {
                throw ValidationException::withMessages([
                    'condition' => 'For quantity-based inventory, use the repair action or record the condition during return.',
                ]);
            }

            $changes = [
                'condition' => $condition,
                'quantity_damaged' => $condition === EquipmentCondition::Damaged ? 1 : 0,
                'quantity_maintenance' => $condition === EquipmentCondition::UnderMaintenance ? 1 : 0,
            ];

            return $this->equipment->update($equipment, $changes);
        }, attempts: 3);
    }

    public function repair(Equipment $equipment, string $source, int $quantity): Equipment
    {
        return DB::transaction(function () use ($equipment, $source, $quantity): Equipment {
            $equipment = $this->equipment->findForUpdate($equipment->id);
            $sourceField = $source === 'damaged' ? 'quantity_damaged' : 'quantity_maintenance';

            if ($quantity > $equipment->{$sourceField}) {
                throw ValidationException::withMessages([
                    'quantity' => 'The repair quantity cannot exceed the number of units in that condition.',
                ]);
            }

            $equipment->decrement($sourceField, $quantity);

            return $this->equipment->find($equipment->id);
        }, attempts: 3);
    }

    public function delete(Equipment $equipment): void
    {
        $imagePath = DB::transaction(function () use ($equipment): ?string {
            $equipment = $this->equipment->findForUpdate($equipment->id);

            if ($equipment->quantity_rented > 0) {
                $this->throwConflict('equipment', 'Equipment with an active rental cannot be deleted.');
            }

            if ($equipment->rentalItems()->exists()) {
                throw ValidationException::withMessages([
                    'equipment' => 'Equipment with rental history cannot be deleted.',
                ]);
            }

            $imagePath = $equipment->image_path;
            $this->equipment->delete($equipment);

            return $imagePath;
        });

        $this->deleteUploadedImage($imagePath);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{array<string, mixed>, string|null, bool}
     */
    private function prepareImageAttributes(array $attributes): array
    {
        $image = $attributes['image'] ?? null;
        $removeImage = filter_var($attributes['remove_image'] ?? false, FILTER_VALIDATE_BOOLEAN);
        unset($attributes['image'], $attributes['remove_image']);

        if ($image instanceof UploadedFile) {
            $path = $image->store('equipment', 'public');
            if (! is_string($path) || $path === '') {
                throw new RuntimeException('The equipment image could not be stored.');
            }

            $attributes['image_path'] = $path;

            return [$attributes, $path, false];
        }

        if ($removeImage) {
            $attributes['image_path'] = null;
        }

        return [$attributes, null, $removeImage];
    }

    private function deleteUploadedImage(?string $path): void
    {
        if ($path === null || ! str_starts_with($path, 'equipment/')) {
            return;
        }

        $disk = Storage::disk('public');
        if ($disk->exists($path) && ! $disk->delete($path)) {
            throw new RuntimeException('The previous equipment image could not be deleted.');
        }
    }

    private function discardUploadedImage(?string $path): void
    {
        if ($path === null) {
            return;
        }

        $disk = Storage::disk('public');
        if ($disk->exists($path) && ! $disk->delete($path)) {
            report(new RuntimeException('A failed equipment update left an uploaded image in storage.'));
        }
    }

    private function assertConditionMatchesStatus(EquipmentCondition $condition, EquipmentStatus $status): void
    {
        if ($this->statusForCondition($condition) !== $status) {
            throw ValidationException::withMessages([
                'status' => 'Equipment status must match its recorded condition.',
            ]);
        }
    }

    private function statusForCondition(EquipmentCondition $condition): EquipmentStatus
    {
        return match ($condition) {
            EquipmentCondition::Good, EquipmentCondition::Fair => EquipmentStatus::Available,
            EquipmentCondition::Damaged => EquipmentStatus::Damaged,
            EquipmentCondition::UnderMaintenance => EquipmentStatus::UnderMaintenance,
        };
    }

    private function throwConflict(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message])->status(409);
    }

    private function throwDuplicate(Equipment $duplicate): never
    {
        throw ValidationException::withMessages([
            'equipment' => 'This equipment already exists. Add quantity to it?',
            'equipment_id' => [(string) $duplicate->id],
        ])->status(409);
    }

    private function isUniqueConstraintViolation(QueryException $exception): bool
    {
        return in_array((string) $exception->getCode(), ['23000', '23505'], true);
    }
}
