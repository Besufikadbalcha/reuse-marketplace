<?php

use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Report;
use App\Models\SellerArchiveEvent;
use App\Models\User;
use App\Notifications\ReportReviewedNotification;
use Illuminate\Support\Facades\Notification;

test('guests are redirected to login from report forms and submissions', function (string $method, string $routeName, string $parameter) {
    $target = $parameter === 'product'
        ? Product::factory()->approved()->create()
        : User::factory()->create();

    $url = route($routeName, $target);

    $this->{$method}($url)->assertRedirect(route('login'));
})->with([
    'product form' => ['get', 'reports.products.create', 'product'],
    'product submission' => ['post', 'reports.products.store', 'product'],
    'seller form' => ['get', 'reports.sellers.create', 'seller'],
    'seller submission' => ['post', 'reports.sellers.store', 'seller'],
]);

test('the product report form offers every reason and an optional explanation', function () {
    $reporter = User::factory()->create();
    $product = Product::factory()->approved()->create(['title' => 'Reportable Lamp']);

    $response = $this->actingAs($reporter)
        ->get(route('reports.products.create', $product))
        ->assertOk()
        ->assertViewIs('reports.create')
        ->assertSee('Report listing')
        ->assertSee('name="reason"', false)
        ->assertSee('name="explanation"', false)
        ->assertSee(__('Something else'));

    foreach (array_keys(Report::REASONS) as $reason) {
        $response->assertSee('value="'.$reason.'"', false);
    }

    expect($response->viewData('reasons'))->toHaveKeys(array_keys(Report::REASONS));
});

test('the product detail page links to the report form', function () {
    $product = Product::factory()->approved()->create();

    $this->actingAs(User::factory()->create())
        ->get(route('products.show', $product->slug))
        ->assertOk()
        ->assertSee(route('reports.products.create', $product), false);
});

test('an authenticated buyer can report a product without changing the listing', function () {
    $reporter = User::factory()->create();
    $product = Product::factory()->approved()->create([
        'title' => 'Reported Product',
        'status' => Product::STATUS_APPROVED,
        'archived_at' => null,
    ]);
    $reason = array_key_first(Report::REASONS);

    $this->actingAs($reporter)
        ->from(route('products.show', $product->slug))
        ->post(route('reports.products.store', $product), [
            'reason' => $reason,
            'explanation' => '  The description does not match the item.  ',
        ])
        ->assertRedirect()
        ->assertSessionHas('status', 'Thank you for helping keep Reuse Marketplace safe. Your report has been received and will be reviewed by our team.');

    $this->assertDatabaseHas('product_reports', [
        'reporter_id' => $reporter->id,
        'product_id' => $product->id,
        'reported_user_id' => null,
        'reason' => $reason,
        'explanation' => 'The description does not match the item.',
        'status' => Report::STATUS_OPEN,
        'open_token' => 'product:'.$product->id,
    ]);

    expect($product->fresh()->status)->toBe(Product::STATUS_APPROVED)
        ->and($product->fresh()->archived_at)->toBeNull();
});

test('a product report requires a valid reason', function (array $payload, string $message) {
    $reporter = User::factory()->create();
    $product = Product::factory()->approved()->create();
    $reason = array_key_first(Report::REASONS);

    $payload = array_merge(['reason' => $reason], $payload);

    $this->actingAs($reporter)
        ->post(route('reports.products.store', $product), $payload)
        ->assertSessionHasErrors('reason', $message);

    $this->assertDatabaseCount('product_reports', 0);
})->with([
    'missing reason' => [['reason' => null], 'Choose a reason for this report.'],
    'unknown reason' => [['reason' => 'not-a-reason'], 'Choose a valid reason.'],
]);

test('a reporter cannot submit a second open report for the same product', function () {
    $reporter = User::factory()->create();
    $product = Product::factory()->approved()->create();
    $payload = ['reason' => Report::REASON_SPAM, 'explanation' => 'Repeated listing.'];

    $this->actingAs($reporter)->post(route('reports.products.store', $product), $payload)->assertRedirect();
    $this->actingAs($reporter)->post(route('reports.products.store', $product), $payload)
        ->assertSessionHasErrors('report', 'You already have an open report for this item.');

    $this->assertDatabaseCount('product_reports', 1);
});

