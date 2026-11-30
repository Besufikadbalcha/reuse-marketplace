<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductPromotion;
use App\Models\PromotionPackage;
use App\Models\PromotionPaymentSubmission;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo('2026-11-25 12:00:00');
});

function showcaseCategory(bool $active = true, string $name = 'Showcase Category'): Category
{
    return Category::factory()->create([
        'name' => $name,
        'is_active' => $active,
    ]);
}

function showcaseProduct(User $seller, Category $category, string $title, array $attributes = []): Product
{
    return Product::factory()
        ->for($seller, 'seller')
        ->for($category, 'category')
        ->approved()
        ->create(array_merge(['title' => $title], $attributes));
}

function showcaseImage(Product $product, int $position = 0, array $attributes = []): ProductImage
{
    $suffix = $position === 0 ? '' : '-'.$position;
    $path = 'seller-products/'.$product->seller_id.'/'.$product->id.$suffix.'.jpg';

    $image = ProductImage::factory()
        ->for($product, 'product')
        ->create(array_merge(['path' => $path], $attributes));

    Storage::disk('local')->put($path, 'showcase-image');

    return $image;
}

function showcasePackage(string $code): PromotionPackage
{
    $factory = PromotionPackage::factory();

    return match ($code) {
        PromotionPackage::CODE_STANDARD => $factory->standard()->create(),
        PromotionPackage::CODE_PREMIUM => $factory->premium()->create(),
        default => $factory->basic()->create(),
    };
}

function showcasePromotion(
    User $seller,
    Product $product,
    PromotionPackage $package,
    array $attributes = [],
    array $updates = [],
): ProductPromotion {
    $promotion = ProductPromotion::factory()
        ->for($seller, 'seller')
        ->for($product, 'product')
        ->for($package, 'package')
        ->active()
        ->create(array_merge([
            'starts_at' => now()->subMinute(),
            'ends_at' => now()->addDay(),
        ], $attributes));

    if ($updates !== []) {
        $promotion->update($updates);
    }

    return $promotion->refresh();
}

function showcaseRotationAvoidsAdjacentDuplicates(array $values): bool
{
    if (count($values) < 2) {
        return true;
    }

    foreach ($values as $index => $value) {
        if ($value === $values[($index + 1) % count($values)]) {
            return false;
        }
    }

    return true;
}

function showcaseBoard(string $content): string
{
    preg_match('/<div class="mx-auto w-full" data-hero-showcase-carousel.*?data-hero-showcase-ticker-end/s', $content, $matches);

    return $matches[0] ?? '';
}

function showcaseAds(string $board): array
{
    preg_match_all('/data-hero-showcase-product-id="(\d+)"(.*?)(?=data-hero-showcase-product-id="\d+"|data-hero-showcase-ticker-end)/s', $board, $matches, PREG_SET_ORDER);

    return array_map(
        fn (array $match): array => ['id' => (int) $match[1], 'html' => $match[2]],
        $matches,
    );
}

function showcaseAdCards(string $board): array
{
    preg_match_all('/<a\s[^>]*data-hero-showcase-ad[^>]*>.*?<\/a>/s', $board, $matches);

    return array_map(static function (string $card): array {
        preg_match('/data-hero-showcase-product-id="(\d+)"/', $card, $idMatch);
        preg_match('/href="([^"]+)"/', $card, $hrefMatch);

        return [
            'id' => (int) ($idMatch[1] ?? 0),
            'href' => $hrefMatch[1] ?? '',
            'html' => $card,
        ];
    }, $matches[0]);
}

test('shows a static promotion empty state when no paid promotion is active', function () {
    $seller = User::factory()->create();
    $category = showcaseCategory();
    $product = showcaseProduct($seller, $category, 'Fallback Listing');
    showcaseImage($product);

    $response = $this->get(route('home'))
        ->assertOk();

    expect($response['heroShowcaseItems'])->toBe([]);

    $response
        ->assertSee('relative h-60 touch-pan-y select-none overflow-hidden rounded-3xl bg-sage-100 dark:bg-forest-900 sm:h-64 lg:h-64', false)
        ->assertSee('No featured promotions yet')
        ->assertSee('Promote an approved listing to show buyers what you are selling right here.')
        ->assertSee('Promote a listing')
        ->assertSee('href="'.route('seller.promotions.index').'"', false)
        ->assertDontSee('data-hero-showcase-ad', false)
        ->assertDontSee('alt="Fallback Listing"', false);
});

