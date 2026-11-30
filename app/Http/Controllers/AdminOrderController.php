<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemStatusHistory;
use App\Notifications\OrderDisputeResolvedNotification;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminOrderController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->query('status');
        $fulfillment = $request->query('fulfillment');
        $disputed = $request->query('disputed');

        $orders = Order::query()
            ->with(['buyer', 'items.product.seller'])
            ->when(in_array($status, [Order::STATUS_PENDING, Order::STATUS_CONFIRMED, Order::STATUS_COMPLETED, Order::STATUS_CANCELLED], true), fn (Builder $q) => $q->where('status', $status))
            ->when(in_array($fulfillment, [Order::FULFILLMENT_PICKUP, Order::FULFILLMENT_CASH_ON_DELIVERY], true), fn (Builder $q) => $q->where('fulfillment_method', $fulfillment))
            ->when($disputed === '1', fn (Builder $q) => $q->whereHas('items', fn (Builder $i) => $i->where('fulfillment_status', OrderItem::FULFILLMENT_DISPUTED)->orWhereNotNull('buyer_disputed_at')))
            ->latest()
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('admin.orders.index', [
            'orders' => $orders,
            'status' => is_string($status) ? $status : '',
            'fulfillment' => is_string($fulfillment) ? $fulfillment : '',
            'disputed' => $disputed === '1',
        ]);
    }

    public function show(Order $order): View
    {
        $order->load(['buyer', 'items.product.seller', 'items.statusHistories.actor', 'items.disputeResolvedBy']);

        return view('admin.orders.show', ['order' => $order]);
    }

    public function resolveDispute(Request $request, Order $order, OrderItem $orderItem): RedirectResponse
    {
        $noteInput = $request->input('note');
        $request->merge(['note' => is_string($noteInput) ? trim($noteInput) : $noteInput]);

        $validated = $request->validate([
            'note' => ['required', 'string', 'max:1000'],
        ], [
            'note.required' => __('Please provide a resolution note.'),
            'note.string' => __('Please provide a valid resolution note.'),
            'note.max' => __('The resolution note may not exceed 1000 characters.'),
        ]);

        $admin = $request->user();
        $buyer = $order->buyer;
        $seller = $orderItem->product?->seller;

        DB::transaction(function () use ($order, $orderItem, $admin, $validated): void {
            $item = OrderItem::query()
                ->whereKey($orderItem->id)
                ->where('order_id', $order->id)
                ->whereHas('order', fn (Builder $query): Builder => $query->lockForUpdate())
                ->with('order')
                ->lockForUpdate()
                ->firstOrFail();

            abort_if($item->order?->status === Order::STATUS_CANCELLED, 409, __('Disputes on cancelled orders cannot be resolved.'));
            abort_unless($item->hasUnresolvedDispute(), 409, __('This dispute has already been resolved or is no longer open.'));

            $disputedAt = $item->buyer_disputed_at?->toIso8601String();
            $resolvedAt = now();
            $restoredStatus = $item->disputeResolutionStatus();

            $item->forceFill([
                'fulfillment_status' => $restoredStatus,
                'buyer_disputed_at' => null,
                'dispute_resolved_at' => $resolvedAt,
                'dispute_resolved_by' => $admin->id,
                'dispute_resolution_note' => $validated['note'],
            ])->save();

            OrderItemStatusHistory::create([
                'order_id' => $order->id,
                'order_item_id' => $item->id,
                'actor_id' => $admin->id,
                'actor_role' => 'admin',
                'from_status' => OrderItem::FULFILLMENT_DISPUTED,
                'to_status' => $restoredStatus,
                'note' => $validated['note'],
                'metadata' => [
                    'buyer_disputed_at' => $disputedAt,
                    'dispute_resolved_at' => $resolvedAt->toIso8601String(),
                    'dispute_resolved_by' => $admin->id,
                ],
            ]);

            $item->order->refreshAggregateStatus();
        }, attempts: 3);

        $buyer?->notify(new OrderDisputeResolvedNotification($order, $orderItem, 'buyer'));
        $seller?->notify(new OrderDisputeResolvedNotification($order, $orderItem, 'seller'));

        return redirect()->route('admin.orders.show', $order)
            ->with('status', __('Dispute resolved.'));
    }
}