test('an authenticated buyer can report a seller once while the report is open', function () {
    $reporter = User::factory()->create();
    $seller = User::factory()->create(['name' => 'Reportable Seller']);
    $payload = ['reason' => Report::REASON_OTHER, 'explanation' => 'Seller behavior needs review.'];

    $this->actingAs($reporter)
        ->get(route('reports.sellers.create', $seller))
        ->assertOk()
        ->assertViewIs('reports.create')
        ->assertSee('Report seller')
        ->assertSee(route('reports.sellers.store', $seller), false);

    $this->actingAs($reporter)
        ->post(route('reports.sellers.store', $seller), $payload)
        ->assertRedirect()
        ->assertSessionHas('status', 'Thank you for helping keep Reuse Marketplace safe. Your report has been received and will be reviewed by our team.');

    $this->actingAs($reporter)
        ->post(route('reports.sellers.store', $seller), $payload)
        ->assertSessionHasErrors('report', 'You already have an open report for this seller.');

    $this->assertDatabaseCount('product_reports', 1)
        ->assertDatabaseHas('product_reports', [
            'reporter_id' => $reporter->id,
            'product_id' => null,
            'reported_user_id' => $seller->id,
            'reason' => Report::REASON_OTHER,
            'status' => Report::STATUS_OPEN,
            'open_token' => 'seller:'.$seller->id,
        ]);
});

test('a successful product report shows a visible confirmation after the redirect', function () {
    $reporter = User::factory()->create();
    $product = Product::factory()->approved()->create();

    $this->actingAs($reporter)
        ->get(route('reports.products.create', $product))
        ->assertOk();

    $this->actingAs($reporter)
        ->followingRedirects()
        ->post(route('reports.products.store', $product), [
            'reason' => Report::REASON_SPAM,
            'explanation' => 'This listing is duplicated.',
        ])
        ->assertOk()
        ->assertViewHas('hasOpenReport', true)
        ->assertSee(__('Report submitted successfully'))
        ->assertSee(__('Thank you for helping keep Reuse Marketplace safe. Your report has been received and will be reviewed by our team.'))
        ->assertSee(__('Reports are confidential. Reporting does not automatically remove a listing.'))
        ->assertDontSee(__('Submit another report'))
        ->assertSee(__('Back to listing'))
        ->assertSee(route('products.show', $product->slug), false)
        ->assertDontSee('name="reason"', false);
});

test('a successful seller report shows a visible confirmation after the redirect', function () {
    $reporter = User::factory()->create();
    $seller = User::factory()->create();

    $this->actingAs($reporter)
        ->get(route('reports.sellers.create', $seller))
        ->assertOk();

    $this->actingAs($reporter)
        ->followingRedirects()
        ->post(route('reports.sellers.store', $seller), [
            'reason' => Report::REASON_OTHER,
            'explanation' => 'Seller behavior needs review.',
        ])
        ->assertOk()
        ->assertViewHas('hasOpenReport', true)
        ->assertSee(__('Report submitted successfully'))
        ->assertSee(__('Thank you for helping keep Reuse Marketplace safe. Your report has been received and will be reviewed by our team.'))
        ->assertSee(__('Reports are confidential. Reporting does not automatically remove a listing.'))
        ->assertDontSee(__('Submit another report'))
        ->assertSee(__('Back to seller profile'))
        ->assertSee(route('sellers.show', $seller), false)
        ->assertDontSee('name="reason"', false);
});

test('report validation errors remain visible without a success confirmation', function () {
    $reporter = User::factory()->create();
    $product = Product::factory()->approved()->create();

    $this->actingAs($reporter)
        ->get(route('reports.products.create', $product))
        ->assertOk();

    $this->actingAs($reporter)
        ->followingRedirects()
        ->post(route('reports.products.store', $product), [
            'reason' => '',
            'explanation' => '   ',
        ])
        ->assertOk()
        ->assertSee(__('Choose a reason for this report.'))
        ->assertDontSee(__('Report submitted successfully'));
});

