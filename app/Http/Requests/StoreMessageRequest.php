<?php

namespace App\Http\Requests;

use App\Models\Conversation;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        $conversation = $this->route('conversation');

        return $conversation instanceof Conversation
            && ($this->user()?->can('sendMessage', $conversation) ?? false);
    }

    protected function failedAuthorization(): void
    {
        abort(404);
    }

    protected function prepareForValidation(): void
    {
        $body = $this->input('body');

        if (is_string($body)) {
            $trimmedBody = trim($body);

            $this->merge(['body' => $trimmedBody === '' ? null : $trimmedBody]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'body' => ['nullable', 'string', 'max:2000'],
            'attachment' => ['nullable', 'file', 'mimes:jpeg,png,webp', 'extensions:jpeg,jpg,png,webp', 'max:5120'],
        ];
    }

    /**
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                if ($this->input('body') === null && ! $this->hasFile('attachment')) {
                    $validator->errors()->add('body', __('Write a message or attach an image.'));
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
            'body.max' => __('The message is too long.'),
            'attachment.mimes' => __('Each image must be a JPEG, PNG, or WebP file.'),
            'attachment.extensions' => __('Each image must be a JPEG, PNG, or WebP file.'),
            'attachment.max' => __('Each image must be 5 MB or smaller.'),
        ];
    }
}
