<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationResource;
use App\Http\Responses\ApiResponse;
use App\Support\ApiQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class NotificationController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = $request->user()
            ->notifications()
            ->when($request->boolean('unread'), fn ($q) => $q->whereNull('read_at'))
            ->latest();

        return NotificationResource::collection(
            $query->paginate(ApiQuery::perPage($request))
        );
    }

    public function markAsRead(Request $request, string $notification): JsonResponse
    {
        $item = $request->user()
            ->notifications()
            ->whereKey($notification)
            ->firstOrFail();

        $item->markAsRead();

        return ApiResponse::ok([
            'id' => $item->id,
            'read_at' => $item->fresh()->read_at?->toIso8601String(),
        ]);
    }

    public function markAllAsRead(Request $request): JsonResponse
    {
        $updatedCount = $request->user()
            ->unreadNotifications()
            ->update(['read_at' => now()]);

        return ApiResponse::ok([
            'marked_read_count' => $updatedCount,
        ]);
    }
}