test('duplicate product report feedback remains visible without a success confirmation', function () {
    $reporter = User::factory()->create();
    $product = Product::factory()->approved()->create();
    $payload = [
        'reason' => Report::REASON_SPAM,
        'explanation' => 'This listing is duplicated.',
    ];

    $this->actingAs($reporter)
        ->get(route('reports.products.create', $product))
        ->assertOk();

    $this->actingAs($reporter)
        ->post(route('reports.products.store', $product), $payload)
        ->assertRedirect();

    $this->actingAs($reporter)
        ->get(route('reports.products.create', $product))
        ->assertOk();

    $this->actingAs($reporter)
        ->followingRedirects()
        ->post(route('reports.products.store', $product), $payload)
        ->assertOk()
        ->assertViewHas('hasOpenReport', true)
        ->assertSee(__('You already have an open report for this item.'))
        ->assertSee(__('Report already received'))
        ->assertDontSee(__('Report submitted successfully'))
        ->assertDontSee('name="reason"', false);
});

test('duplicate seller report feedback remains visible without a success confirmation', function () {
    $reporter = User::factory()->create();
    $seller = User::factory()->create();
    $payload = [
        'reason' => Report::REASON_OTHER,
        'explanation' => 'Seller behavior needs review.',
    ];

    $this->actingAs($reporter)
        ->get(route('reports.sellers.create', $seller))
        ->assertOk();

    $this->actingAs($reporter)
        ->post(route('reports.sellers.store', $seller), $payload)
        ->assertRedirect();

    $this->actingAs($reporter)
        ->get(route('reports.sellers.create', $seller))
        ->assertOk();

    $this->actingAs($reporter)
        ->followingRedirects()
        ->post(route('reports.sellers.store', $seller), $payload)
        ->assertOk()
        ->assertViewHas('hasOpenReport', true)
        ->assertSee(__('You already have an open report for this seller.'))
        ->assertSee(__('Report already received'))
        ->assertDontSee(__('Report submitted successfully'))
        ->assertDontSee('name="reason"', false);
});

test('an open product report hides the form and links back to the listing', function () {
    $reporter = User::factory()->create();
    $product = Product::factory()->approved()->create();

    Report::factory()->create([
        'reporter_id' => $reporter->id,
        'product_id' => $product->id,
    ]);

    $this->actingAs($reporter)
        ->get(route('reports.products.create', $product))
        ->assertOk()
        ->assertViewIs('reports.create')
        ->assertViewHas('hasOpenReport', true)
        ->assertSee(__('Report already received'))
        ->assertSee(__('Your report has already been received and is awaiting review by our team.'))
        ->assertSee(__('You can submit a new report after the current one has been reviewed.'))
        ->assertSee(__('Back to listing'))
        ->assertSee(route('products.show', $product->slug), false)
        ->assertDontSee('name="reason"', false)
        ->assertDontSee(route('reports.products.store', $product), false);
});

test('an open seller report hides the form and links back to the seller profile', function () {
    $reporter = User::factory()->create();
    $seller = User::factory()->create();

    Report::factory()->forSeller()->create([
        'reporter_id' => $reporter->id,
        'reported_user_id' => $seller->id,
    ]);

    $this->actingAs($reporter)
        ->get(route('reports.sellers.create', $seller))
        ->assertOk()
        ->assertViewIs('reports.create')
        ->assertViewHas('hasOpenReport', true)
        ->assertSee(__('Report already received'))
        ->assertSee(__('Your report has already been received and is awaiting review by our team.'))
        ->assertSee(__('You can submit a new report after the current one has been reviewed.'))
        ->assertSee(__('Back to seller profile'))
        ->assertSee(route('sellers.show', $seller), false)
        ->assertDontSee('name="reason"', false)
        ->assertDontSee(route('reports.sellers.store', $seller), false);
});

test('a reviewed report reopens the form without the open report panel', function () {
    $reporter = User::factory()->create();
    $product = Product::factory()->approved()->create();

    Report::factory()->reviewed()->create([
        'reporter_id' => $reporter->id,
        'product_id' => $product->id,
    ]);

    $this->actingAs($reporter)
        ->get(route('reports.products.create', $product))
        ->assertOk()
        ->assertViewHas('hasOpenReport', false)
        ->assertDontSee(__('Report already received'))
        ->assertSee('name="reason"', false)
        ->assertSee(route('reports.products.store', $product), false);
});

test('an open report from another reporter does not hide the form', function () {
    $reporter = User::factory()->create();
    $product = Product::factory()->approved()->create();

    Report::factory()->create(['product_id' => $product->id]);

    $this->actingAs($reporter)
        ->get(route('reports.products.create', $product))
        ->assertOk()
        ->assertViewHas('hasOpenReport', false)
        ->assertDontSee(__('Report already received'))
        ->assertSee('name="reason"', false);
});

