<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class DismissReportRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->isActiveAdmin();
    }

    public function prepareForValidation(): void
    {
        $reason = $this->input('dismiss_reason');

        if (is_string($reason)) {
            $this->merge(['dismiss_reason' => trim($reason)]);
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
            'dismiss_reason' => ['required', 'string', 'min:10', 'max:500'],
            'confirm_dismiss' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'dismiss_reason.required' => __('Enter a dismissal reason.'),
            'dismiss_reason.string' => __('Enter a valid dismissal reason.'),
            'dismiss_reason.min' => __('The dismissal reason must be at least 10 characters.'),
            'dismiss_reason.max' => __('The dismissal reason may not exceed 500 characters.'),
            'confirm_dismiss.accepted' => __('Confirm the dismissal before submitting.'),
        ];
    }
}