test('shows an active promoted listing in the hero without changing the catalog', function () {
    $seller = User::factory()->create();
    $category = showcaseCategory();
    $promotedProduct = showcaseProduct($seller, $category, 'Promoted Vintage Lamp');
    $promotedImage = showcaseImage($promotedProduct);

    showcasePromotion($seller, $promotedProduct, showcasePackage(PromotionPackage::CODE_BASIC));

    $newestProduct = showcaseProduct($seller, $category, 'Newest Ordinary Listing');
    showcaseImage($newestProduct);

    $response = $this->get(route('home'))
        ->assertOk();

    expect($response['heroShowcaseItems'])->toHaveCount(1)
        ->and($response['heroShowcaseItems'][0]['id'])->toBe($promotedProduct->id)
        ->and($response['heroShowcaseItems'][0]['title'])->toBe('Promoted Vintage Lamp');

    $response
        ->assertSee('alt="Promoted Vintage Lamp"', false)
        ->assertSee(route('product-images.show', [$promotedProduct->id, $promotedImage->id]), false)
        ->assertSee('All products')
        ->assertSee('Newest Ordinary Listing');
});

test('the promoted hero card shows the product price condition and promotional label', function () {
    $seller = User::factory()->create(['name' => 'Showcase Seller']);
    $category = showcaseCategory();
    $promotedProduct = showcaseProduct($seller, $category, 'Priced Promotion Find', [
        'price_minor' => 123450,
        'condition' => Product::CONDITION_LIKE_NEW,
    ]);
    showcaseImage($promotedProduct);

    showcasePromotion($seller, $promotedProduct, showcasePackage(PromotionPackage::CODE_BASIC));

    $response = $this->get(route('home'))->assertOk();

    expect($response['heroShowcaseItems'][0]['price'])->toBe(Product::formatMoney(123450))
        ->and($response['heroShowcaseItems'][0]['condition'])->toBe('Like New')
        ->and($response['heroShowcaseItems'][0]['url'])->toBe(route('products.show', $promotedProduct->slug));

    $content = (string) $response->getContent();

    expect(substr_count($content, 'Featured Promotion'))->toBe(1);

    $response
        ->assertSee('Featured Promotion')
        ->assertDontSee(__('homepage.hero.visual_tag'))
        ->assertSee(Product::formatMoney(123450))
        ->assertSee('Like New')
        ->assertSee('relative h-60 touch-pan-y select-none overflow-hidden rounded-3xl bg-sage-100 dark:bg-forest-900 sm:h-64 lg:h-64', false)
        ->assertSee('data-hero-showcase-carousel', false)
        ->assertDontSee('text-center text-xs font-medium text-forest-700 dark:text-mint-100/80', false);
});

test('ignores non displayable promotions even with approved payment proof', function (string $status, ?int $startsOffset, ?int $endsOffset) {
    $seller = User::factory()->create();
    $category = showcaseCategory();
    $promotedProduct = showcaseProduct($seller, $category, 'Ineligible Promotion Listing');
    showcaseImage($promotedProduct);

    $promotion = showcasePromotion($seller, $promotedProduct, showcasePackage(PromotionPackage::CODE_BASIC), [
        'status' => $status,
        'starts_at' => $startsOffset === null ? null : now()->addMinutes($startsOffset),
        'ends_at' => $endsOffset === null ? null : now()->addMinutes($endsOffset),
    ]);

    PromotionPaymentSubmission::factory()
        ->for($promotion, 'promotion')
        ->approved()
        ->create();

    $approvedProduct = showcaseProduct($seller, $category, 'Visible Fallback Listing');
    showcaseImage($approvedProduct);

    $response = $this->get(route('home'))
        ->assertOk();

    expect($response['heroShowcaseItems'])->toBe([]);

    $response
        ->assertSee('No featured promotions yet')
        ->assertSee('href="'.route('seller.promotions.index').'"', false)
        ->assertDontSee('data-hero-showcase-ad', false)
        ->assertDontSee('alt="Ineligible Promotion Listing"', false);
})->with([
    'payment pending' => [ProductPromotion::STATUS_PAYMENT_PENDING, null, null],
    'payment rejected' => [ProductPromotion::STATUS_PAYMENT_REJECTED, null, null],
    'paused' => [ProductPromotion::STATUS_PAUSED, -60, 1440],
    'expired status' => [ProductPromotion::STATUS_EXPIRED, -1440, -60],
    'stopped after sale' => [ProductPromotion::STATUS_STOPPED_SOLD, -60, 1440],
    'starts in the future' => [ProductPromotion::STATUS_ACTIVE, 60, 1440],
    'ends at the current second' => [ProductPromotion::STATUS_ACTIVE, -60, 0],
]);

test('ignores promoted products that are not publicly visible', function (string $productStatus, bool $categoryActive) {
    $seller = User::factory()->create();
    $hiddenCategory = showcaseCategory($categoryActive, 'Hidden Showcase Category');
    $hiddenProduct = showcaseProduct($seller, $hiddenCategory, 'Hidden Promotion Listing', [
        'status' => $productStatus,
    ]);
    showcaseImage($hiddenProduct);

    showcasePromotion($seller, $hiddenProduct, showcasePackage(PromotionPackage::CODE_BASIC));

    $visibleCategory = showcaseCategory(true, 'Visible Showcase Category');
    $visibleProduct = showcaseProduct($seller, $visibleCategory, 'Visible Fallback Listing');
    showcaseImage($visibleProduct);

    $response = $this->get(route('home'))
        ->assertOk();

    expect($response['heroShowcaseItems'])->toBe([]);

    $response
        ->assertSee('No featured promotions yet')
        ->assertSee('href="'.route('seller.promotions.index').'"', false)
        ->assertDontSee('data-hero-showcase-ad', false)
        ->assertDontSee('alt="Hidden Promotion Listing"', false);
})->with([
    'pending product' => [Product::STATUS_PENDING, true],
    'inactive category' => [Product::STATUS_APPROVED, false],
]);