test('report scopes and duplicate detection follow the open status', function () {
    $reporter = User::factory()->create();
    $product = Product::factory()->approved()->create();
    $seller = User::factory()->create();

    $openProductReport = Report::factory()->create([
        'reporter_id' => $reporter->id,
        'product_id' => $product->id,
    ]);
    $reviewedProductReport = Report::factory()->reviewed()->create([
        'reporter_id' => $reporter->id,
        'product_id' => $product->id,
    ]);
    $openSellerReport = Report::factory()->forSeller()->create([
        'reporter_id' => $reporter->id,
        'reported_user_id' => $seller->id,
    ]);

    expect(Report::open()->pluck('id')->all())
        ->toContain($openProductReport->id, $openSellerReport->id)
        ->not->toContain($reviewedProductReport->id);

    expect(Report::reviewed()->pluck('id')->all())->toBe([$reviewedProductReport->id])
        ->and(Report::hasOpenReportFor($reporter, $product))->toBeTrue()
        ->and(Report::hasOpenReportFor($reporter, $seller))->toBeTrue()
        ->and(Report::hasOpenReportFor(User::factory()->create(), $product))->toBeFalse();

    $reviewedProductReport->update(['status' => Report::STATUS_REVIEWED]);

    $openProductReport->update(['status' => Report::STATUS_REVIEWED]);

    expect(Report::hasOpenReportFor($reporter, $product))->toBeFalse();
});

test('non admin users cannot access or review admin reports', function (string $method, string $routeName) {
    $user = User::factory()->create();
    $report = Report::factory()->create();

    $url = in_array($routeName, ['admin.reports.show', 'admin.reports.review', 'admin.reports.dismiss', 'admin.reports.archive'], true)
        ? route($routeName, $report)
        : route($routeName);

    $this->actingAs($user)
        ->{$method}($url, ['resolution' => Report::RESOLUTION_REVIEWED])
        ->assertForbidden();
})->with([
    'queue' => ['get', 'admin.reports.index'],
    'detail' => ['get', 'admin.reports.show'],
    'review' => ['post', 'admin.reports.review'],
    'dismiss' => ['post', 'admin.reports.dismiss'],
    'archive' => ['post', 'admin.reports.archive'],
]);

test('the admin report queue displays status filters and filters reports by status', function () {
    $admin = User::factory()->admin()->create();

    $openProduct = Product::factory()->approved()->create(['title' => 'Open Report Product']);
    $reviewedSeller = User::factory()->create(['name' => 'Reviewed Report Seller']);

    Report::factory()->create([
        'product_id' => $openProduct->id,
        'reason' => Report::REASON_SPAM,
    ]);
    Report::factory()->reviewed()->forSeller()->create([
        'reported_user_id' => $reviewedSeller->id,
        'reason' => Report::REASON_OTHER,
    ]);

    $this->actingAs($admin)
        ->get(route('admin.reports.index'))
        ->assertOk()
        ->assertViewIs('admin.reports.index')
        ->assertSee('All')
        ->assertSee('Open')
        ->assertSee('Reviewed')
        ->assertSee('All reasons')
        ->assertSee('Outcome')
        ->assertSee('Open Report Product')
        ->assertSee('Reviewed Report Seller');

    $this->actingAs($admin)
        ->get(route('admin.reports.index', ['status' => Report::STATUS_OPEN]))
        ->assertOk()
        ->assertSee('Open Report Product')
        ->assertDontSee('Reviewed Report Seller');

    $this->actingAs($admin)
        ->get(route('admin.reports.index', ['status' => Report::STATUS_REVIEWED]))
        ->assertOk()
        ->assertSee('Reviewed Report Seller')
        ->assertDontSee('Open Report Product');
});

