<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemStatusHistory;
use App\Models\Product;
use App\Models\ProductPromotion;
use App\Models\PromotionPaymentSubmission;
use App\Models\Report;
use App\Models\SellerArchiveEvent;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AdminDashboardController extends Controller
{
    private const RECENT_ACTIVITY_LIMIT = 8;

    public function index(): View
    {
        return view('admin.dashboard.index', [
            'metrics' => $this->metrics(),
            'recentActivity' => $this->recentActivity(),
        ]);
    }

    private function metrics(): array
    {
        $nonCancelledOrders = (int) Order::query()
            ->where('status', '!=', Order::STATUS_CANCELLED)
            ->count();
        $completedOrders = (int) Order::query()
            ->where('status', Order::STATUS_COMPLETED)
            ->count();

        $approvedPromotionIds = PromotionPaymentSubmission::query()
            ->approved()
            ->whereNotNull('approved_promotion_id')
            ->select('approved_promotion_id')
            ->distinct();
        $promotionRevenueMinor = (int) ProductPromotion::query()
            ->where('funding_type', ProductPromotion::FUNDING_PAYMENT)
            ->whereIn('id', $approvedPromotionIds)
            ->sum('price_minor_snapshot');

        return [
            'users' => [
                'total' => (int) User::query()->count(),
            ],
            'sellers' => [
                'active' => (int) User::query()
                    ->where('is_admin', false)
                    ->whereNull('archived_at')
                    ->count(),
            ],
            'listings' => [
                'approved' => (int) Product::query()->notArchived()->approved()->count(),
                'pending' => (int) Product::query()->notArchived()->pending()->count(),
                'archived' => (int) Product::query()
                    ->where(fn (Builder $query): Builder => $query
                        ->whereNotNull('archived_at')
                        ->orWhereNotNull('seller_archived_at'))
                    ->count(),
            ],
            'orders' => [
                'total' => (int) Order::query()->count(),
                'completed' => $completedOrders,
                'completionRate' => $this->formatRate($completedOrders, $nonCancelledOrders),
            ],
            'promotions' => [
                'active' => (int) ProductPromotion::query()->currentlyActive()->count(),
                'pending' => (int) ProductPromotion::query()
                    ->awaitingPayment()
                    ->whereHas('paymentSubmissions', fn (Builder $query): Builder => $query->pending())
                    ->count(),
                'revenue' => Product::formatMoney($promotionRevenueMinor),
            ],
            'reports' => [
                'openProducts' => (int) DB::table('product_reports')
                    ->where('status', Report::STATUS_OPEN)
                    ->whereNotNull('product_id')
                    ->count(),
            ],
            'disputes' => [
                'unresolved' => (int) OrderItem::query()
                    ->whereNotNull('buyer_disputed_at')
                    ->whereNull('dispute_resolved_at')
                    ->count(),
            ],
        ];
    }

    private function formatRate(int $completed, int $total): string
    {
        if ($total === 0) {
            return '0%';
        }

        $percentage = round(($completed / $total) * 100, 1);

        return rtrim(rtrim(number_format($percentage, 1, '.', ''), '0'), '.').'%';
    }

    private function recentActivity(): array
    {
        $activities = array_merge(
            $this->sellerArchiveActivity(),
            $this->orderStatusActivity(),
            $this->reportReviewActivity(),
            $this->paymentReviewActivity(),
        );

        usort($activities, function (array $left, array $right): int {
            $comparison = $right['occurredAt']->getTimestamp() <=> $left['occurredAt']->getTimestamp();

            return $comparison !== 0 ? $comparison : $right['id'] <=> $left['id'];
        });

        return array_slice($activities, 0, self::RECENT_ACTIVITY_LIMIT);
    }

    private function sellerArchiveActivity(): array
    {
        return SellerArchiveEvent::query()
            ->with(['seller:id,name', 'actor:id,name'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::RECENT_ACTIVITY_LIMIT)
            ->get()
            ->map(function (SellerArchiveEvent $event): array {
                $wasArchived = $event->action === SellerArchiveEvent::ACTION_ARCHIVE;

                return [
                    'id' => (int) $event->id,
                    'label' => __($wasArchived ? 'Seller archived' : 'Seller restored'),
                    'descriptionKey' => $wasArchived ? ':name was archived.' : ':name was restored.',
                    'descriptionParams' => ['name' => $event->seller?->name ?? '—'],
                    'url' => route('admin.sellers.show', $event->seller_id),
                    'occurredAt' => $event->created_at,
                ];
            })
            ->all();
    }

    private function orderStatusActivity(): array
    {
        return OrderItemStatusHistory::query()
            ->with([
                'actor:id,name',
                'order:id',
                'orderItem:id,product_id,product_title',
                'orderItem.product:id,title',
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::RECENT_ACTIVITY_LIMIT)
            ->get()
            ->map(function (OrderItemStatusHistory $history): array {
                $fromStatus = ucfirst(str_replace('_', ' ', (string) $history->from_status));
                $toStatus = ucfirst(str_replace('_', ' ', (string) $history->to_status));

                return [
                    'id' => (int) $history->id,
                    'label' => __('Order status changed'),
                    'descriptionKey' => 'An order item changed from :from to :to.',
                    'descriptionParams' => ['from' => $fromStatus, 'to' => $toStatus],
                    'url' => route('admin.orders.show', $history->order_id),
                    'occurredAt' => $history->created_at,
                ];
            })
            ->all();
    }

    private function reportReviewActivity(): array
    {
        return DB::table('product_reports')
            ->leftJoin('products', 'products.id', '=', 'product_reports.product_id')
            ->leftJoin('users', 'users.id', '=', 'product_reports.reported_user_id')
            ->whereNotNull('product_reports.reviewed_at')
            ->select([
                'product_reports.id as report_id',
                'product_reports.reviewed_at as reviewed_at',
                'products.title as product_title',
                'users.name as reported_user_name',
            ])
            ->orderByDesc('product_reports.reviewed_at')
            ->orderByDesc('product_reports.id')
            ->limit(self::RECENT_ACTIVITY_LIMIT)
            ->get()
            ->map(fn (object $report): array => [
                'id' => (int) $report->report_id,
                'label' => __('Report reviewed'),
                'descriptionKey' => 'A report for :target was reviewed.',
                'descriptionParams' => [
                    'target' => $report->product_title ?? $report->reported_user_name ?? '—',
                ],
                'url' => route('admin.reports.show', $report->report_id),
                'occurredAt' => Carbon::parse($report->reviewed_at),
            ])
            ->all();
    }

    private function paymentReviewActivity(): array
    {
        return PromotionPaymentSubmission::query()
            ->whereIn('status', [
                PromotionPaymentSubmission::STATUS_APPROVED,
                PromotionPaymentSubmission::STATUS_REJECTED,
            ])
            ->whereNotNull('reviewed_at')
            ->with([
                'promotion:id,product_id,price_minor_snapshot',
                'promotion.product:id,title',
            ])
            ->orderByDesc('reviewed_at')
            ->orderByDesc('id')
            ->limit(self::RECENT_ACTIVITY_LIMIT)
            ->get()
            ->map(function (PromotionPaymentSubmission $submission): array {
                $wasApproved = $submission->status === PromotionPaymentSubmission::STATUS_APPROVED;

                return [
                    'id' => (int) $submission->id,
                    'label' => __($wasApproved ? 'Payment approved' : 'Payment rejected'),
                    'descriptionKey' => $wasApproved
                        ? 'A promotion payment of :amount was approved.'
                        : 'A promotion payment of :amount was rejected.',
                    'descriptionParams' => [
                        'amount' => Product::formatMoney((int) ($submission->promotion?->price_minor_snapshot ?? 0)),
                    ],
                    'url' => route('admin.promotions.show', $submission->promotion_id),
                    'occurredAt' => $submission->reviewed_at,
                ];
            })
            ->all();
    }
}
