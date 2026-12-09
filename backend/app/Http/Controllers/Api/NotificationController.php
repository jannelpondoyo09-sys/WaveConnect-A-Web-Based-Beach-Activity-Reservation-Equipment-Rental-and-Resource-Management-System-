<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Gate;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', DatabaseNotification::class);
        $unread = $request->query('unread');
        if (in_array($unread, [true, false, 1, 0, 'true', 'false', '1', '0'], true)) {
            $request->merge(['unread' => filter_var($unread, FILTER_VALIDATE_BOOLEAN)]);
        }
        $validated = $request->validate([
            'unread' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $query = $request->user()->notifications()
            ->where(function ($query): void {
                $query->whereNull('data->event')
                    ->orWhere('data->event', 'not like', 'queue.%');
            })
            ->latest();

        if ($request->boolean('unread')) {
            $query->whereNull('read_at');
        }

        $notifications = $query->paginate($validated['per_page'] ?? 10);

        return response()->json([
            'success' => true,
            'message' => 'Notifications retrieved successfully.',
            'data' => [
                'items' => NotificationResource::collection($notifications->items())->resolve($request),
                'pagination' => [
                    'current_page' => $notifications->currentPage(),
                    'last_page' => $notifications->lastPage(),
                    'per_page' => $notifications->perPage(),
                    'total' => $notifications->total(),
                ],
            ],
            'errors' => null,
        ]);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        $count = $request->user()->notifications()
            ->whereNull('read_at')
            ->where(function ($query): void {
                $query->whereNull('data->event')
                    ->orWhere('data->event', 'not like', 'queue.%');
            })
            ->count();

        return response()->json([
            'success' => true,
            'message' => 'Unread notification count retrieved successfully.',
            'data' => ['count' => $count],
            'errors' => null,
        ]);
    }

    public function markRead(Request $request, string $notificationId): JsonResponse
    {
        $notification = $request->user()->notifications()->findOrFail($notificationId);
        Gate::authorize('update', $notification);
        $notification->markAsRead();

        return response()->json([
            'success' => true,
            'message' => 'Notification marked as read.',
            'data' => ['notification' => new NotificationResource($notification->refresh())],
            'errors' => null,
        ]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $updated = $request->user()->notifications()
            ->whereNull('read_at')
            ->where(function ($query): void {
                $query->whereNull('data->event')
                    ->orWhere('data->event', 'not like', 'queue.%');
            })
            ->update(['read_at' => now()]);

        return response()->json([
            'success' => true,
            'message' => 'All notifications marked as read.',
            'data' => ['updated' => $updated],
            'errors' => null,
        ]);
    }

    public function destroy(Request $request, string $notificationId): JsonResponse
    {
        $notification = $request->user()->notifications()->findOrFail($notificationId);
        Gate::authorize('delete', $notification);
        $notification->delete();

        return response()->json([
            'success' => true,
            'message' => 'Notification deleted.',
            'data' => null,
            'errors' => null,
        ]);
    }
}