test('the admin report detail exposes resolution choices and a reviewer note', function () {
    $admin = User::factory()->admin()->create();
    $report = Report::factory()->create(['reason' => Report::REASON_COUNTERFEIT]);

    $response = $this->actingAs($admin)
        ->get(route('admin.reports.show', $report))
        ->assertOk()
        ->assertViewIs('admin.reports.show')
        ->assertViewHas('report')
        ->assertSee('name="resolution"', false)
        ->assertSee('name="note"', false)
        ->assertSee('name="confirm_review"', false)
        ->assertSee(__('Internal review reason'))
        ->assertSee(__('Confirm this review decision and reason are correct.'))
        ->assertSee(__('Dismiss this report?'))
        ->assertSee(__('Dismiss reason'))
        ->assertSee(__('Confirm this dismissal and reason are correct.'))
        ->assertSee(route('admin.reports.dismiss', $report), false)
        ->assertSee('name="dismiss_reason"', false)
        ->assertSee('name="confirm_dismiss"', false)
        ->assertSee(route('admin.reports.review', $report), false);

    foreach (array_keys(Report::RESOLUTIONS) as $resolution) {
        $response->assertSee('value="'.$resolution.'"', false);
    }
});

test('the admin report detail shows reported product context from preloaded relationships', function () {
    $admin = User::factory()->admin()->create();
    $seller = User::factory()->create(['name' => 'Detailed Report Seller']);
    $category = Category::factory()->create(['name' => 'Detailed Report Category']);
    $product = Product::factory()
        ->for($seller, 'seller')
        ->for($category, 'category')
        ->approved()
        ->create([
            'title' => 'Detailed Report Lamp',
            'description' => 'Detailed reported description.',
            'condition' => Product::CONDITION_GOOD,
            'price_minor' => 12345,
        ]);
    ProductImage::factory()->for($product)->create(['sort_order' => 1]);
    $report = Report::factory()->create(['product_id' => $product->id]);

    $this->actingAs($admin)
        ->get(route('admin.reports.show', $report))
        ->assertOk()
        ->assertSee(__('Reported product details'))
        ->assertSee(__('Listing status'))
        ->assertSee(__('Approved'))
        ->assertSee('Detailed Report Seller')
        ->assertSee('Detailed Report Category')
        ->assertSee('Good')
        ->assertSee('Detailed reported description.')
        ->assertSee('View image 1', false);
});

test('an admin review records the decision without archiving the reported product', function () {
    $admin = User::factory()->admin()->create();
    $product = Product::factory()->approved()->create([
        'status' => Product::STATUS_APPROVED,
        'archived_at' => null,
    ]);
    $report = Report::factory()->create(['product_id' => $product->id]);

    $response = $this->actingAs($admin)
        ->post(route('admin.reports.review', $report), [
            'resolution' => Report::RESOLUTION_ACTION_TAKEN,
            'note' => '  Seller was asked to update the listing.  ',
            'confirm_review' => '1',
        ]);

    $response->assertRedirect(route('admin.reports.show', $report))
        ->assertSessionHas('status', 'Report marked as reviewed.');

    $this->assertDatabaseHas('product_reports', [
        'id' => $report->id,
        'status' => Report::STATUS_REVIEWED,
        'resolution' => Report::RESOLUTION_ACTION_TAKEN,
        'review_note' => 'Seller was asked to update the listing.',
        'reviewed_by' => $admin->id,
    ]);

    expect($report->fresh()->reviewed_at)->not->toBeNull()
        ->and($report->fresh()->open_token)->toBeNull()
        ->and($product->fresh()->status)->toBe(Product::STATUS_APPROVED)
        ->and($product->fresh()->archived_at)->toBeNull();
});

test('dismissing a report records a dismissed outcome without changing the product', function () {
    $admin = User::factory()->admin()->create();
    $reporter = User::factory()->create();
    $product = Product::factory()->approved()->create([
        'status' => Product::STATUS_APPROVED,
        'archived_at' => null,
    ]);
    $report = Report::factory()->create([
        'reporter_id' => $reporter->id,
        'product_id' => $product->id,
    ]);

    Notification::fake();

    $this->actingAs($admin)
        ->post(route('admin.reports.dismiss', $report), [
            'dismiss_reason' => '  The listing matched its description after inspection.  ',
            'confirm_dismiss' => '1',
        ])
        ->assertRedirect(route('admin.reports.show', $report))
        ->assertSessionHas('status', 'Report dismissed. No listing changes were made.');

    $this->assertDatabaseHas('product_reports', [
        'id' => $report->id,
        'status' => Report::STATUS_REVIEWED,
        'resolution' => Report::RESOLUTION_DISMISSED,
        'review_note' => 'The listing matched its description after inspection.',
        'reviewed_by' => $admin->id,
        'open_token' => null,
    ]);

    expect($report->fresh()->reviewed_at)->not->toBeNull()
        ->and($product->fresh()->status)->toBe(Product::STATUS_APPROVED)
        ->and($product->fresh()->archived_at)->toBeNull();

    Notification::assertSentToTimes($reporter, ReportReviewedNotification::class, 1);
    Notification::assertNotSentTo($admin, ReportReviewedNotification::class);
});

