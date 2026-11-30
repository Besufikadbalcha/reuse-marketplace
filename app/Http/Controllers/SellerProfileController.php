<?php

namespace App\Http\Controllers;

use App\Models\Favorite;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SellerProfileController extends Controller
{
    public function show(Request $request, User $seller): View
    {
        abort_if($seller->isAdmin() || $seller->isArchived(), 404);

        $listings = $seller->products()
            ->availableForPurchase()
            ->with([
                'category',
                'seller',
                'images' => fn (HasMany $query) => $query->orderBy('sort_order'),
            ])
            ->latest()
            ->orderByDesc('id')
            ->get();

        $user = $request->user();
        $favoriteProductIds = $user === null
            ? []
            : Favorite::query()
                ->where('user_id', $user->id)
                ->pluck('product_id')
                ->map(fn (mixed $productId): int => (int) $productId)
                ->all();

        $badgeSellers = $listings->pluck('seller')
            ->push($seller)
            ->filter()
            ->unique('id')
            ->values();
        $trustBadgesBySellerId = User::trustBadgesForSellers($badgeSellers);

        $reviews = $seller->sellerReviews()
            ->with('buyer:id,name')
            ->latest()
            ->orderByDesc('id')
            ->limit(10)
            ->get(['id', 'buyer_id', 'rating', 'body', 'created_at']);

        return view('sellers.show', [
            'seller' => $seller,
            'listings' => $listings,
            'completedTradesCount' => $seller->completedTradesCount(),
            'activeApprovedListingsCount' => $seller->activeApprovedListingsCount(),
            'publicCityRegion' => $seller->publicCityRegion(),
            'profileImageUrl' => $seller->profileImageUrl(),
            'averageRating' => $seller->averageSellerRating(),
            'reviewCount' => $seller->sellerReviewsCount(),
            'reviews' => $reviews,
            'sellerTrustBadges' => $trustBadgesBySellerId[$seller->id] ?? [],
            'trustBadgesBySellerId' => $trustBadgesBySellerId,
            'favoriteProductIds' => $favoriteProductIds,
        ]);
    }
}
