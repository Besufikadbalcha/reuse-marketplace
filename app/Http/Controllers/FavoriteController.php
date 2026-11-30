<?php

namespace App\Http\Controllers;

use App\Models\Favorite;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FavoriteController extends Controller
{
    public function index(Request $request): View
    {
        $favorites = Favorite::query()
            ->forUser($request->user())
            ->with([
                'product.category',
                'product.seller',
                'product.images' => fn (HasMany $query) => $query->orderBy('sort_order'),
            ])
            ->latest('product_favorites.created_at')
            ->orderByDesc('product_favorites.id')
            ->paginate(12);

        $favoriteProductIds = $favorites->getCollection()
            ->pluck('product_id')
            ->map(fn (mixed $productId): int => (int) $productId)
            ->all();

        $trustBadgesBySellerId = User::trustBadgesForSellers(
            $favorites->getCollection()
                ->pluck('product.seller')
                ->filter()
                ->unique('id')
                ->values(),
        );

        return view('favorites.index', [
            'favorites' => $favorites,
            'favoriteProductIds' => $favoriteProductIds,
            'trustBadgesBySellerId' => $trustBadgesBySellerId,
        ]);
    }

    public function store(Request $request, Product $product): RedirectResponse
    {
        abort_unless(Product::query()->whereKey($product->id)->availableForPurchase()->exists(), 404);
        abort_if($product->isOwnedBy($request->user()), 404);

        Favorite::query()->firstOrCreate([
            'user_id' => $request->user()->id,
            'product_id' => $product->id,
        ]);

        return back(303)
            ->with('status', __('Added to favorites.'))
            ->with('status_key', 'favorite_added');
    }

    public function destroy(Request $request, Product $product): RedirectResponse
    {
        Favorite::query()
            ->where('user_id', $request->user()->id)
            ->where('product_id', $product->id)
            ->delete();

        return back(303)
            ->with('status', __('Removed from favorites.'))
            ->with('status_key', 'favorite_removed');
    }
}