test('a dismissed report cannot be dismissed again', function () {
    $admin = User::factory()->admin()->create();
    $report = Report::factory()->create();

    $this->actingAs($admin)
        ->post(route('admin.reports.dismiss', $report), [
            'dismiss_reason' => 'The report did not identify a policy violation.',
            'confirm_dismiss' => '1',
        ])
        ->assertRedirect(route('admin.reports.show', $report));

    $this->actingAs($admin)
        ->post(route('admin.reports.dismiss', $report), [
            'dismiss_reason' => 'A second administrator disagrees with the decision.',
            'confirm_dismiss' => '1',
        ])
        ->assertSessionHas('error', 'Another administrator has already reviewed this report.');

    expect($report->fresh()->review_note)->toBe('The report did not identify a policy violation.')
        ->and($report->fresh()->resolution)->toBe(Report::RESOLUTION_DISMISSED);
});

test('dismissing a report requires a meaningful dismissal reason', function (array $payload, string $message) {
    $admin = User::factory()->admin()->create();
    $report = Report::factory()->create();

    $payload = array_merge([
        'dismiss_reason' => 'The report did not identify a policy violation.',
        'confirm_dismiss' => '1',
    ], $payload);

    $this->actingAs($admin)
        ->post(route('admin.reports.dismiss', $report), $payload)
        ->assertSessionHasErrors('dismiss_reason', $message);

    expect($report->fresh()->status)->toBe(Report::STATUS_OPEN)
        ->and($report->fresh()->review_note)->toBeNull();
})->with([
    'missing reason' => [['dismiss_reason' => ''], 'Enter a dismissal reason.'],
    'short reason' => [['dismiss_reason' => 'No issue'], 'The dismissal reason must be at least 10 characters.'],
]);

test('dismissing a report requires explicit confirmation', function () {
    $admin = User::factory()->admin()->create();
    $report = Report::factory()->create();

    $this->actingAs($admin)
        ->post(route('admin.reports.dismiss', $report), [
            'dismiss_reason' => 'The report did not identify a policy violation.',
        ])
        ->assertSessionHasErrors('confirm_dismiss', 'Confirm the dismissal before submitting.');

    expect($report->fresh()->status)->toBe(Report::STATUS_OPEN)
        ->and($report->fresh()->reviewed_by)->toBeNull();
});

test('a reporter can report the same product again after the original report is reviewed', function () {
    $reporter = User::factory()->create();
    $admin = User::factory()->admin()->create();
    $product = Product::factory()->approved()->create();
    $originalReport = Report::factory()->create([
        'reporter_id' => $reporter->id,
        'product_id' => $product->id,
    ]);

    $this->actingAs($admin)
        ->post(route('admin.reports.review', $originalReport), [
            'resolution' => Report::RESOLUTION_REVIEWED,
            'note' => 'Reviewed the duplicate listing report.',
            'confirm_review' => '1',
        ])
        ->assertRedirect(route('admin.reports.show', $originalReport));

    $this->actingAs($reporter)
        ->post(route('reports.products.store', $product), [
            'reason' => Report::REASON_SPAM,
            'explanation' => 'This listing is still duplicated.',
        ])
        ->assertRedirect()
        ->assertSessionHas('status', 'Thank you for helping keep Reuse Marketplace safe. Your report has been received and will be reviewed by our team.');

    $newReport = Report::query()
        ->where('reporter_id', $reporter->id)
        ->where('product_id', $product->id)
        ->where('status', Report::STATUS_OPEN)
        ->firstOrFail();

    $this->assertDatabaseCount('product_reports', 2)
        ->assertDatabaseHas('product_reports', [
            'id' => $originalReport->id,
            'reporter_id' => $reporter->id,
            'product_id' => $product->id,
            'status' => Report::STATUS_REVIEWED,
            'open_token' => null,
        ])
        ->assertDatabaseHas('product_reports', [
            'id' => $newReport->id,
            'reporter_id' => $reporter->id,
            'product_id' => $product->id,
            'status' => Report::STATUS_OPEN,
            'open_token' => 'product:'.$product->id,
        ]);

    expect($newReport->id)->not->toBe($originalReport->id);
});

