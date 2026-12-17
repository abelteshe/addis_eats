<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDishRequest extends FormRequest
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
        $dish = $this->route('dish');

        return [
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:120',
                Rule::unique('dishes', 'name')
                    ->where(fn ($q) => $q->where('restaurant_id', $dish?->restaurant_id))
                    ->ignore($dish),
            ],
            'price' => ['sometimes', 'required', 'integer', 'min:1'],
            'cost_price' => ['nullable', 'integer', 'min:0'],
            'is_fasting' => ['sometimes', 'boolean'],
            'area' => ['sometimes', 'required', 'string', 'max:120'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $updates = [];

        if ($this->has('name')) {
            $updates['name'] = trim((string) $this->input('name'));
        }

        if ($this->has('area')) {
            $updates['area'] = trim((string) $this->input('area'));
        }

        if ($updates !== []) {
            $this->merge($updates);
        }
    }
}
