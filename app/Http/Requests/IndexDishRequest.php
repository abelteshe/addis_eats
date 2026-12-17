<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Restaurant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexDishRequest extends FormRequest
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
            'area' => ['nullable', 'string', 'max:120'],
            'max_price' => ['nullable', 'integer', 'min:1'],
            'fasting' => ['nullable', 'boolean'],
            'restaurant_id' => ['nullable', 'integer', Rule::exists('restaurants', 'id')],
            'search' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'string', 'max:50'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * @return array{area: string|null, max_price: int|null, fasting: bool|null, restaurant_id: int|null, search: string|null}
     */
    public function filters(): array
    {
        $routeRestaurant = $this->route('restaurant');
        $restaurantId = match (true) {
            $routeRestaurant instanceof Restaurant => $routeRestaurant->id,
            is_numeric($routeRestaurant) => (int) $routeRestaurant,
            $this->filled('restaurant_id') => $this->integer('restaurant_id'),
            default => null,
        };

        return [
            'area' => $this->filled('area') ? $this->string('area')->trim()->toString() : null,
            'max_price' => $this->filled('max_price') ? $this->integer('max_price') : null,
            'fasting' => $this->has('fasting') ? $this->boolean('fasting') : null,
            'restaurant_id' => $restaurantId,
            'search' => $this->filled('search') ? $this->string('search')->trim()->toString() : null,
        ];
    }
}