test('uses the immutable priority snapshot instead of the current package priority', function () {
    $seller = User::factory()->create();
    $category = showcaseCategory();
    $premiumPackageProduct = showcaseProduct($seller, $category, 'Premium Package Basic Snapshot');
    $basicPackageProduct = showcaseProduct($seller, $category, 'Basic Package Premium Snapshot');

    foreach ([$premiumPackageProduct, $basicPackageProduct] as $product) {
        showcaseImage($product);
    }

    showcasePromotion(
        $seller,
        $premiumPackageProduct,
        showcasePackage(PromotionPackage::CODE_PREMIUM),
        [],
        ['priority_snapshot' => PromotionPackage::PRIORITY_BASIC],
    );
    showcasePromotion(
        $seller,
        $basicPackageProduct,
        showcasePackage(PromotionPackage::CODE_BASIC),
        [],
        ['priority_snapshot' => PromotionPackage::PRIORITY_PREMIUM],
    );

    $response = $this->get(route('home'))
        ->assertOk();

    $titles = array_column($response['heroShowcaseItems'], 'title');

    expect($titles)->toBe(['Basic Package Premium Snapshot', 'Premium Package Basic Snapshot'])
        ->and(showcaseRotationAvoidsAdjacentDuplicates($titles))->toBeTrue()
        ->and(array_count_values($titles))->toBe([
            'Basic Package Premium Snapshot' => 1,
            'Premium Package Basic Snapshot' => 1,
        ]);
});

test('weights the repeating ticker sequence by immutable priority snapshot', function () {
    $seller = User::factory()->create();
    $category = showcaseCategory();
    $premiumProduct = showcaseProduct($seller, $category, 'Premium Find');
    $standardProduct = showcaseProduct($seller, $category, 'Standard Find');
    $basicProduct = showcaseProduct($seller, $category, 'Basic Find');

    foreach ([$premiumProduct, $standardProduct, $basicProduct] as $product) {
        showcaseImage($product);
    }

    showcasePromotion($seller, $premiumProduct, showcasePackage(PromotionPackage::CODE_PREMIUM));
    showcasePromotion($seller, $standardProduct, showcasePackage(PromotionPackage::CODE_STANDARD));
    showcasePromotion($seller, $basicProduct, showcasePackage(PromotionPackage::CODE_BASIC));

    $response = $this->get(route('home'))
        ->assertOk();

    $titles = array_column($response['heroShowcaseItems'], 'title');
    $ids = array_column($response['heroShowcaseItems'], 'id');

    expect(array_slice($titles, 0, 3))->toBe(['Premium Find', 'Standard Find', 'Premium Find'])
        ->and(showcaseRotationAvoidsAdjacentDuplicates($ids))->toBeTrue()
        ->and(array_count_values($titles))->toBe([
            'Premium Find' => 3,
            'Standard Find' => 2,
            'Basic Find' => 1,
        ]);

    $response
        ->assertSee('data-hero-showcase-ticker', false)
        ->assertSee('hero-promotion-ticker__track', false);
});

test('keeps the continuous ticker while supporting direct dragging and swiping', function () {
    $seller = User::factory()->create();
    $category = showcaseCategory();
    $firstProduct = showcaseProduct($seller, $category, 'First Promoted Find');
    $secondProduct = showcaseProduct($seller, $category, 'Second Promoted Find');

    foreach ([$firstProduct, $secondProduct] as $product) {
        showcaseImage($product);
    }

    showcasePromotion($seller, $firstProduct, showcasePackage(PromotionPackage::CODE_PREMIUM));
    showcasePromotion($seller, $secondProduct, showcasePackage(PromotionPackage::CODE_BASIC));

    $response = $this->get(route('home'))->assertOk();

    $response
        ->assertSee('data-hero-showcase-carousel', false)
        ->assertSee('data-hero-showcase-ticker', false)
        ->assertSee('data-hero-showcase-ticker-sequence', false)
        ->assertSee('aria-roledescription="ticker"', false)
        ->assertSee('data-hero-showcase-board', false)
        ->assertDontSee('data-hero-showcase-previous', false)
        ->assertDontSee('data-hero-showcase-next', false)
        ->assertDontSee('data-hero-showcase-position', false)
        ->assertDontSee('data-hero-showcase-status', false)
        ->assertDontSee('data-hero-showcase-track', false)
        ->assertDontSee('data-hero-showcase-image-row', false)
        ->assertDontSee('data-hero-showcase-slide', false)
        ->assertDontSee('aria-roledescription="carousel"', false)
        ->assertDontSee('window.setInterval', false)
        ->assertDontSee('window.clearInterval', false)
        ->assertDontSee('hero-showcase:change', false)
        ->assertDontSee("track.style.transform = 'translateX(0)';", false)
        ->assertDontSee("direction: 'alternate'", false)
        ->assertSee('animation.currentTime = next;', false)
        ->assertSee('shiftBy(lastX - event.clientX)', false)
        ->assertSee("window.addEventListener('pointermove', onPointerMove, { passive: false });", false)
        ->assertSee("window.addEventListener('pointerup', onPointerUp);", false)
        ->assertSee("event.target.closest('a[data-hero-showcase-ad]')", false)
        ->assertDontSee("board?.addEventListener('pointermove'", false)
        ->assertDontSee('board.setPointerCapture?.(event.pointerId);', false);

    expect(substr_count((string) $response->getContent(), 'aria-live="polite"'))->toBe(1);
});

