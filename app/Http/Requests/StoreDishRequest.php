<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Restaurant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDishRequest extends FormRequest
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
        $restaurantId = $this->integer('restaurant_id');

        return [
            'restaurant_id' => ['required', 'integer', Rule::exists('restaurants', 'id')],
            'name' => [
                'required',
                'string',
                'max:120',
                Rule::unique('dishes', 'name')->where(fn ($q) => $q->where('restaurant_id', $restaurantId)),
            ],
            'price' => ['required', 'integer', 'min:1'],
            'cost_price' => ['nullable', 'integer', 'min:0'],
            'is_fasting' => ['sometimes', 'boolean'],
            'area' => ['required', 'string', 'max:120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'የምግቡ ስም ያስገቡ',
            'name.max' => 'ያስገቡት ስም ረጅም ነው ....',
            'price.integer' => 'የዋጋ ተመን በቁጥር ያስገቡ',
        ];
    }

    protected function prepareForValidation(): void
    {
        $routeRestaurant = $this->route('restaurant');
        $updates = [];

        if ($routeRestaurant instanceof Restaurant) {
            $updates['restaurant_id'] = $routeRestaurant->id;
        }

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
