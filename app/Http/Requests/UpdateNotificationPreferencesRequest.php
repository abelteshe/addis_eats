<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateNotificationPreferencesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'order_updates' => ['sometimes', 'array'],
            'order_updates.mail' => ['sometimes', 'boolean'],
            'order_updates.sms' => ['sometimes', 'boolean'],
            'marketing' => ['sometimes', 'array'],
            'marketing.mail' => ['sometimes', 'boolean'],
        ];
    }
}
