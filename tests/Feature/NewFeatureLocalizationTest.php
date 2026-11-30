<?php

use App\Models\Report;

test('all supported locale files share the same translation keys with non empty values', function () {
    $localeFiles = ['lang/en.json', 'lang/am.json', 'lang/om.json'];
    $translations = [];

    foreach ($localeFiles as $localeFile) {
        $translations[$localeFile] = json_decode(
            file_get_contents(base_path($localeFile)),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        expect($translations[$localeFile])->toBeArray()->not->toBeEmpty();
    }

    $expectedKeys = array_keys($translations['lang/en.json']);
    sort($expectedKeys);

    foreach ($localeFiles as $localeFile) {
        $keys = array_keys($translations[$localeFile]);
        sort($keys);

        expect($keys)->toBe($expectedKeys, "{$localeFile} does not have the same keys as lang/en.json");

        foreach ($translations[$localeFile] as $key => $value) {
            expect(is_string($value) && trim($value) !== '')
                ->toBeTrue("{$localeFile} has an empty translation for {$key}");
        }
    }
});

test('keys used by the new marketplace features are translated in every locale', function () {
    $extractTranslationKeys = function (array $paths): array {
        $keys = [];
        $patterns = [
            "/(?:__|@lang)\\(\\s*'((?:\\\\.|[^'\\\\])*)'/",
            '/(?:__|@lang)\(\s*"((?:\\\\.|[^"\\\\])*)"/',
        ];

        foreach ($paths as $path) {
            $absolutePath = base_path($path);

            if (! is_file($absolutePath)) {
                continue;
            }

            $source = file_get_contents($absolutePath);

            foreach ($patterns as $pattern) {
                if (preg_match_all($pattern, $source, $matches) === false) {
                    continue;
                }

                foreach ($matches[1] as $key) {
                    $key = str_replace(["\\'", '\\\\'], ["'", '\\'], $key);

                    if ($key !== '' && preg_match('/^[a-z0-9_]+(?:\.[a-z0-9_-]+)+$/i', $key) !== 1) {
                        $keys[$key] = true;
                    }
                }
            }
        }

        return array_keys($keys);
    };

    $featurePaths = [
        'app/Http/Controllers/AdminDashboardController.php',
        'app/Http/Controllers/AdminProductController.php',
        'app/Http/Controllers/FavoriteController.php',
        'app/Http/Controllers/ReportController.php',
        'app/Http/Controllers/AdminReportController.php',
        'app/Http/Controllers/SellerAnalyticsController.php',
        'app/Http/Controllers/SellerReputationInsightsController.php',
        'app/Http/Controllers/SellerReviewController.php',
        'app/Http/Controllers/SellerStorefrontController.php',
        'app/Http/Controllers/SellerVerificationDocumentController.php',
        'app/Http/Controllers/SellerStorefrontLogoController.php',
        'app/CreateOrderAction.php',
        'app/Http/Controllers/OfferController.php',
        'app/Http/Requests/CounterOfferRequest.php',
        'app/Http/Requests/StoreOfferRequest.php',
        'app/Models/Offer.php',
        'app/Http/Requests/SellerAnalyticsRequest.php',
        'app/Http/Requests/StoreProductReportRequest.php',
        'app/Http/Requests/StoreSellerReportRequest.php',
        'app/Http/Requests/ArchiveReportedProductRequest.php',
        'app/Http/Requests/DismissReportRequest.php',
        'app/Http/Requests/ReviewReportRequest.php',
        'app/Http/Requests/StoreSellerReviewRequest.php',
        'app/Http/Requests/UpdateSellerReviewRequest.php',
        'app/Http/Requests/UpdateBusinessStorefrontRequest.php',
        'app/Http/Requests/SubmitSellerVerificationRequest.php',
        'resources/views/favorites/index.blade.php',
        'resources/views/reports/create.blade.php',
        'resources/views/admin/dashboard/index.blade.php',
        'resources/views/admin/reports/index.blade.php',
        'resources/views/admin/reports/show.blade.php',
        'resources/views/seller/reviews/create.blade.php',
        'resources/views/seller/reviews/edit.blade.php',
        'resources/views/seller/analytics/index.blade.php',
        'resources/views/seller/reputation/index.blade.php',
        'resources/views/seller/storefront/edit.blade.php',
        'resources/views/components/account-tabs.blade.php',
        'resources/views/components/seller-trust-badges.blade.php',
        'resources/views/products/show.blade.php',
        'resources/views/products/partials/card.blade.php',
        'resources/views/orders/show.blade.php',
        'resources/views/sellers/show.blade.php',
        'resources/views/seller/products/index.blade.php',
        'app/Http/Requests/ProductIndexRequest.php',
        'resources/views/products/index.blade.php',
        'resources/views/products/partials/filters.blade.php',
        'resources/views/offers/index.blade.php',
        'resources/views/offers/create.blade.php',
        'resources/views/offers/show.blade.php',
    ];

    $featureKeys = array_unique(array_merge(
        $extractTranslationKeys($featurePaths),
        array_values(Report::REASONS),
        array_values(Report::RESOLUTIONS),
        [
            'Open',
            'Reviewed',
            'Recently viewed',
            'Similar adverts',
            'Active listings',
            'Completed sales',
            'Favorites received',
            'Active promotions',
            'Your report about :target was reviewed.',
            'Your report about :target was reviewed and no action was taken.',
            'Your report about :target was reviewed and moderation action was taken.',
            'Report listing',
            'Report seller',
            'Review seller',
            'Edit review',
            'Your review',
            'New offer :amount for :item.',
            ':name countered your offer for :item.',
            ':name accepted your offer for :item.',
            ':name rejected your offer for :item.',
            ':name withdrew their offer for :item.',
            'Your offer for :item expired.',
        ],
    ));
    sort($featureKeys);

    expect($featureKeys)->not->toBeEmpty();

    foreach (['lang/en.json', 'lang/am.json', 'lang/om.json'] as $localeFile) {
        $translations = json_decode(file_get_contents(base_path($localeFile)), true, 512, JSON_THROW_ON_ERROR);

        $missing = array_values(array_diff($featureKeys, array_keys($translations)));
        expect($missing)->toBe([], "{$localeFile} is missing: ".implode(', ', $missing));

        $empty = array_values(array_filter(
            $featureKeys,
            fn (string $key): bool => ! is_string($translations[$key]) || trim($translations[$key]) === '',
        ));
        expect($empty)->toBe([], "{$localeFile} has empty values for: ".implode(', ', $empty));
    }
});
