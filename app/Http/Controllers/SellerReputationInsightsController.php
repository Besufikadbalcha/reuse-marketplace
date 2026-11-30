<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\SellerReview;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class SellerReputationInsightsController extends Controller
{
    private const TREND_MONTHS = 6;

    private const RECENT_FEEDBACK_LIMIT = 5;

    public function index(Request $request): View
    {
        $seller = $request->user();
        $reviewRows = $this->verifiedReviewRows($seller);
        $summary = $this->ratingSummary($reviewRows);
        $trend = $this->monthlyTrend($reviewRows);
        $verifiedCount = $seller->verifiedCompletedTradesCount();
        $recentFeedback = $this->recentFeedback($seller);

        return view('seller.reputation.index', [
            'summary' => [
                ...$summary,
                'verifiedCount' => $verifiedCount,
                'hasActivity' => $verifiedCount > 0 || $summary['reviewCount'] > 0,
            ],
            'trend' => $trend,
            'recentFeedback' => $recentFeedback,
            'badgeProgress' => User::badgeProgress($verifiedCount, $summary['reviewCount'], $summary['average']),
            'insights' => $this->improvementInsights($verifiedCount, $summary, $trend),
        ]);
    }

    /**
     * @return Collection<int, object>
     */
    private function verifiedReviewRows(User $seller): Collection
    {
        return SellerReview::query()
            ->verifiedForSeller($seller)
            ->selectRaw(
                "strftime('%Y-%m', seller_reviews.created_at) as review_month, "
                .'seller_reviews.rating as rating, '
                .'count(*) as reviews_count',
            )
            ->groupBy('review_month', 'seller_reviews.rating')
            ->get();
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return array{average: float, reviewCount: int, breakdown: array<int, int>}
     */
    private function ratingSummary(Collection $rows): array
    {
        $breakdown = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];
        $reviewCount = 0;
        $ratingTotal = 0;

        foreach ($rows as $row) {
            $count = (int) $row->reviews_count;
            $rating = (int) $row->rating;
            $reviewCount += $count;
            $ratingTotal += $rating * $count;

            if (array_key_exists($rating, $breakdown)) {
                $breakdown[$rating] += $count;
            }
        }

        return [
            'average' => $reviewCount > 0 ? $ratingTotal / $reviewCount : 0.0,
            'reviewCount' => $reviewCount,
            'breakdown' => $breakdown,
        ];
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return Collection<int, array{key: string, label: string, reviews: int, average: ?float}>
     */
    private function monthlyTrend(Collection $rows): Collection
    {
        $grouped = $rows->groupBy(fn (object $row): string => (string) $row->review_month);

        return collect(range(0, self::TREND_MONTHS - 1))
            ->map(fn (int $offset): Carbon => now()->startOfMonth()->subMonths(self::TREND_MONTHS - 1 - $offset))
            ->map(function (Carbon $month) use ($grouped): array {
                $key = $month->format('Y-m');
                $monthRows = $grouped->get($key, collect());
                $reviews = (int) $monthRows->sum(fn (object $row): int => (int) $row->reviews_count);
                $ratingTotal = (int) $monthRows->sum(
                    fn (object $row): int => (int) $row->rating * (int) $row->reviews_count,
                );

                return [
                    'key' => $key,
                    'label' => $this->monthLabel($month),
                    'reviews' => $reviews,
                    'average' => $reviews > 0 ? $ratingTotal / $reviews : null,
                ];
            });
    }

    private function monthLabel(Carbon $month): string
    {
        $months = config(
            'app.locale_formats.'.app()->getLocale().'.months',
            config('app.locale_formats.en.months'),
        );

        return $months[$month->month - 1].' '.$month->year;
    }

    /**
     * @return Collection<int, array{rating: int, body: string, buyerName: string, date: string}>
     */
    private function recentFeedback(User $seller): Collection
    {
        return SellerReview::query()
            ->verifiedForSeller($seller)
            ->join('users as review_buyers', 'review_buyers.id', '=', 'seller_reviews.buyer_id')
            ->select(
                'seller_reviews.rating',
                'seller_reviews.body',
                'seller_reviews.created_at',
                'review_buyers.name as buyer_name',
            )
            ->orderByDesc('seller_reviews.created_at')
            ->orderByDesc('seller_reviews.id')
            ->limit(self::RECENT_FEEDBACK_LIMIT)
            ->get()
            ->map(fn (SellerReview $review): array => [
                'rating' => (int) $review->rating,
                'body' => (string) $review->body,
                'buyerName' => (string) $review->buyer_name,
                'date' => Product::formatDate($review->created_at),
            ]);
    }

    /**
     * @param  array{average: float, reviewCount: int, breakdown: array<int, int>}  $summary
     * @param  Collection<int, array{key: string, label: string, reviews: int, average: ?float}>  $trend
     * @return array<int, string>
     */
    private function improvementInsights(int $verifiedCount, array $summary, Collection $trend): array
    {
        if ($verifiedCount === 0 && $summary['reviewCount'] === 0) {
            return [
                __('No verified seller activity yet. Complete a verified cash handover and buyer confirmation to start building your reputation.'),
            ];
        }

        $insights = [];

        if ($summary['reviewCount'] === 0) {
            $insights[] = __('No verified-transaction reviews yet. Confirm handovers with buyers to build your reputation.');
        }

        $lowRatings = $summary['breakdown'][1] + $summary['breakdown'][2];

        if ($lowRatings > 0) {
            $insights[] = __(':count of :total verified-transaction reviews are 1 or 2 stars. Check listing accuracy and handover quality.', [
                'count' => $lowRatings,
                'total' => $summary['reviewCount'],
            ]);
        }

        if ($summary['reviewCount'] > 0 && $summary['average'] < 4.5) {
            $insights[] = __('Your verified-transaction average is :rating out of 5. Reach 4.5 to work toward the Trusted Seller badge.', [
                'rating' => number_format($summary['average'], 1),
            ]);
        }

        $recentMonths = $trend->take(-2)->values();

        if ($recentMonths->count() === 2
            && (int) $recentMonths[0]['reviews'] > 0
            && (int) $recentMonths[1]['reviews'] < (int) $recentMonths[0]['reviews']) {
            $insights[] = __('Verified-transaction reviews fell this month. Follow up on recent handovers and listing accuracy.');
        }

        if ($insights === []) {
            $insights[] = __('Your verified reputation is on track. Keep completing verified handovers and providing accurate listings.');
        }

        return $insights;
    }
}
