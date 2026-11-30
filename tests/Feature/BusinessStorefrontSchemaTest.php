<?php

use App\Models\BusinessStorefront;
use App\Models\SellerVerification;
use App\Models\SellerVerificationDocument;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('factories create valid storefronts verifications and documents', function () {
    $storefront = BusinessStorefront::factory()->create();
    $verification = SellerVerification::factory()->create();
    $document = SellerVerificationDocument::factory()->for($verification)->create();

    expect($storefront->business_name)->not->toBeEmpty()
        ->and($storefront->city_region)->not->toBeEmpty()
        ->and($verification->status)->toBe(SellerVerification::STATUS_UNVERIFIED)
        ->and($document->document_type)->not->toBeEmpty()
        ->and(str_starts_with((string) $document->private_path, 'seller-verifications/'))->toBeTrue();

    expect(Schema::getColumnListing('seller_verification_documents'))
        ->not->toContain('content')
        ->not->toContain('contents');

    $this->assertDatabaseHas('business_storefronts', [
        'id' => $storefront->id,
        'seller_id' => $storefront->seller_id,
    ]);
    $this->assertDatabaseHas('seller_verifications', [
        'id' => $verification->id,
        'seller_id' => $verification->seller_id,
    ]);
    $this->assertDatabaseHas('seller_verification_documents', [
        'id' => $document->id,
        'seller_verification_id' => $verification->id,
    ]);
});

test('seller relationships expose the storefront and verification', function () {
    $seller = User::factory()->create();
    $storefront = BusinessStorefront::factory()->for($seller, 'seller')->create();
    $verification = SellerVerification::factory()->for($seller, 'seller')->create();

    expect($seller->businessStorefront->is($storefront))->toBeTrue()
        ->and($seller->sellerVerification->is($verification))->toBeTrue()
        ->and($storefront->seller->is($seller))->toBeTrue()
        ->and($verification->seller->is($seller))->toBeTrue();
});

test('a seller can have only one storefront and one verification', function () {
    $seller = User::factory()->create();

    BusinessStorefront::factory()->for($seller, 'seller')->create();
    SellerVerification::factory()->for($seller, 'seller')->create();

    expect(fn () => BusinessStorefront::factory()->for($seller, 'seller')->create())
        ->toThrow(QueryException::class);
    expect(fn () => SellerVerification::factory()->for($seller, 'seller')->create())
        ->toThrow(QueryException::class);

    $this->assertDatabaseCount('business_storefronts', 1);
    $this->assertDatabaseCount('seller_verifications', 1);
});

test('verification status helpers and factory states behave as expected', function () {
    $unverified = SellerVerification::factory()->create();
    $pending = SellerVerification::factory()->pending()->create();
    $verified = SellerVerification::factory()->verifiedBusiness()->create();
    $rejected = SellerVerification::factory()->rejectedApplication()->create();
    $suspended = SellerVerification::factory()->suspended()->create();

    expect($unverified->status)->toBe(SellerVerification::STATUS_UNVERIFIED)
        ->and($unverified->isUnverified())->toBeTrue()
        ->and($unverified->isVerifiedBusiness())->toBeFalse()
        ->and($pending->status)->toBe(SellerVerification::STATUS_PENDING)
        ->and($pending->isPending())->toBeTrue()
        ->and($pending->submitted_at)->not->toBeNull()
        ->and($pending->isVerifiedBusiness())->toBeFalse()
        ->and($verified->status)->toBe(SellerVerification::STATUS_VERIFIED)
        ->and($verified->isVerifiedBusiness())->toBeTrue()
        ->and($verified->reviewed_at)->not->toBeNull()
        ->and($verified->reviewer)->not->toBeNull()
        ->and($rejected->status)->toBe(SellerVerification::STATUS_REJECTED)
        ->and($rejected->isRejected())->toBeTrue()
        ->and($rejected->rejection_reason)->not->toBeEmpty()
        ->and($rejected->isVerifiedBusiness())->toBeFalse()
        ->and($suspended->status)->toBe(SellerVerification::STATUS_SUSPENDED)
        ->and($suspended->isSuspended())->toBeTrue()
        ->and($suspended->isVerifiedBusiness())->toBeFalse();
});

test('a user is a verified business only when verification status is verified', function () {
    $seller = User::factory()->create();

    expect($seller->isVerifiedBusiness())->toBeFalse();

    SellerVerification::factory()->for($seller, 'seller')->verifiedBusiness()->create();

    expect($seller->fresh()->isVerifiedBusiness())->toBeTrue();
});

test('documents and reviewer relationships resolve correctly', function () {
    $reviewer = User::factory()->admin()->create();
    $verification = SellerVerification::factory()->verifiedBusiness()->create([
        'reviewed_by' => $reviewer->id,
    ]);
    $documents = SellerVerificationDocument::factory()->count(2)->for($verification)->create();

    expect($verification->documents)->toHaveCount(2)
        ->and($verification->reviewer->is($reviewer))->toBeTrue()
        ->and($documents->first()->sellerVerification->is($verification))->toBeTrue();
});

test('foreign keys cascade or null as configured', function () {
    $driver = DB::connection()->getDriverName();

    if (! in_array($driver, ['sqlite', 'mysql'], true)) {
        $this->markTestSkipped("Foreign key integrity assertions require sqlite or mysql, got {$driver}.");
    }

    $seller = User::factory()->create();
    $storefront = BusinessStorefront::factory()->for($seller, 'seller')->create();
    $verification = SellerVerification::factory()->for($seller, 'seller')->create();
    $document = SellerVerificationDocument::factory()->for($verification)->create();

    $seller->delete();

    $this->assertDatabaseMissing('business_storefronts', ['id' => $storefront->id]);
    $this->assertDatabaseMissing('seller_verifications', ['id' => $verification->id]);
    $this->assertDatabaseMissing('seller_verification_documents', ['id' => $document->id]);

    $reviewer = User::factory()->admin()->create();
    $reviewed = SellerVerification::factory()->create(['reviewed_by' => $reviewer->id]);

    $reviewer->delete();

    expect($reviewed->fresh()->reviewed_by)->toBeNull();
});