test('an admin review requires a valid resolution and cannot be repeated', function () {
    $admin = User::factory()->admin()->create();
    $report = Report::factory()->create();

    $this->actingAs($admin)
        ->post(route('admin.reports.review', $report), [
            'resolution' => '',
            'note' => 'Checked the report details carefully.',
            'confirm_review' => '1',
        ])
        ->assertSessionHasErrors('resolution', 'Choose a resolution.');

    expect($report->fresh()->status)->toBe(Report::STATUS_OPEN);

    $this->actingAs($admin)
        ->post(route('admin.reports.review', $report), [
            'resolution' => Report::RESOLUTION_DISMISSED,
            'note' => 'The listing matched the description after inspection.',
            'confirm_review' => '1',
        ])
        ->assertRedirect(route('admin.reports.show', $report));

    $this->actingAs($admin)
        ->post(route('admin.reports.review', $report), [
            'resolution' => Report::RESOLUTION_REVIEWED,
            'note' => 'A competing administrator tried to overwrite this decision.',
            'confirm_review' => '1',
        ])
        ->assertSessionHas('error', 'Another administrator has already reviewed this report.');

    expect($report->fresh()->resolution)->toBe(Report::RESOLUTION_DISMISSED)
        ->and($report->fresh()->review_note)->toBe('The listing matched the description after inspection.');
});

test('an admin review requires a meaningful internal reason', function (array $payload, string $message) {
    $admin = User::factory()->admin()->create();
    $report = Report::factory()->create();

    $payload = array_merge([
        'resolution' => Report::RESOLUTION_REVIEWED,
        'note' => 'Checked the report details carefully.',
        'confirm_review' => '1',
    ], $payload);

    $this->actingAs($admin)
        ->post(route('admin.reports.review', $report), $payload)
        ->assertSessionHasErrors('note', $message);

    expect($report->fresh()->status)->toBe(Report::STATUS_OPEN)
        ->and($report->fresh()->review_note)->toBeNull();
})->with([
    'missing reason' => [['note' => ''], 'Enter a review reason.'],
    'short reason' => [['note' => 'Too short'], 'The review reason must be at least 10 characters.'],
]);

test('an admin review requires explicit confirmation', function () {
    $admin = User::factory()->admin()->create();
    $report = Report::factory()->create();

    $this->actingAs($admin)
        ->post(route('admin.reports.review', $report), [
            'resolution' => Report::RESOLUTION_REVIEWED,
            'note' => 'Checked the report details carefully.',
        ])
        ->assertSessionHasErrors('confirm_review', 'Confirm the review before submitting.');

    expect($report->fresh()->status)->toBe(Report::STATUS_OPEN);
});

test('archived admins cannot access or review admin reports', function (string $method, string $routeName) {
    $admin = User::factory()->admin()->archived()->create();
    $report = Report::factory()->create();

    $url = in_array($routeName, ['admin.reports.show', 'admin.reports.review', 'admin.reports.dismiss', 'admin.reports.archive'], true)
        ? route($routeName, $report)
        : route($routeName);

    $this->actingAs($admin)
        ->{$method}($url, [
            'resolution' => Report::RESOLUTION_REVIEWED,
            'note' => 'Checked the report details carefully.',
            'confirm_review' => '1',
        ])
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors('email', __('auth.archived'));

    $this->assertGuest();

    expect($report->fresh()->status)->toBe(Report::STATUS_OPEN)
        ->and($report->fresh()->reviewed_by)->toBeNull();
})->with([
    'queue' => ['get', 'admin.reports.index'],
    'detail' => ['get', 'admin.reports.show'],
    'review' => ['post', 'admin.reports.review'],
    'dismiss' => ['post', 'admin.reports.dismiss'],
    'archive' => ['post', 'admin.reports.archive'],
]);

test('the admin report detail offers an archive form for eligible product reports', function () {
    $admin = User::factory()->admin()->create();
    $product = Product::factory()->approved()->create(['title' => 'Archive Form Lamp']);
    $report = Report::factory()->create(['product_id' => $product->id]);

    $this->actingAs($admin)
        ->get(route('admin.reports.show', $report))
        ->assertOk()
        ->assertSee(__('Archive this reported listing?'))
        ->assertSee(__('Confirm this archive action and reason are correct.'))
        ->assertSee(route('admin.reports.archive', $report), false)
        ->assertSee('name="reason"', false)
        ->assertSee('name="confirm_archive"', false);
});

