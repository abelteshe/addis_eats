<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enum\OrderStatus;
use App\Models\Restaurant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexOrderRequest extends FormRequest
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
            'status' => ['nullable', Rule::enum(OrderStatus::class)],
            'restaurant_id' => ['nullable', 'integer', Rule::exists('restaurants', 'id')],
            'sort' => ['nullable', 'string', 'max:50'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * @return array{status: string|null, restaurant_id: int|null}
     */
    public function filters(): array
    {
        $routeRestaurant = $this->route('restaurant');
        $restaurantId = $routeRestaurant instanceof Restaurant
            ? $routeRestaurant->id
            : ($this->filled('restaurant_id') ? $this->integer('restaurant_id') : null);

        return [
            'status' => $this->filled('status') ? $this->string('status')->toString() : null,
            'restaurant_id' => $restaurantId,
        ];
    }
}
