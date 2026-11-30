<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateBusinessStorefrontRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'business_name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'city_region' => ['required', 'string', 'max:255'],
            'logo' => ['nullable', 'file', 'mimes:jpeg,png,webp', 'extensions:jpeg,jpg,png,webp', 'max:2048'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'business_name.required' => __('Enter your business name.'),
            'business_name.max' => __('Business name must be 255 characters or fewer.'),
            'description.max' => __('Description must be 2000 characters or fewer.'),
            'city_region.required' => __('Enter your city or region.'),
            'city_region.max' => __('City or region must be 255 characters or fewer.'),
            'logo.mimes' => __('The logo must be a JPEG, PNG, or WebP image.'),
            'logo.extensions' => __('The logo must be a JPEG, PNG, or WebP image.'),
            'logo.max' => __('The logo must be 2 MB or smaller.'),
        ];
    }
}
