<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRestaurantMembershipRequest extends FormRequest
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
            'status' => ['sometimes', 'required', Rule::in(['active', 'suspended', 'revoked'])],
            'role' => ['sometimes', 'required', 'string', Rule::in([
                'restaurant_owner',
                'restaurant_manager',
                'menu_manager',
                'cashier',
                'kitchen_staff',
            ])],
        ];
    }
}
