<?php

namespace App\Http\Requests;

use App\Models\SellerVerification;
use App\Models\SellerVerificationDocument;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SubmitSellerVerificationRequest extends FormRequest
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
            'document_types' => ['required', 'array', 'min:1', 'max:'.SellerVerificationDocument::MAX_PER_SUBMISSION],
            'document_types.*' => ['required', 'string', Rule::in(SellerVerificationDocument::TYPES)],
            'documents' => ['required', 'array', 'min:1', 'max:'.SellerVerificationDocument::MAX_PER_SUBMISSION],
            'documents.*' => ['required', 'file', 'mimes:pdf,jpeg,jpg,png,webp', 'extensions:pdf,jpeg,jpg,png,webp', 'max:5120'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $user = $this->user();

                if ($user === null || $validator->errors()->isNotEmpty()) {
                    return;
                }

                if ($user->businessStorefront === null) {
                    $validator->errors()->add('storefront', __('Create your business storefront before submitting verification.'));

                    return;
                }

                $verification = $user->sellerVerification;
                $status = $verification?->status ?? SellerVerification::STATUS_UNVERIFIED;

                if (! in_array($status, SellerVerification::SUBMITTABLE_STATUSES, true)) {
                    $message = match ($status) {
                        SellerVerification::STATUS_PENDING => __('Your verification application is already pending review.'),
                        SellerVerification::STATUS_VERIFIED => __('Your business is already verified.'),
                        SellerVerification::STATUS_SUSPENDED => __('Your verification is suspended. Please contact support.'),
                        default => __('This verification application cannot be submitted right now.'),
                    };

                    $validator->errors()->add('verification', $message);
                }

                $types = $this->input('document_types', []);
                $files = $this->file('documents', []);

                if (is_array($types) && is_array($files) && count($types) !== count($files)) {
                    $validator->errors()->add('documents', __('Each uploaded document must have a document type.'));
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'document_types.required' => __('Select a document type for each file.'),
            'document_types.*.in' => __('Select a valid document type.'),
            'documents.required' => __('Upload at least one verification document.'),
            'documents.min' => __('Upload at least one verification document.'),
            'documents.max' => __('You may upload up to 5 documents per submission.'),
            'documents.*.mimes' => __('Documents must be PDF, JPEG, JPG, PNG, or WebP files.'),
            'documents.*.extensions' => __('Documents must be PDF, JPEG, JPG, PNG, or WebP files.'),
            'documents.*.max' => __('Each document must be 5 MB or smaller.'),
        ];
    }
}
