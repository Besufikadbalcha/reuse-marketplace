<?php

namespace App\Http\Requests;

use App\Models\Product;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreOfferRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $product = $this->route('product');

        return $user instanceof User
            && $product instanceof Product
            && ! $product->isOwnedBy($user);
    }

    protected function failedAuthorization(): void
    {
        abort(403, __('You cannot make an offer on your own listing.'));
    }

    protected function prepareForValidation(): void
    {
        $message = $this->input('message');

        if (is_string($message)) {
            $this->merge(['message' => trim($message)]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $product = $this->route('product');

        return [
            'amount' => [
                'required',
                'numeric',
                'decimal:0,2',
                'min:0.01',
                'max:1000000',
                function (string $attribute, mixed $value, Closure $fail) use ($product): void {
                    if (! $product instanceof Product || $this->amountMinor() >= (int) $product->price_minor) {
                        $fail(__('Your offer must be lower than the listed price.'));
                    }
                },
            ],
            'message' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function amountMinor(): int
    {
        return (int) round(((float) $this->input('amount')) * 100);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amount.required' => __('Enter your offer amount.'),
            'amount.numeric' => __('Enter a valid offer amount.'),
            'amount.decimal' => __('Enter an amount with at most two decimal places.'),
            'amount.min' => __('Your offer must be more than zero.'),
            'amount.max' => __('The offer is too high.'),
            'message.max' => __('The message may not exceed 1000 characters.'),
        ];
    }
}