test('archiving a reported listing records provenance preserves history and notifies the reporter', function () {
    $admin = User::factory()->admin()->create(['name' => 'Archive Moderator']);
    $seller = User::factory()->create();
    $reporter = User::factory()->create();
    $buyer = User::factory()->create();
    $product = Product::factory()
        ->for($seller, 'seller')
        ->approved()
        ->create(['title' => 'Reported Provenance Lamp']);
    $order = Order::factory()->for($buyer, 'buyer')->completed()->create();
    $orderItem = OrderItem::factory()->for($order)->for($product, 'product')->create();
    $report = Report::factory()->create([
        'reporter_id' => $reporter->id,
        'product_id' => $product->id,
    ]);

    Notification::fake();

    $this->actingAs($admin)
        ->post(route('admin.reports.archive', $report), [
            'reason' => '  Listing violates the prohibited item policy.  ',
            'confirm_archive' => '1',
        ])
        ->assertRedirect(route('admin.reports.show', $report))
        ->assertSessionHas('status', 'Listing archived from report.');

    expect($product->fresh()->isArchived())->toBeTrue()
        ->and($product->fresh()->status)->toBe(Product::STATUS_APPROVED)
        ->and(OrderItem::query()->whereKey($orderItem->id)->exists())->toBeTrue()
        ->and($report->fresh()->status)->toBe(Report::STATUS_REVIEWED)
        ->and($report->fresh()->resolution)->toBe(Report::RESOLUTION_ACTION_TAKEN)
        ->and($report->fresh()->review_note)->toBe('Listing violates the prohibited item policy.')
        ->and($report->fresh()->open_token)->toBeNull();

    $event = SellerArchiveEvent::query()->where('seller_id', $seller->id)->firstOrFail();

    expect($event->action)->toBe(SellerArchiveEvent::ACTION_ARCHIVE)
        ->and($event->actor_id)->toBe($admin->id)
        ->and($event->reason)->toBe('Listing violates the prohibited item policy.')
        ->and($event->listings_affected)->toBe(1)
        ->and($event->listings_restored)->toBe(0)
        ->and($event->metadata)->toBe([
            'scope' => 'listing',
            'product_ids' => [$product->id],
            'report_id' => $report->id,
            'source' => 'report',
        ]);

    Notification::assertSentToTimes($reporter, ReportReviewedNotification::class, 1);
    Notification::assertNotSentTo($admin, ReportReviewedNotification::class);
});

test('archiving from a report requires a meaningful reason and confirmation', function () {
    $admin = User::factory()->admin()->create();
    $product = Product::factory()->approved()->create();
    $report = Report::factory()->create(['product_id' => $product->id]);

    $this->actingAs($admin)
        ->post(route('admin.reports.archive', $report), [
            'reason' => '   ',
        ])
        ->assertSessionHasErrors(['reason', 'confirm_archive']);

    expect($product->fresh()->isArchived())->toBeFalse()
        ->and($report->fresh()->status)->toBe(Report::STATUS_OPEN)
        ->and(SellerArchiveEvent::query()->count())->toBe(0);
});

test('seller reports and ineligible product reports cannot archive a listing', function () {
    $admin = User::factory()->admin()->create();
    $sellerReport = Report::factory()->forSeller()->create();
    $rejectedProduct = Product::factory()->rejected()->create();
    $rejectedReport = Report::factory()->create(['product_id' => $rejectedProduct->id]);

    $this->actingAs($admin)
        ->post(route('admin.reports.archive', $sellerReport), [
            'reason' => 'Seller account needs review by the moderation team.',
            'confirm_archive' => '1',
        ])
        ->assertSessionHas('error', 'Only product reports can archive a listing.');

    $this->actingAs($admin)
        ->post(route('admin.reports.archive', $rejectedReport), [
            'reason' => 'This rejected listing was reported again by mistake.',
            'confirm_archive' => '1',
        ])
        ->assertSessionHas('error', 'Only pending or approved listings can be deleted.');

    expect($rejectedProduct->fresh()->isArchived())->toBeFalse()
        ->and(SellerArchiveEvent::query()->count())->toBe(0);
});
