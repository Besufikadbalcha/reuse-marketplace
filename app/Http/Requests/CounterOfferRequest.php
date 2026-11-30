<?php

namespace App\Http\Requests;

use App\Models\Offer;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CounterOfferRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $offer = $this->route('offer');

        return $user instanceof User && $offer instanceof Offer && $offer->isParticipant($user);
    }

    protected function failedAuthorization(): void
    {
        abort(403, __('You cannot counter this offer.'));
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
        $offer = $this->route('offer');
        $user = $this->user();

        return [
            'amount' => [
                'required',
                'numeric',
                'decimal:0,2',
                'min:0.01',
                'max:1000000',
                function (string $attribute, mixed $value, Closure $fail) use ($offer, $user): void {
                    if (! $offer instanceof Offer || ! $user instanceof User) {
                        $fail(__('Enter a valid offer amount.'));

                        return;
                    }

                    $product = $offer->product;

                    if ($product === null) {
                        $fail(__('Enter a valid offer amount.'));

                        return;
                    }

                    $isSeller = (int) $user->id === (int) $offer->seller_id;

                    if ($isSeller) {
                        if ($this->amountMinor() > (int) $product->price_minor) {
                            $fail(__('Your counter cannot exceed the listed price.'));

                            return;
                        }

                        if ($this->amountMinor() <= (int) $offer->amount_minor) {
                            $fail(__("Your counter must be higher than the buyer's offer."));
                        }

                        return;
                    }

                    if ($this->amountMinor() >= (int) $product->price_minor) {
                        $fail(__('Your counter must be lower than the listed price.'));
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
            'amount.required' => __('Enter your counter amount.'),
            'amount.numeric' => __('Enter a valid offer amount.'),
            'amount.decimal' => __('Enter an amount with at most two decimal places.'),
            'amount.min' => __('Your counter must be more than zero.'),
            'amount.max' => __('The offer is too high.'),
            'message.max' => __('The message may not exceed 1000 characters.'),
        ];
    }
}
