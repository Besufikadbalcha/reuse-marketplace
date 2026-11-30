<?php

namespace App\Http\Requests;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;

class StoreConversationRequest extends FormRequest
{
    private ?Order $linkedOrder = null;

    private bool $orderWasResolved = false;

    public function authorize(): bool
    {
        $user = $this->user();
        $product = $this->product();

        if (! $user instanceof User || $product === null || (int) $product->seller_id === (int) $user->id) {
            return false;
        }

        if ($this->linkedOrder() !== null) {
            return true;
        }

        return Product::query()->availableForPurchase()->whereKey($product->id)->exists();
    }

    protected function failedAuthorization(): void
    {
        abort(403, __('You cannot message the seller about this item.'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'order_id' => ['nullable', 'integer'],
        ];
    }

    public function product(): ?Product
    {
        $product = $this->route('product');

        return $product instanceof Product ? $product : null;
    }

    public function linkedOrder(): ?Order
    {
        if ($this->orderWasResolved) {
            return $this->linkedOrder;
        }

        $this->orderWasResolved = true;

        $user = $this->user();
        $product = $this->product();
        $orderId = $this->input('order_id');

        if (! $user instanceof User || $product === null || ! is_numeric($orderId)) {
            return null;
        }

        $this->linkedOrder = Order::query()
            ->whereKey((int) $orderId)
            ->where('buyer_id', $user->id)
            ->whereHas('items', fn (Builder $query): Builder => $query->where('product_id', $product->id))
            ->first();

        return $this->linkedOrder;
    }
}
