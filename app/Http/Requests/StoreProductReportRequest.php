<?php

namespace App\Http\Requests;

use App\Models\Product;
use App\Models\Report;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreProductReportRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function prepareForValidation(): void
    {
        $explanation = $this->input('explanation');

        if (is_string($explanation)) {
            $this->merge(['explanation' => trim($explanation)]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', Rule::in(array_keys(Report::REASONS))],
            'explanation' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $user = $this->user();
                $product = $this->route('product');

                if ($user === null || ! $product instanceof Product) {
                    return;
                }

                if (Report::hasOpenReportFor($user, $product)) {
                    $validator->errors()->add('report', __('You already have an open report for this item.'));
                }
            },
        ];
    }

    /**
     * Get custom validation messages.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => __('Choose a reason for this report.'),
            'reason.in' => __('Choose a valid reason.'),
            'explanation.string' => __('Enter a valid explanation.'),
            'explanation.max' => __('The explanation may not exceed 1000 characters.'),
        ];
    }
}