test('pauses automatic sliding on hover and resumes after a short delay', function () {
    $seller = User::factory()->create();
    $category = showcaseCategory();
    $firstProduct = showcaseProduct($seller, $category, 'Hover Pause First');
    $secondProduct = showcaseProduct($seller, $category, 'Hover Pause Second');

    foreach ([$firstProduct, $secondProduct] as $product) {
        showcaseImage($product);
    }

    showcasePromotion($seller, $firstProduct, showcasePackage(PromotionPackage::CODE_PREMIUM));
    showcasePromotion($seller, $secondProduct, showcasePackage(PromotionPackage::CODE_BASIC));

    $this->get(route('home'))
        ->assertOk()
        ->assertSee("board?.addEventListener('pointerenter'", false)
        ->assertSee("board?.addEventListener('pointerleave'", false)
        ->assertSee('cancelResume();', false)
        ->assertSee('isHovered = true;', false)
        ->assertSee('isHovered = false;', false)
        ->assertSee('window.clearTimeout(resumeTimer)', false)
        ->assertSee('resumeTimer = window.setTimeout', false)
        ->assertSee('}, 700);', false)
        ->assertSee('scheduleResume();', false)
        ->assertSee("carousel.addEventListener('focusin'", false)
        ->assertSee(':focus-visible', false)
        ->assertSee('! isVisible || document.hidden || isHovered || isFocused || isDragging', false)
        ->assertSee('animation.pause();', false)
        ->assertSee('animation.play();', false);
});

test('supports mouse drag and touch swipe without hijacking vertical scrolling', function () {
    $seller = User::factory()->create();
    $category = showcaseCategory();
    $firstProduct = showcaseProduct($seller, $category, 'Swipe First');
    $secondProduct = showcaseProduct($seller, $category, 'Swipe Second');

    foreach ([$firstProduct, $secondProduct] as $product) {
        showcaseImage($product);
    }

    showcasePromotion($seller, $firstProduct, showcasePackage(PromotionPackage::CODE_PREMIUM));
    showcasePromotion($seller, $secondProduct, showcasePackage(PromotionPackage::CODE_BASIC));

    $response = $this->get(route('home'))->assertOk();
    $content = (string) $response->getContent();

    expect(substr_count($content, '<div class="mx-auto w-full" data-hero-showcase-carousel'))->toBe(1)
        ->and(substr_count($content, 'const carousel = document.querySelector'))->toBe(1);

    $response
        ->assertSee('touch-pan-y select-none', false)
        ->assertSee('draggable="false"', false)
        ->assertSee("board?.addEventListener('dragstart'", false)
        ->assertSee("board?.addEventListener('pointerdown'", false)
        ->assertSee("window.addEventListener('pointermove', onPointerMove, { passive: false });", false)
        ->assertSee("window.addEventListener('pointerup', onPointerUp);", false)
        ->assertSee("window.addEventListener('pointercancel', onPointerCancel);", false)
        ->assertDontSee('setPointerCapture', false)
        ->assertSee('dragAxis', false)
        ->assertSee("dragAxis === 'y'", false)
        ->assertSee('didDrag = true;', false)
        ->assertSee('dragDistance += lastX - event.clientX;', false)
        ->assertSee('const step = adStepWidth();', false)
        ->assertSee('shiftBy(direction * steps * step - dragDistance);', false)
        ->assertSee('shiftBy(lastX - event.clientX)', false)
        ->assertSee('event.preventDefault();', false)
        ->assertSee('event.stopPropagation();', false)
        ->assertSee('scheduleResume();', false)
        ->assertSee('animation.currentTime = next;', false)
        ->assertSee("event.target.closest('a[data-hero-showcase-ad]')", false);
});

