<?php

namespace App\Http\Controllers\Api;

use App\Enums\EquipmentCondition;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\AddEquipmentStockRequest;
use App\Http\Requests\EquipmentIndexRequest;
use App\Http\Requests\EquipmentRequest;
use App\Http\Requests\RepairEquipmentRequest;
use App\Http\Requests\UpdateEquipmentConditionRequest;
use App\Http\Resources\EquipmentResource;
use App\Models\Equipment;
use App\Repositories\EquipmentRepository;
use App\Services\EquipmentService;
use Illuminate\Http\JsonResponse;

class EquipmentController extends Controller
{
    public function index(
        EquipmentIndexRequest $request,
        EquipmentRepository $equipment,
    ): JsonResponse {
        $includeInactive = $request->user()?->role === Role::Admin
            && $request->boolean('include_inactive');
        $paginator = $equipment->paginate($request->validated(), $includeInactive);

        return response()->json([
            'success' => true,
            'message' => 'Equipment retrieved successfully.',
            'data' => [
                'items' => EquipmentResource::collection($paginator->items())->resolve($request),
                'pagination' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                ],
            ],
            'errors' => null,
        ]);
    }

    public function show(EquipmentIndexRequest $request, Equipment $equipment, EquipmentRepository $repository): JsonResponse
    {
        $equipment = $repository->find($equipment->id);
        if (! $equipment->is_active && $request->user()?->role !== Role::Admin) {
            return response()->json([
                'success' => false,
                'message' => 'Equipment not found.',
                'data' => null,
                'errors' => null,
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Equipment retrieved successfully.',
            'data' => [
                'equipment' => new EquipmentResource($equipment),
            ],
            'errors' => null,
        ]);
    }

    public function store(EquipmentRequest $request, EquipmentService $equipmentService): JsonResponse
    {
        $equipment = $equipmentService->create($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Equipment created successfully.',
            'data' => [
                'equipment' => new EquipmentResource($equipment),
            ],
            'errors' => null,
        ], 201);
    }

    public function update(
        EquipmentRequest $request,
        Equipment $equipment,
        EquipmentService $equipmentService,
    ): JsonResponse {
        $equipment = $equipmentService->update($equipment, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Equipment updated successfully.',
            'data' => [
                'equipment' => new EquipmentResource($equipment),
            ],
            'errors' => null,
        ]);
    }

    public function addStock(
        AddEquipmentStockRequest $request,
        Equipment $equipment,
        EquipmentService $equipmentService,
    ): JsonResponse {
        $equipment = $equipmentService->addStock($equipment, $request->validated('quantity'));

        return response()->json([
            'success' => true,
            'message' => 'Equipment stock added successfully.',
            'data' => [
                'equipment' => new EquipmentResource($equipment),
            ],
            'errors' => null,
        ]);
    }

    public function updateCondition(
        UpdateEquipmentConditionRequest $request,
        Equipment $equipment,
        EquipmentService $equipmentService,
    ): JsonResponse {
        $condition = EquipmentCondition::from($request->validated('condition'));
        $equipment = $equipmentService->updateCondition($equipment, $condition);

        return response()->json([
            'success' => true,
            'message' => 'Equipment condition updated successfully.',
            'data' => [
                'equipment' => new EquipmentResource($equipment),
            ],
            'errors' => null,
        ]);
    }

    public function repair(
        RepairEquipmentRequest $request,
        Equipment $equipment,
        EquipmentService $equipmentService,
    ): JsonResponse {
        $validated = $request->validated();
        $equipment = $equipmentService->repair($equipment, $validated['source'], $validated['quantity']);

        return response()->json([
            'success' => true,
            'message' => 'Equipment quantity repaired successfully.',
            'data' => [
                'equipment' => new EquipmentResource($equipment),
            ],
            'errors' => null,
        ]);
    }

    public function destroy(Equipment $equipment, EquipmentService $equipmentService): JsonResponse
    {
        $equipmentService->delete($equipment);

        return response()->json([
            'success' => true,
            'message' => 'Equipment deleted successfully.',
            'data' => null,
            'errors' => null,
        ]);
    }
}
