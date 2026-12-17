<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class IndexRestaurantRequest extends FormRequest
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
            'is_active' => ['nullable', 'boolean'],
            'search' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'string', 'max:50'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * @return array{area: string|null, is_active: bool|null, search: string|null}
     */
    public function filters(): array
    {
        return [
            'area' => $this->filled('area') ? $this->string('area')->trim()->toString() : null,
            'is_active' => $this->has('is_active') ? $this->boolean('is_active') : null,
            'search' => $this->filled('search') ? $this->string('search')->trim()->toString() : null,
        ];
    }
}
