<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreDishRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name'  => ['required', 'string', 'max:120', 'unique:dishes,name'],
            'price' => ['required', 'integer', 'min:1'],
            'area' => ['required', 'string', 'max:120'],
        ];
    }


    /**
     * Get the error messages for the defined validation rules.
     *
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

    // Runs before the rules — clean the input first
    protected function prepareForValidation(): void
    {
        $this->merge([
            // 'phone' => preg_replace('/\s+/', '', (string) $this->phone),
            'area'  => trim((string) $this->area),
        ]);
    }
}
