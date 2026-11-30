<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProductIndexRequest;
use App\Models\Category;
use App\Models\Favorite;
use App\Models\Location;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductPromotion;
use App\Models\PromotionPackage;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class ProductController extends Controller
{
    private const CONDITIONS = [
        Product::CONDITION_NEW => 'New',
        Product::CONDITION_LIKE_NEW => 'Like New',
        Product::CONDITION_GOOD => 'Good',
        Product::CONDITION_FAIR => 'Fair',
    ];

    private const HERO_PROMOTION_WEIGHTS = [
        PromotionPackage::PRIORITY_PREMIUM => 3,
        PromotionPackage::PRIORITY_STANDARD => 2,
        PromotionPackage::PRIORITY_BASIC => 1,
    ];

    public function index(ProductIndexRequest $request): View
    {
        return $this->catalog($request);
    }

    public function category(ProductIndexRequest $request, Category $category): View
    {
        abort_unless($category->is_active, 404);

        return $this->catalog($request, $category);
    }

    public function show(Request $request, string $slug): View
    {
        Offer::releaseExpiredHolds();

        $product = Product::query()
            ->publiclyVisible()
            ->with([
                'category',
                'location',
                'seller',
                'images' => fn (HasMany $query) => $query->orderBy('sort_order'),
            ])
            ->where('slug', $slug)
            ->firstOrFail();

        $recentlyViewedIds = collect($request->session()->get('recently_viewed_products', []))
            ->filter(fn (mixed $id): bool => is_numeric($id))
            ->map(fn (mixed $id): int => (int) $id)
            ->reject(fn (int $id): bool => $id === (int) $product->id)
            ->prepend((int) $product->id)
            ->slice(0, 12)
            ->values()
            ->all();

        $request->session()->put('recently_viewed_products', $recentlyViewedIds);

        $recentlyViewedProductIds = array_values(array_diff($recentlyViewedIds, [(int) $product->id]));
        $recentlyViewedPositions = array_flip($recentlyViewedProductIds);

        $recentlyViewed = Product::query()
            ->whereKey($recentlyViewedProductIds)
            ->availableForPurchase()
            ->with([
                'category',
                'seller',
                'images' => fn (HasMany $query) => $query->orderBy('sort_order'),
            ])
            ->get()
            ->sortBy(fn (Product $viewedProduct): int => $recentlyViewedPositions[(int) $viewedProduct->id] ?? PHP_INT_MAX)
            ->values();

        $similarProducts = Product::query()
            ->availableForPurchase()
            ->whereKeyNot($product->id)
            ->where('category_id', $product->category_id)
            ->with([
                'category',
                'seller',
                'images' => fn (HasMany $query) => $query->orderBy('sort_order'),
            ])
            ->orderByRaw('CASE WHEN condition = ? THEN 0 WHEN condition = ? THEN 1 WHEN condition = ? THEN 2 WHEN condition = ? THEN 3 ELSE 4 END', [
                Product::CONDITION_NEW,
                Product::CONDITION_LIKE_NEW,
                Product::CONDITION_GOOD,
                Product::CONDITION_FAIR,
            ])
            ->orderByRaw('ABS(price_minor - ?)', [$product->price_minor])
            ->orderBy('id')
            ->limit(4)
            ->get();

        $isOwnProduct = $product->isOwnedBy($request->user());
        $user = $request->user();
        $productIsAvailable = Product::query()->availableForPurchase()->whereKey($product->id)->exists();
        $activeOffer = null;

        if ($user !== null && ! $isOwnProduct) {
            $activeOffer = Offer::query()
                ->where('buyer_id', $user->id)
                ->where('product_id', $product->id)
                ->where(function (Builder $query): void {
                    $query->whereIn('status', [Offer::STATUS_PENDING, Offer::STATUS_AWAITING_BUYER])
                        ->orWhere(function (Builder $query): void {
                            $query->where('status', Offer::STATUS_ACCEPTED)
                                ->whereNull('accepted_order_id');
                        });
                })
                ->with('product')
                ->latest()
                ->orderByDesc('id')
                ->first();
        }

        $canCheckoutOffer = $activeOffer !== null
            && $user !== null
            && $activeOffer->isCheckoutReadyFor($user)
            && $product->reservation_token === $activeOffer->checkout_hold_token;
        $canPurchase = ! $isOwnProduct && $productIsAvailable;
        $canOffer = $user !== null && ! $isOwnProduct && $activeOffer === null && $productIsAvailable;
        $messageSellerOrder = $this->messageSellerOrder($product, $user);
        $isFavorite = $user !== null && Favorite::query()
            ->where('user_id', $user->id)
            ->where('product_id', $product->id)
            ->exists();
        $favoriteProductIds = $user === null
            ? []
            : Favorite::query()
                ->where('user_id', $user->id)
                ->pluck('product_id')
                ->map(fn (mixed $productId): int => (int) $productId)
                ->all();

        $badgeSellers = collect([$product->seller])
            ->merge($similarProducts->pluck('seller'))
            ->merge($recentlyViewed->pluck('seller'))
            ->filter()
            ->unique('id')
            ->values();
        $trustBadgesBySellerId = User::trustBadgesForSellers($badgeSellers);

        return view('products.show', [
            'product' => $product,
            'canPurchase' => $canPurchase,
            'isOwnProduct' => $isOwnProduct,
            'activeOffer' => $activeOffer,
            'canOffer' => $canOffer,
            'canCheckoutOffer' => $canCheckoutOffer,
            'canMessageSeller' => $user !== null && ! $isOwnProduct && ($canPurchase || $activeOffer !== null || $messageSellerOrder !== null),
            'messageSellerOrder' => $messageSellerOrder,
            'similarProducts' => $similarProducts,
            'recentlyViewed' => $recentlyViewed,
            'isFavorite' => $isFavorite,
            'favoriteProductIds' => $favoriteProductIds,
            'sellerTrustBadges' => $trustBadgesBySellerId[$product->seller_id] ?? [],
            'trustBadgesBySellerId' => $trustBadgesBySellerId,
        ]);
    }

    private function messageSellerOrder(Product $product, ?User $user): ?Order
    {
        if ($user === null || ! Schema::hasTable('orders') || ! Schema::hasTable('order_items')) {
            return null;
        }

        return Order::query()
            ->where('buyer_id', $user->id)
            ->whereHas('items', fn (Builder $query): Builder => $query->where('product_id', $product->id))
            ->first();
    }

    private function heroShowcaseItems(): array
    {
        $promotions = ProductPromotion::query()
            ->currentlyActive()
            ->with([
                'product' => fn (BelongsTo $query): Builder => $query->getQuery()->availableForPurchase(),
                'product.images' => fn (HasMany $query) => $query->orderBy('sort_order'),
            ])
            ->whereHas('product', function (Builder $query): void {
                $query->availableForPurchase()->whereHas('images');
            })
            ->orderByDesc('priority_snapshot')
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->get();

        $items = $promotions
            ->map(function (ProductPromotion $promotion): array {
                $product = $promotion->product;

                return [
                    'id' => (int) $product->id,
                    'slug' => (string) $product->slug,
                    'title' => (string) $product->title,
                    'imageUrl' => (string) $product->images->first()?->url(),
                    'imageUrls' => $product->images
                        ->map(fn (ProductImage $image): string => (string) $image->url())
                        ->all(),
                    'price' => $product->formattedPrice(),
                    'condition' => $product->conditionLabel(),
                    'url' => route('products.show', $product->slug),
                    'priority' => (int) $promotion->priority_snapshot,
                ];
            })
            ->unique('id')
            ->values()
            ->all();

        return $this->weightedHeroRotation($items);
    }

    private function weightedHeroRotation(array $items): array
    {
        if (count($items) < 2) {
            return $items;
        }

        $itemsById = collect($items)->keyBy('id')->all();
        $remainingCounts = [];

        foreach ($items as $item) {
            $remainingCounts[$item['id']] = self::HERO_PROMOTION_WEIGHTS[$item['priority']]
                ?? self::HERO_PROMOTION_WEIGHTS[PromotionPackage::PRIORITY_BASIC];
        }

        while (true) {
            $total = array_sum($remainingCounts);
            $highestCount = max($remainingCounts);

            if ($highestCount <= $total - $highestCount) {
                break;
            }

            $dominantId = array_search($highestCount, $remainingCounts, true);
            $remainingCounts[$dominantId]--;
        }

        $rotation = [];
        $previousId = null;

        while (array_sum($remainingCounts) > 0) {
            $candidates = array_filter(
                $remainingCounts,
                fn (int $count, int $id): bool => $count > 0 && $id !== $previousId,
                ARRAY_FILTER_USE_BOTH,
            );
            $chosenCount = max($candidates);
            $chosenId = array_search($chosenCount, $candidates, true);

            $rotation[] = $itemsById[$chosenId];
            $remainingCounts[$chosenId]--;
            $previousId = $chosenId;
        }

        return $rotation;
    }

    private function facetCounts(array $filters, bool $locationFilterAvailable, Collection $categories, Collection $locations, ?Category $category): array
    {
        $rawCategoryCounts = $category === null
            ? $this->facetCountByColumn('category_id', 'category', $filters, $locationFilterAvailable)
            : collect();

        $rawConditionCounts = $this->facetCountByColumn('condition', 'condition', $filters, $locationFilterAvailable);
        $rawLocationCounts = $this->facetCountByColumn('location_id', 'location', $filters, $locationFilterAvailable);

        return [
            'categories' => $category === null
                ? $categories->mapWithKeys(fn (Category $categoryOption): array => [
                    $categoryOption->id => (int) $rawCategoryCounts->get($categoryOption->id, 0),
                ])
                : collect(),
            'conditions' => collect(self::CONDITIONS)->mapWithKeys(fn (string $label, string $value): array => [
                $value => (int) $rawConditionCounts->get($value, 0),
            ]),
            'locations' => $locations->mapWithKeys(fn (Location $locationOption): array => [
                $locationOption->id => (int) $rawLocationCounts->get($locationOption->id, 0),
            ]),
        ];
    }

    private function facetCountByColumn(string $column, string $excludedFacet, array $filters, bool $locationFilterAvailable): Collection
    {
        $facetFilters = $filters;
        unset($facetFilters[$excludedFacet]);

        $productsTable = (new Product)->getTable();
        $groupColumn = $productsTable.'.'.$column;

        return Product::query()
            ->availableForPurchase()
            ->when(($filters['q'] ?? '') !== '', fn (Builder $query): Builder => $query->searchTerms((string) $filters['q']))
            ->catalogFilters($facetFilters, $locationFilterAvailable)
            ->toBase()
            ->selectRaw($groupColumn.', count(*) as facet_count')
            ->groupBy($groupColumn)
            ->pluck('facet_count', $column);
    }

    private function effectiveSort(array $filters): string
    {
        $sort = (string) ($filters['sort'] ?? '');

        if ($sort === '') {
            return ($filters['q'] ?? '') !== '' ? ProductIndexRequest::SORT_RELEVANCE : ProductIndexRequest::SORT_LATEST;
        }

        if ($sort === ProductIndexRequest::SORT_RELEVANCE && ($filters['q'] ?? '') === '') {
            return ProductIndexRequest::SORT_LATEST;
        }

        return $sort;
    }

    private function applyTitleSort(Builder $query): Builder
    {
        $productsTable = $query->getModel()->getTable();
        $titleColumn = $query->getQuery()->getGrammar()->wrap($productsTable.'.title');

        return $query
            ->orderByRaw('lower('.$titleColumn.') asc')
            ->orderByDesc($productsTable.'.created_at')
            ->orderByDesc($productsTable.'.id');
    }

    private function applySort(Builder $query, array $filters, string $effectiveSort): Builder
    {
        if ($effectiveSort === ProductIndexRequest::SORT_RELEVANCE) {
            return $query->rankBySearchTerms((string) $filters['q']);
        }

        return match ($effectiveSort) {
            ProductIndexRequest::SORT_TITLE_ASC => $this->applyTitleSort($query),
            ProductIndexRequest::SORT_PRICE_ASC => $query->orderBy('price_minor')->orderByDesc('created_at')->orderByDesc('id'),
            ProductIndexRequest::SORT_PRICE_DESC => $query->orderByDesc('price_minor')->orderByDesc('created_at')->orderByDesc('id'),
            default => $query->latest()->orderByDesc('id'),
        };
    }

    private function catalog(ProductIndexRequest $request, ?Category $category = null): View
    {
        $locationFilterAvailable = $request->locationFilterIsAvailable();
        $validatedFilters = $request->safe()->only(['q', 'category', 'location', 'condition', 'min_price', 'max_price', 'sort']);

        $filters = [
            'q' => $validatedFilters['q'] ?? '',
            'category' => $category?->id ?? $validatedFilters['category'] ?? '',
            'location' => $validatedFilters['location'] ?? '',
            'condition' => $validatedFilters['condition'] ?? '',
            'min_price' => $validatedFilters['min_price'] ?? '',
            'max_price' => $validatedFilters['max_price'] ?? '',
            'sort' => $validatedFilters['sort'] ?? '',
        ];

        $effectiveSort = $this->effectiveSort($filters);

        $isLandingPage = $category === null
            && $filters['q'] === ''
            && $filters['category'] === ''
            && $filters['location'] === ''
            && $filters['condition'] === ''
            && $filters['min_price'] === ''
            && $filters['max_price'] === '';

        $productsQuery = Product::query()
            ->availableForPurchase()
            ->with([
                'category',
                'seller',
                'images' => fn (HasMany $query) => $query->orderBy('sort_order'),
            ])
            ->when($filters['q'] !== '', fn (Builder $query): Builder => $query->searchTerms($filters['q']))
            ->catalogFilters($filters, $locationFilterAvailable);

        $productsQuery = $this->applySort($productsQuery, $filters, $effectiveSort);

        $products = $productsQuery->paginate(12)->withQueryString();

        $trustBadgesBySellerId = User::trustBadgesForSellers(
            $products->getCollection()
                ->pluck('seller')
                ->filter()
                ->unique('id')
                ->values(),
        );

        $categories = Category::query()
            ->active()
            ->orderBy('name')
            ->get(['id', 'name', 'slug']);

        $locations = $locationFilterAvailable
            ? Location::query()
                ->active()
                ->orderBy('name')
                ->get(['id', 'name'])
            : collect();

        $facetCounts = $this->facetCounts($filters, $locationFilterAvailable, $categories, $locations, $category);

        $filterQuery = array_filter([
            'q' => $filters['q'] !== '' ? $filters['q'] : null,
            'category' => $category === null && $filters['category'] !== '' ? $filters['category'] : null,
            'location' => $filters['location'] !== '' ? $filters['location'] : null,
            'condition' => $filters['condition'] !== '' ? $filters['condition'] : null,
            'min_price' => $filters['min_price'] !== '' ? $filters['min_price'] : null,
            'max_price' => $filters['max_price'] !== '' ? $filters['max_price'] : null,
            'sort' => $filters['sort'] !== '' && $effectiveSort !== ProductIndexRequest::SORT_LATEST ? $effectiveSort : null,
        ], fn ($value): bool => $value !== null && $value !== '');

        $activeFilters = collect($filterQuery)
            ->except('sort')
            ->map(function (mixed $value, string $key) use ($filterQuery, $categories, $category): array {
                $remainingFilters = $filterQuery;
                unset($remainingFilters[$key]);

                return [
                    'label' => match ($key) {
                        'q' => __('Search: :value', ['value' => $value]),
                        'category' => __('Category: :value', ['value' => $categories->firstWhere('id', $value)?->name ?? __('Unknown')]),
                        'location' => __('Location: :value', ['value' => $value]),
                        'condition' => __('Condition: :value', ['value' => __(self::CONDITIONS[$value] ?? (string) $value)]),
                        'min_price' => __('Min price: :value', ['value' => $value]),
                        'max_price' => __('Max price: :value', ['value' => $value]),
                    },
                    'url' => $category === null
                        ? route('home', $remainingFilters)
                        : route('categories.show', array_merge([$category], $remainingFilters)),
                ];
            })
            ->values();

        if ($category !== null) {
            $activeFilters->prepend([
                'label' => __('Category: :value', ['value' => $category->name]),
                'url' => route('home', $filterQuery),
            ]);
        }

        $clearFiltersUrl = $category !== null
            ? route('categories.show', $category)
            : route('home');

        $priceRangeQuery = $filterQuery;
        unset($priceRangeQuery['min_price'], $priceRangeQuery['max_price']);

        $clearPriceRangeUrl = $category !== null
            ? route('categories.show', array_merge([$category], $priceRangeQuery))
            : route('home', $priceRangeQuery);

        return view('products.index', [
            'products' => $products,
            'trustBadgesBySellerId' => $trustBadgesBySellerId,
            'categories' => $categories,
            'locations' => $locations,
            'conditions' => array_map(fn (string $label): string => __($label), self::CONDITIONS),
            'categoryCounts' => $facetCounts['categories'],
            'conditionCounts' => $facetCounts['conditions'],
            'locationCounts' => $facetCounts['locations'],
            'filters' => [
                'q' => $filters['q'],
                'category' => $filters['category'],
                'location' => $filters['location'],
                'condition' => $filters['condition'],
                'min_price' => $filters['min_price'],
                'max_price' => $filters['max_price'],
                'sort' => $effectiveSort,
            ],
            'category' => $category,
            'formAction' => $clearFiltersUrl,
            'clearFiltersUrl' => $clearFiltersUrl,
            'clearPriceRangeUrl' => $clearPriceRangeUrl,
            'activeFilters' => $activeFilters,
            'isLandingPage' => $isLandingPage,
            'heroShowcaseItems' => $isLandingPage ? $this->heroShowcaseItems() : [],
        ]);
    }
}