test('keeps manual ticker movement available when reduced motion disables automatic animation', function () {
    $seller = User::factory()->create();
    $category = showcaseCategory();
    $firstProduct = showcaseProduct($seller, $category, 'Reduced Motion Manual First');
    $secondProduct = showcaseProduct($seller, $category, 'Reduced Motion Manual Second');

    foreach ([$firstProduct, $secondProduct] as $product) {
        showcaseImage($product);
    }

    showcasePromotion($seller, $firstProduct, showcasePackage(PromotionPackage::CODE_PREMIUM));
    showcasePromotion($seller, $secondProduct, showcasePackage(PromotionPackage::CODE_BASIC));

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('hero-promotion-ticker__track', false)
        ->assertSee('manualOffset -= distance;', false)
        ->assertSee('ticker.style.transform', false);
});

test('keeps a single promoted ad static and clickable', function () {
    $seller = User::factory()->create();
    $category = showcaseCategory();
    $product = showcaseProduct($seller, $category, 'Only Promoted Item');
    showcaseImage($product);

    showcasePromotion($seller, $product, showcasePackage(PromotionPackage::CODE_BASIC));

    $response = $this->get(route('home'))
        ->assertOk();

    $board = showcaseBoard((string) $response->getContent());
    $ads = showcaseAds($board);
    $cards = showcaseAdCards($board);

    expect($response['heroShowcaseItems'])->toHaveCount(1)
        ->and($ads)->toHaveCount(1)
        ->and(array_column($ads, 'id'))->toBe([$product->id])
        ->and(substr_count($board, 'data-hero-showcase-ticker-sequence'))->toBe(1)
        ->and($board)->not->toContain('hero-promotion-ticker__track')
        ->and($board)->not->toContain('--hero-promotion-ticker-distance')
        ->and($cards)->toHaveCount(1)
        ->and($cards[0]['id'])->toBe($product->id)
        ->and($cards[0]['href'])->toBe(route('products.show', $product->slug));

    $response
        ->assertSee('alt="Only Promoted Item"', false)
        ->assertSee('aria-roledescription="group"', false);
});

test('clicking a promoted product opens its public detail page with buying information', function () {
    $seller = User::factory()->create([
        'name' => 'Detail Seller',
        'email' => 'private-detail-seller@example.com',
    ]);
    $category = showcaseCategory();
    $product = showcaseProduct($seller, $category, 'Detailed Promotion Find', [
        'description' => 'A carefully described promotion item.',
        'price_minor' => 987650,
        'condition' => Product::CONDITION_GOOD,
    ]);
    $image = showcaseImage($product);

    showcasePromotion($seller, $product, showcasePackage(PromotionPackage::CODE_BASIC));

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('data-hero-showcase-ad', false)
        ->assertSee('href="'.route('products.show', $product->slug).'"', false);

    $this->get(route('products.show', $product->slug))
        ->assertOk()
        ->assertSee($product->title)
        ->assertSee('A carefully described promotion item.')
        ->assertSee(route('product-images.show', [$product->id, $image->id]), false)
        ->assertSee($product->formattedPrice())
        ->assertSee('Good')
        ->assertSee('Detail Seller')
        ->assertSee(route('checkout.create', $product), false)
        ->assertSee('Log in to buy now')
        ->assertDontSee('private-detail-seller@example.com');
});

test('each promotion ad card wraps all listing details in one valid product link', function () {
    $seller = User::factory()->create();
    $category = showcaseCategory();
    $firstProduct = showcaseProduct($seller, $category, 'Clickable First Find', [
        'price_minor' => 125000,
        'condition' => Product::CONDITION_GOOD,
    ]);
    $secondProduct = showcaseProduct($seller, $category, 'Clickable Second Find', [
        'price_minor' => 225000,
        'condition' => Product::CONDITION_LIKE_NEW,
    ]);
    $images = collect([
        $firstProduct->id => showcaseImage($firstProduct),
        $secondProduct->id => showcaseImage($secondProduct),
    ]);
    $package = showcasePackage(PromotionPackage::CODE_BASIC);

    showcasePromotion($seller, $firstProduct, $package);
    showcasePromotion($seller, $secondProduct, $package);

    $board = showcaseBoard((string) $this->get(route('home'))->assertOk()->getContent());
    $cards = showcaseAdCards($board);
    $products = collect([$firstProduct, $secondProduct])->keyBy('id');

    expect($cards)->toHaveCount(count(showcaseAds($board)))
        ->and($cards)->not->toBeEmpty();

    foreach ($cards as $card) {
        $product = $products->get($card['id']);
        $image = $images->get($card['id']);

        expect($product)->not->toBeNull();
        expect($image)->not->toBeNull();

        preg_match_all('/<a\b/i', $card['html'], $anchors);

        expect($card['href'])->toBe(route('products.show', $product->slug));
        expect($anchors[0])->toHaveCount(1)
            ->and(substr_count($card['html'], '</a>'))->toBe(1);
        expect($card['html'])
            ->toContain(route('product-images.show', [$product->id, $image->id]))
            ->toContain($product->title)
            ->toContain($product->formattedPrice())
            ->toContain($product->conditionLabel())
            ->not->toContain('<button')
            ->not->toContain('<form')
            ->not->toContain('<input')
            ->not->toContain('<select')
            ->not->toContain('<textarea');
    }
});

