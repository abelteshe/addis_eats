<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateNotificationPreferencesRequest;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class NotificationPreferenceController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        return ApiResponse::ok([
            'order_updates' => [
                'mail' => $user->wants('order_updates', 'mail'),
                'sms' => $user->wants('order_updates', 'sms'),
            ],
            'marketing' => [
                'mail' => $user->wants('marketing', 'mail'),
            ],
        ]);
    }

    public function update(UpdateNotificationPreferencesRequest $request): JsonResponse
    {
        $user = $request->user();
        $merged = array_replace_recursive(
            $user->notification_preferences ?? [],
            $request->validated(),
        );

        $user->forceFill(['notification_preferences' => $merged])->save();

        return $this->show($request);
    }
}
