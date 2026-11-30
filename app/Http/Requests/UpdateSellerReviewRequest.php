<?php

namespace App\Http\Requests;

use App\Models\SellerReview;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSellerReviewRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $review = $this->route('review');

        return $review instanceof SellerReview && $review->isOwnedBy($this->user());
    }

    protected function failedAuthorization(): void
    {
        abort(404);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'rating' => ['required', 'integer', 'between:1,5'],
            'body' => ['nullable', 'string', 'max:1000'],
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
            'rating.required' => __('Choose a rating.'),
            'rating.integer' => __('Choose a valid rating.'),
            'rating.between' => __('Choose a rating between 1 and 5.'),
            'body.string' => __('Enter a valid review.'),
            'body.max' => __('The review may not exceed 1000 characters.'),
        ];
    }
}
