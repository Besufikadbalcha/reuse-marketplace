<?php

namespace App\Http\Requests;

use App\Models\Report;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReviewReportRequest extends FormRequest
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
        $note = $this->input('note');

        if (is_string($note)) {
            $this->merge(['note' => trim($note)]);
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
            'resolution' => ['required', Rule::in(array_keys(Report::RESOLUTIONS))],
            'note' => ['required', 'string', 'min:10', 'max:1000'],
            'confirm_review' => ['accepted'],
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
            'resolution.required' => __('Choose a resolution.'),
            'resolution.in' => __('Choose a valid resolution.'),
            'note.required' => __('Enter a review reason.'),
            'note.string' => __('Enter a valid note.'),
            'note.min' => __('The review reason must be at least 10 characters.'),
            'note.max' => __('The review reason may not exceed 1000 characters.'),
            'confirm_review.accepted' => __('Confirm the review before submitting.'),
        ];
    }
}