test('keeps different promoted ad tiles proportional inside the hero media area', function () {
    $seller = User::factory()->create();
    $category = showcaseCategory();
    $firstProduct = showcaseProduct($seller, $category, 'First Proportional Find');
    $secondProduct = showcaseProduct($seller, $category, 'Second Proportional Find');

    foreach ([$firstProduct, $secondProduct] as $product) {
        showcaseImage($product);
    }

    showcasePromotion($seller, $firstProduct, showcasePackage(PromotionPackage::CODE_BASIC));
    showcasePromotion($seller, $secondProduct, showcasePackage(PromotionPackage::CODE_STANDARD));

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('class="mx-auto w-full" data-hero-showcase-carousel', false)
        ->assertSee('relative h-60 touch-pan-y select-none overflow-hidden rounded-3xl bg-sage-100 dark:bg-forest-900 sm:h-64 lg:h-64', false)
        ->assertSee('data-hero-showcase-ticker', false)
        ->assertSee('class="hero-promotion-ticker__track flex h-full w-max"', false)
        ->assertSee('class="flex h-full w-max shrink-0 gap-2 pr-2"', false)
        ->assertSee('class="relative block h-full w-64 shrink-0 overflow-hidden focus-ring"', false)
        ->assertSee('class="max-h-full max-w-full object-contain"', false)
        ->assertDontSee('max-w-sm" data-hero-showcase-carousel', false)
        ->assertDontSee('class="size-full object-cover"', false)
        ->assertSee('data-hero-showcase-image-track', false);
});

test('exposes every promoted product image in sort order', function () {
    $seller = User::factory()->create();
    $category = showcaseCategory();
    $product = showcaseProduct($seller, $category, 'Multi Image Find');

    $lastInSortOrder = showcaseImage($product, 0, ['sort_order' => 2]);
    $firstInSortOrder = showcaseImage($product, 1, ['sort_order' => 0]);
    $middleInSortOrder = showcaseImage($product, 2, ['sort_order' => 1]);

    showcasePromotion($seller, $product, showcasePackage(PromotionPackage::CODE_BASIC));

    $response = $this->get(route('home'))
        ->assertOk();

    expect($response['heroShowcaseItems'][0]['imageUrls'])->toBe([
        route('product-images.show', [$product->id, $firstInSortOrder->id]),
        route('product-images.show', [$product->id, $middleInSortOrder->id]),
        route('product-images.show', [$product->id, $lastInSortOrder->id]),
    ]);
});

test('renders different promoted ads side by side with their own details', function () {
    $seller = User::factory()->create();
    $category = showcaseCategory();
    $firstProduct = showcaseProduct($seller, $category, 'First Side By Side Find', [
        'price_minor' => 11100,
        'condition' => Product::CONDITION_LIKE_NEW,
    ]);
    $secondProduct = showcaseProduct($seller, $category, 'Second Side By Side Find', [
        'price_minor' => 22200,
        'condition' => Product::CONDITION_GOOD,
    ]);
    $thirdProduct = showcaseProduct($seller, $category, 'Third Side By Side Find', [
        'price_minor' => 33300,
        'condition' => Product::CONDITION_FAIR,
    ]);

    $products = [$firstProduct, $secondProduct, $thirdProduct];
    $productById = collect($products)->keyBy('id');
    $images = [];

    foreach ($products as $product) {
        $images[$product->id] = showcaseImage($product);
    }

    showcasePromotion($seller, $firstProduct, showcasePackage(PromotionPackage::CODE_PREMIUM));
    showcasePromotion($seller, $secondProduct, showcasePackage(PromotionPackage::CODE_STANDARD));
    showcasePromotion($seller, $thirdProduct, showcasePackage(PromotionPackage::CODE_BASIC));

    $response = $this->get(route('home'))
        ->assertOk();

    $board = showcaseBoard((string) $response->getContent());
    $ads = showcaseAds($board);
    $ids = array_column($ads, 'id');
    $sequenceLength = intdiv(count($ids), 2);
    $firstSequence = array_slice($ids, 0, $sequenceLength);

    expect($board)->not->toBeEmpty()
        ->and($ads)->toHaveCount(12)
        ->and($sequenceLength)->toBe(6)
        ->and($firstSequence)->toBe([
            $firstProduct->id,
            $secondProduct->id,
            $firstProduct->id,
            $secondProduct->id,
            $firstProduct->id,
            $thirdProduct->id,
        ])
        ->and(showcaseRotationAvoidsAdjacentDuplicates($firstSequence))->toBeTrue()
        ->and(array_count_values($firstSequence))->toBe([
            $firstProduct->id => 3,
            $secondProduct->id => 2,
            $thirdProduct->id => 1,
        ])
        ->and(substr_count($board, 'data-hero-showcase-photo'))->toBe(12)
        ->and(substr_count($board, 'Sponsored'))->toBe(12);

    foreach ($ads as $ad) {
        $product = $productById->get($ad['id']);
        $imageUrl = route('product-images.show', [$product->id, $images[$product->id]->id]);

        expect($ad['html'])->toContain('src="'.$imageUrl.'"')
            ->and($ad['html'])->toContain($product->title)
            ->and($ad['html'])->toContain($product->formattedPrice())
            ->and($ad['html'])->toContain($product->conditionLabel())
            ->and($ad['html'])->toContain('Sponsored')
            ->and($ad['html'])->toContain('href="'.route('products.show', $product->slug).'"');

        foreach ($images as $otherProductId => $otherImage) {
            if ($otherProductId === $product->id) {
                continue;
            }

            expect($ad['html'])->not->toContain('src="'.route('product-images.show', [$otherProductId, $otherImage->id]).'"');
        }
    }

    $response
        ->assertSee('class="flex h-full w-max shrink-0 gap-2 pr-2"', false)
        ->assertSee('class="relative block h-full w-64 shrink-0 overflow-hidden focus-ring"', false)
        ->assertSee('class="max-h-full max-w-full object-contain"', false);
});

