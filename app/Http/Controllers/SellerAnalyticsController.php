<?php

namespace App\Http\Controllers;

use App\Http\Requests\SellerAnalyticsRequest;
use App\Models\Favorite;
use App\Models\Message;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductPromotion;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class SellerAnalyticsController extends Controller
{
    public function index(SellerAnalyticsRequest $request): View
    {
        $seller = $request->user();
        $dateRange = $this->dateRange($request);

        return view('seller.analytics.index', [
            'periods' => SellerAnalyticsRequest::PERIODS,
            'period' => $request->string('period')->toString(),
            'dateRange' => $dateRange,
            'sales' => $this->salesSummary($seller, $dateRange['from'], $dateRange['to']),
            'listings' => $this->listingSummary($seller, $dateRange['from'], $dateRange['to']),
            'favoriteProducts' => $this->favoriteProducts($seller, $dateRange['from'], $dateRange['to']),
            'messageProducts' => $this->messageProducts($seller, $dateRange['from'], $dateRange['to']),
            'promotions' => $this->promotionSummary($seller, $dateRange['from'], $dateRange['to']),
        ]);
    }

    /**
     * @return array{period: string, label: string, from: ?Carbon, to: ?Carbon}
     */
    private function dateRange(SellerAnalyticsRequest $request): array
    {
        $period = $request->string('period')->toString();

        if ($period === SellerAnalyticsRequest::PERIOD_ALL_TIME) {
            return [
                'period' => $period,
                'label' => __('All time'),
                'from' => null,
                'to' => null,
            ];
        }

        if ($period === SellerAnalyticsRequest::PERIOD_CUSTOM) {
            $from = Carbon::createFromFormat('!Y-m-d', (string) $request->input('from'))->startOfDay();
            $to = Carbon::createFromFormat('!Y-m-d', (string) $request->input('to'))->endOfDay();

            return [
                'period' => $period,
                'label' => Product::formatDate($from).' - '.Product::formatDate($to),
                'from' => $from,
                'to' => $to,
            ];
        }

        $days = (int) $period;

        return [
            'period' => $period,
            'label' => SellerAnalyticsRequest::PERIODS[$period],
            'from' => now()->subDays($days - 1)->startOfDay(),
            'to' => now()->endOfDay(),
        ];
    }

    /**
     * @return array{completedOrders: int, completedSales: int, pendingOrders: int, cancelledOrders: int, completedSalesValue: string, averageCompletedSaleValue: string}
     */
    private function salesSummary(User $seller, ?Carbon $from, ?Carbon $to): array
    {
        $summary = OrderItem::query()
            ->join('products', 'products.id', '=', 'order_items.product_id')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('products.seller_id', $seller->id)
            ->when($from !== null, fn (Builder $query): Builder => $query->whereBetween('orders.created_at', [$from, $to]))
            ->selectRaw(
                'COUNT(DISTINCT CASE WHEN orders.status = ? THEN orders.id END) as completed_orders, '
                .'COUNT(DISTINCT CASE WHEN orders.status IN (?, ?) THEN orders.id END) as pending_orders, '
                .'COUNT(DISTINCT CASE WHEN orders.status = ? THEN orders.id END) as cancelled_orders, '
                .'SUM(CASE WHEN order_items.fulfillment_status = ? AND orders.status != ? THEN 1 ELSE 0 END) as completed_sales, '
                .'COALESCE(SUM(CASE WHEN order_items.fulfillment_status = ? AND orders.status != ? THEN order_items.price_minor * order_items.quantity ELSE 0 END), 0) as completed_sales_value_minor',
                [
                    Order::STATUS_COMPLETED,
                    Order::STATUS_PENDING,
                    Order::STATUS_CONFIRMED,
                    Order::STATUS_CANCELLED,
                    OrderItem::FULFILLMENT_COMPLETED,
                    Order::STATUS_CANCELLED,
                    OrderItem::FULFILLMENT_COMPLETED,
                    Order::STATUS_CANCELLED,
                ],
            )
            ->toBase()
            ->first();

        $completedSales = (int) $summary->completed_sales;
        $completedSalesValueMinor = (int) $summary->completed_sales_value_minor;
        $averageCompletedSaleValueMinor = $completedSales > 0
            ? (int) round($completedSalesValueMinor / $completedSales)
            : 0;

        return [
            'completedOrders' => (int) $summary->completed_orders,
            'completedSales' => $completedSales,
            'pendingOrders' => (int) $summary->pending_orders,
            'cancelledOrders' => (int) $summary->cancelled_orders,
            'completedSalesValue' => Product::formatMoney($completedSalesValueMinor),
            'averageCompletedSaleValue' => Product::formatMoney($averageCompletedSaleValueMinor),
        ];
    }

    /**
     * @return array{active: int, pending: int, archived: int}
     */
    private function listingSummary(User $seller, ?Carbon $from, ?Carbon $to): array
    {
        $active = $seller->products()
            ->availableForPurchase()
            ->when($from !== null, fn (Builder $query): Builder => $query->whereBetween('products.created_at', [$from, $to]))
            ->count();

        $pending = $seller->products()
            ->pending()
            ->notArchived()
            ->when($from !== null, fn (Builder $query): Builder => $query->whereBetween('products.created_at', [$from, $to]))
            ->count();

        $archived = $seller->products()
            ->where(function (Builder $query): void {
                $query->whereNotNull('products.archived_at')
                    ->orWhereNotNull('products.seller_archived_at');
            })
            ->when($from !== null, fn (Builder $query): Builder => $query->where(function (Builder $query) use ($from, $to): void {
                $query->whereBetween('products.archived_at', [$from, $to])
                    ->orWhereBetween('products.seller_archived_at', [$from, $to]);
            }))
            ->count();

        return [
            'active' => (int) $active,
            'pending' => (int) $pending,
            'archived' => (int) $archived,
        ];
    }

    /**
     * @return Collection<int, array{id: int, title: string, count: int}>
     */
    private function favoriteProducts(User $seller, ?Carbon $from, ?Carbon $to): Collection
    {
        return Favorite::query()
            ->join('products', 'products.id', '=', 'product_favorites.product_id')
            ->where('products.seller_id', $seller->id)
            ->when($from !== null, fn (Builder $query): Builder => $query->whereBetween('product_favorites.created_at', [$from, $to]))
            ->select('products.id as product_id', 'products.title')
            ->selectRaw('COUNT(*) as favorites_count')
            ->groupBy('products.id', 'products.title')
            ->orderByDesc('favorites_count')
            ->orderBy('products.id')
            ->limit(5)
            ->get()
            ->map(fn (Favorite $favorite): array => [
                'id' => (int) $favorite->product_id,
                'title' => (string) $favorite->title,
                'count' => (int) $favorite->favorites_count,
            ]);
    }

    /**
     * @return Collection<int, array{id: int, title: string, count: int}>
     */
    private function messageProducts(User $seller, ?Carbon $from, ?Carbon $to): Collection
    {
        return Message::query()
            ->join('conversations', 'conversations.id', '=', 'messages.conversation_id')
            ->join('products', 'products.id', '=', 'conversations.product_id')
            ->where('conversations.seller_id', $seller->id)
            ->where('products.seller_id', $seller->id)
            ->when($from !== null, fn (Builder $query): Builder => $query->whereBetween('messages.created_at', [$from, $to]))
            ->select('products.id as product_id', 'products.title')
            ->selectRaw('COUNT(*) as messages_count')
            ->groupBy('products.id', 'products.title')
            ->orderByDesc('messages_count')
            ->orderBy('products.id')
            ->limit(5)
            ->get()
            ->map(fn (Message $message): array => [
                'id' => (int) $message->product_id,
                'title' => (string) $message->title,
                'count' => (int) $message->messages_count,
            ]);
    }

    /**
     * @return array{active: int, expired: int, packages: Collection<int, array{code: string, count: int}>, products: Collection<int, array{id: int, title: string, promotions: int, completedSalesValue: string}>}
     */
    private function promotionSummary(User $seller, ?Carbon $from, ?Carbon $to): array
    {
        $promotionsQuery = function () use ($seller, $from, $to): Builder {
            return ProductPromotion::query()
                ->where('product_promotions.seller_id', $seller->id)
                ->when(
                    $from !== null,
                    fn (Builder $query): Builder => $query->whereBetween('product_promotions.created_at', [$from, $to]),
                );
        };

        $active = $promotionsQuery()->currentlyActive()->count();

        $expired = $promotionsQuery()
            ->where('product_promotions.status', ProductPromotion::STATUS_EXPIRED)
            ->count();

        $packages = $promotionsQuery()
            ->select('product_promotions.package_code_snapshot')
            ->selectRaw('COUNT(*) as promotions_count')
            ->groupBy('product_promotions.package_code_snapshot')
            ->orderByDesc('promotions_count')
            ->orderBy('product_promotions.package_code_snapshot')
            ->get()
            ->map(fn (ProductPromotion $promotion): array => [
                'code' => (string) $promotion->package_code_snapshot,
                'count' => (int) $promotion->promotions_count,
            ]);

        $promotedProducts = $promotionsQuery()
            ->join('products', 'products.id', '=', 'product_promotions.product_id')
            ->select('products.id as product_id', 'products.title')
            ->selectRaw('COUNT(*) as promotions_count')
            ->groupBy('products.id', 'products.title')
            ->orderByDesc('promotions_count')
            ->orderBy('products.id')
            ->limit(5)
            ->get();

        $revenueByProduct = OrderItem::query()
            ->join('products', 'products.id', '=', 'order_items.product_id')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('products.seller_id', $seller->id)
            ->whereIn('order_items.product_id', $promotedProducts->pluck('product_id')->all())
            ->where('order_items.fulfillment_status', OrderItem::FULFILLMENT_COMPLETED)
            ->where('orders.status', '!=', Order::STATUS_CANCELLED)
            ->when($from !== null, fn (Builder $query): Builder => $query->whereBetween('orders.created_at', [$from, $to]))
            ->select('order_items.product_id')
            ->selectRaw('SUM(order_items.price_minor * order_items.quantity) as completed_sales_value_minor')
            ->groupBy('order_items.product_id')
            ->get()
            ->keyBy(fn (OrderItem $item): int => (int) $item->product_id);

        return [
            'active' => (int) $active,
            'expired' => (int) $expired,
            'packages' => $packages,
            'products' => $promotedProducts->map(fn (ProductPromotion $promotion): array => [
                'id' => (int) $promotion->product_id,
                'title' => (string) $promotion->title,
                'promotions' => (int) $promotion->promotions_count,
                'completedSalesValue' => Product::formatMoney(
                    (int) ($revenueByProduct->get((int) $promotion->product_id)?->completed_sales_value_minor ?? 0),
                ),
            ]),
        ];
    }
}