test('moves all ads continuously in one direction and loops seamlessly', function () {
    $seller = User::factory()->create();
    $category = showcaseCategory();
    $products = [];

    foreach (['First Ticketing Find', 'Second Ticketing Find', 'Third Ticketing Find'] as $title) {
        $product = showcaseProduct($seller, $category, $title);
        showcaseImage($product);
        $products[] = $product;
    }

    showcasePromotion($seller, $products[0], showcasePackage(PromotionPackage::CODE_PREMIUM));
    showcasePromotion($seller, $products[1], showcasePackage(PromotionPackage::CODE_STANDARD));
    showcasePromotion($seller, $products[2], showcasePackage(PromotionPackage::CODE_BASIC));

    $response = $this->get(route('home'))
        ->assertOk();

    $ids = array_column(showcaseAds(showcaseBoard((string) $response->getContent())), 'id');
    $sequenceLength = intdiv(count($ids), 2);

    $firstSequence = array_slice($ids, 0, $sequenceLength);

    expect($ids)->toHaveCount(12)
        ->and($firstSequence)->toBe(array_slice($ids, $sequenceLength))
        ->and(showcaseRotationAvoidsAdjacentDuplicates($firstSequence))->toBeTrue();

    $response
        ->assertSee('class="hero-promotion-ticker__track flex h-full w-max"', false)
        ->assertSee('data-hero-showcase-ticker-sequence', false)
        ->assertSee('style="--hero-promotion-ticker-distance: -99rem; animation-duration: 50s"', false)
        ->assertSee('const renderedWidth = firstSequence.getBoundingClientRect().width;', false)
        ->assertSee('ticker.style.setProperty(\'--hero-promotion-ticker-distance\', `-${renderedWidth}px`);', false)
        ->assertSee("window.addEventListener('resize', applyTickerTiming);", false)
        ->assertDontSee("direction: 'alternate'", false)
        ->assertDontSee('row.animate(', false)
        ->assertDontSee('hero-showcase:change', false);

    $css = (string) file_get_contents(resource_path('css/app.css'));

    expect($css)->toContain('@keyframes hero-promotion-ticker')
        ->toContain('transform: translateX(0);')
        ->toContain('transform: translateX(var(--hero-promotion-ticker-distance, -50%));')
        ->toContain('animation: hero-promotion-ticker 60s linear infinite;');
});

test('stops the continuous ticker animation when reduced motion is preferred', function () {
    $seller = User::factory()->create();
    $category = showcaseCategory();
    $product = showcaseProduct($seller, $category, 'Reduced Motion Find');
    showcaseImage($product);

    showcasePromotion($seller, $product, showcasePackage(PromotionPackage::CODE_BASIC));

    $response = $this->get(route('home'))
        ->assertOk()
        ->assertSee('data-hero-showcase-ticker', false);

    $css = (string) file_get_contents(resource_path('css/app.css'));

    expect($css)->toContain('@media (prefers-reduced-motion: reduce)')
        ->toContain('.hero-promotion-ticker__track')
        ->toContain('animation: none;');

    $response->assertDontSee('row.animate(', false);
});

test('pauses ticker animation while the board or browser tab is hidden', function () {
    $seller = User::factory()->create();
    $category = showcaseCategory();
    $product = showcaseProduct($seller, $category, 'Hidden Board Find');
    showcaseImage($product);

    showcasePromotion($seller, $product, showcasePackage(PromotionPackage::CODE_BASIC));

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('ticker.getAnimations()[0]', false)
        ->assertSee("document.addEventListener('visibilitychange', syncTicker);", false)
        ->assertSee("'IntersectionObserver' in window", false)
        ->assertSee('animation.pause();', false)
        ->assertSee('animation.play();', false)
        ->assertSee('observer.observe(carousel);', false);
});

test('keeps a single ad visible without duplicating it or creating a blank gap', function () {
    $seller = User::factory()->create();
    $category = showcaseCategory();
    $product = showcaseProduct($seller, $category, 'Single Ad Find');
    $firstImage = showcaseImage($product);
    $secondImage = showcaseImage($product, 1, ['sort_order' => 1]);

    showcasePromotion($seller, $product, showcasePackage(PromotionPackage::CODE_BASIC));

    $response = $this->get(route('home'))
        ->assertOk();

    $board = showcaseBoard((string) $response->getContent());
    $ads = showcaseAds($board);
    $ids = array_column($ads, 'id');
    $firstImageUrl = route('product-images.show', [$product->id, $firstImage->id]);
    $secondImageUrl = route('product-images.show', [$product->id, $secondImage->id]);

    expect($board)->not->toBeEmpty()
        ->and($response['heroShowcaseItems'][0]['imageUrls'])->toHaveCount(2)
        ->and($ads)->toHaveCount(1)
        ->and($ids)->toBe([$product->id])
        ->and(substr_count($board, 'data-hero-showcase-ticker-sequence'))->toBe(1)
        ->and(substr_count($board, 'data-hero-showcase-photo'))->toBe(1)
        ->and(substr_count($board, 'src="'.$firstImageUrl.'"'))->toBe(2)
        ->and(substr_count($board, 'src="'.$secondImageUrl.'"'))->toBe(2)
        ->and(substr_count($board, 'hero-promotion-image-track'))->toBe(1)
        ->and(substr_count($board, 'Sponsored'))->toBe(1)
        ->and($board)->toContain('class="flex h-full w-full items-center justify-center"')
        ->and($board)->not->toContain('class="hero-promotion-ticker__track flex h-full w-max"');

    foreach ($ads as $ad) {
        expect($ad['html'])->toContain($product->title)
            ->and($ad['html'])->toContain($product->formattedPrice())
            ->and($ad['html'])->toContain($product->conditionLabel())
            ->and($ad['html'])->toContain('Sponsored');
    }
});

test('never renders an empty promotion ad', function () {
    $seller = User::factory()->create();
    $category = showcaseCategory();
    $firstProduct = showcaseProduct($seller, $category, 'First Complete Ad');
    $secondProduct = showcaseProduct($seller, $category, 'Second Complete Ad');
    $products = [$firstProduct, $secondProduct];
    $productById = collect($products)->keyBy('id');
    $images = [];

    foreach ($products as $product) {
        $images[$product->id] = showcaseImage($product);
    }

    showcasePromotion($seller, $firstProduct, showcasePackage(PromotionPackage::CODE_PREMIUM));
    showcasePromotion($seller, $secondProduct, showcasePackage(PromotionPackage::CODE_BASIC));

    $response = $this->get(route('home'))
        ->assertOk();

    $board = showcaseBoard((string) $response->getContent());
    $ads = showcaseAds($board);

    expect($ads)->not->toBeEmpty()
        ->and(count($ads))->toBe(substr_count($board, 'data-hero-showcase-ad'))
        ->and(count($ads))->toBe(substr_count($board, 'data-hero-showcase-photo'))
        ->and(count($ads))->toBe(substr_count($board, 'Sponsored'));

    foreach ($ads as $ad) {
        $product = $productById->get($ad['id']);

        expect($ad['html'])->not->toBeEmpty()
            ->and($ad['html'])->toContain('src="'.route('product-images.show', [$product->id, $images[$product->id]->id]).'"')
            ->and($ad['html'])->toContain($product->title)
            ->and($ad['html'])->toContain($product->formattedPrice())
            ->and($ad['html'])->toContain($product->conditionLabel())
            ->and($ad['html'])->toContain('Sponsored')
            ->and($ad['html'])->toContain('href="'.route('products.show', $product->slug).'"');
    }

    $response->assertDontSee('data-hero-showcase-slide', false);
});

test('excludes archived listings from the promotion board', function (callable $archive) {
    $seller = User::factory()->create();
    $category = showcaseCategory();
    $package = showcasePackage(PromotionPackage::CODE_BASIC);

    $hiddenProduct = showcaseProduct($seller, $category, 'Archived Board Listing');
    showcaseImage($hiddenProduct);
    $hiddenPromotion = showcasePromotion($seller, $hiddenProduct, $package);

    $visibleProduct = showcaseProduct($seller, $category, 'Visible Board Listing');
    showcaseImage($visibleProduct);
    showcasePromotion($seller, $visibleProduct, $package);

    $archive($hiddenProduct);

    $response = $this->get(route('home'))
        ->assertOk();
    $board = showcaseBoard((string) $response->getContent());
    $ids = array_column(showcaseAds($board), 'id');

    expect($hiddenPromotion->fresh()->status)->toBe(ProductPromotion::STATUS_ACTIVE)
        ->and($ids)->toBe([$visibleProduct->id])
        ->and($response['heroShowcaseItems'])->toHaveCount(1);

    $response->assertDontSee('Archived Board Listing', false);
})->with([
    'individually archived listing' => [fn (Product $product): bool => (bool) $product->forceFill(['archived_at' => now()])->save()],
    'seller archived listing' => [fn (Product $product): bool => (bool) $product->forceFill(['seller_archived_at' => now()])->save()],
]);
