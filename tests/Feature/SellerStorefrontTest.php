<?php

use App\Models\BusinessStorefront;
use App\Models\SellerVerification;
use App\Models\SellerVerificationDocument;
use App\Models\SellerVerificationSubmission;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function (): void {
    Storage::fake('local');
    Storage::fake('verification_documents');
});

function validStorefrontPayload(array $overrides = []): array
{
    return array_merge([
        'business_name' => 'Acme Reuse Shop',
        'description' => 'Quality refurbished goods.',
        'city_region' => 'Addis Ababa',
    ], $overrides);
}

function validVerificationPayload(array $overrides = []): array
{
    return array_merge([
        'document_types' => [SellerVerificationDocument::TYPE_BUSINESS_REGISTRATION_CERTIFICATE],
        'documents' => [UploadedFile::fake()->create('certificate.pdf', 200, 'application/pdf')],
    ], $overrides);
}

test('guests are redirected from seller storefront routes', function (): void {
    $document = SellerVerificationDocument::factory()->create();

    $this->get(route('seller.storefront.edit'))->assertRedirect(route('login'));
    $this->put(route('seller.storefront.update'), validStorefrontPayload())->assertRedirect(route('login'));
    $this->post(route('seller.storefront.verification.submit'), validVerificationPayload())->assertRedirect(route('login'));
    $this->get(route('seller.storefront.logo.show'))->assertRedirect(route('login'));
    $this->get(route('seller.storefront.verification.documents.show', $document))->assertRedirect(route('login'));
});

test('seller can create and update their own storefront', function (): void {
    $seller = User::factory()->create();

    $this->actingAs($seller)
        ->put(route('seller.storefront.update'), validStorefrontPayload())
        ->assertRedirect(route('seller.storefront.edit'))
        ->assertSessionHas('status', __('Business storefront saved.'));

    $storefront = BusinessStorefront::query()->where('seller_id', $seller->id)->firstOrFail();

    expect($storefront->business_name)->toBe('Acme Reuse Shop')
        ->and($storefront->city_region)->toBe('Addis Ababa')
        ->and($storefront->description)->toBe('Quality refurbished goods.');

    $this->actingAs($seller)
        ->put(route('seller.storefront.update'), validStorefrontPayload([
            'business_name' => 'Acme Updated',
            'city_region' => 'Adama',
            'description' => 'Updated description.',
        ]))
        ->assertRedirect(route('seller.storefront.edit'));

    $storefront->refresh();

    expect($storefront->business_name)->toBe('Acme Updated')
        ->and($storefront->city_region)->toBe('Adama')
        ->and(BusinessStorefront::query()->where('seller_id', $seller->id)->count())->toBe(1);
});

test('storefront validation rejects invalid fields and logo', function (): void {
    $seller = User::factory()->create();

    $this->actingAs($seller)
        ->put(route('seller.storefront.update'), validStorefrontPayload([
            'business_name' => '',
            'city_region' => '',
            'description' => str_repeat('a', 2001),
            'logo' => UploadedFile::fake()->create('logo.pdf', 100, 'application/pdf'),
        ]))
        ->assertSessionHasErrors(['business_name', 'city_region', 'description', 'logo']);

    $this->actingAs($seller)
        ->put(route('seller.storefront.update'), validStorefrontPayload([
            'logo' => UploadedFile::fake()->create('logo.jpg', 2049, 'image/jpeg'),
        ]))
        ->assertSessionHasErrors(['logo']);
});

test('storefront logo is stored privately and served only to owner', function (): void {
    $seller = User::factory()->create();
    $otherSeller = User::factory()->create();

    $this->actingAs($seller)
        ->put(route('seller.storefront.update'), validStorefrontPayload([
            'logo' => UploadedFile::fake()->create('logo.jpg', 100, 'image/jpeg'),
        ]))
        ->assertRedirect(route('seller.storefront.edit'));

    $storefront = $seller->businessStorefront()->firstOrFail();

    expect($storefront->logo_path)->not->toBeNull();
    Storage::disk('local')->assertExists($storefront->logo_path);
    Storage::disk('public')->assertMissing($storefront->logo_path);

    $response = $this->actingAs($seller)
        ->get(route('seller.storefront.logo.show'))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    expect((string) $response->headers->get('Cache-Control'))->toContain('no-store')
        ->and((string) $response->headers->get('Cache-Control'))->toContain('private');

    $this->actingAs($otherSeller)
        ->get(route('seller.storefront.logo.show'))
        ->assertNotFound();
});

test('seller can submit a valid initial verification application', function (): void {
    $seller = User::factory()->create();
    BusinessStorefront::factory()->for($seller, 'seller')->create();

    $this->actingAs($seller)
        ->post(route('seller.storefront.verification.submit'), validVerificationPayload())
        ->assertRedirect(route('seller.storefront.edit'))
        ->assertSessionHas('status', __('Verification application submitted for review.'));

    $verification = SellerVerification::query()->where('seller_id', $seller->id)->firstOrFail();
    $submission = SellerVerificationSubmission::query()->where('seller_verification_id', $verification->id)->firstOrFail();

    expect($verification->status)->toBe(SellerVerification::STATUS_PENDING)
        ->and($verification->submitted_at)->not->toBeNull()
        ->and($verification->reviewed_at)->toBeNull()
        ->and($verification->reviewed_by)->toBeNull()
        ->and($verification->rejection_reason)->toBeNull()
        ->and($submission->status)->toBe(SellerVerificationSubmission::STATUS_PENDING);

    $document = SellerVerificationDocument::query()->where('seller_verification_submission_id', $submission->id)->firstOrFail();

    Storage::disk('verification_documents')->assertExists($document->private_path);
    Storage::disk('public')->assertMissing($document->private_path);
});

test('verification submission validates documents and storefront requirement', function (): void {
    $seller = User::factory()->create();

    $this->actingAs($seller)
        ->post(route('seller.storefront.verification.submit'), validVerificationPayload())
        ->assertSessionHasErrors(['storefront']);

    BusinessStorefront::factory()->for($seller, 'seller')->create();

    $this->actingAs($seller)
        ->post(route('seller.storefront.verification.submit'), [
            'document_types' => ['invalid_type'],
            'documents' => [UploadedFile::fake()->create('note.txt', 10, 'text/plain')],
        ])
        ->assertSessionHasErrors(['document_types.0', 'documents.0']);

    $this->actingAs($seller)
        ->post(route('seller.storefront.verification.submit'), [
            'document_types' => [SellerVerificationDocument::TYPE_BUSINESS_LICENCE],
            'documents' => [UploadedFile::fake()->create('big.pdf', 5121, 'application/pdf')],
        ])
        ->assertSessionHasErrors(['documents.0']);

    $tooManyTypes = array_fill(0, 6, SellerVerificationDocument::TYPE_ALTERNATIVE_EVIDENCE);
    $tooManyFiles = array_map(fn (int $i): UploadedFile => UploadedFile::fake()->create("doc{$i}.pdf", 100, 'application/pdf'), range(1, 6));

    $this->actingAs($seller)
        ->post(route('seller.storefront.verification.submit'), [
            'document_types' => $tooManyTypes,
            'documents' => $tooManyFiles,
        ])
        ->assertSessionHasErrors(['document_types', 'documents']);

    $this->actingAs($seller)
        ->post(route('seller.storefront.verification.submit'), [
            'document_types' => [],
            'documents' => [],
        ])
        ->assertSessionHasErrors(['document_types', 'documents']);
});

test('owner can access verification documents but other sellers cannot', function (): void {
    $seller = User::factory()->create();
    $otherSeller = User::factory()->create();
    $verification = SellerVerification::factory()->for($seller, 'seller')->pending()->create();
    $submission = SellerVerificationSubmission::factory()->for($verification, 'sellerVerification')->create();
    $path = 'seller-verifications/'.$seller->id.'/'.$verification->id.'/'.Str::uuid().'.pdf';
    Storage::disk('verification_documents')->put($path, '%PDF-1.4 test');

    $document = SellerVerificationDocument::factory()->for($verification, 'sellerVerification')->create([
        'seller_verification_submission_id' => $submission->id,
        'private_path' => $path,
        'original_name' => 'evidence.pdf',
    ]);

    $response = $this->actingAs($seller)
        ->get(route('seller.storefront.verification.documents.show', $document))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    expect((string) $response->headers->get('Cache-Control'))->toContain('no-store')
        ->and((string) $response->headers->get('Cache-Control'))->toContain('private');

    $this->actingAs($otherSeller)
        ->get(route('seller.storefront.verification.documents.show', $document))
        ->assertNotFound();
});

test('rejected seller can resubmit and history is preserved', function (): void {
    $seller = User::factory()->create();
    $reviewer = User::factory()->admin()->create();
    BusinessStorefront::factory()->for($seller, 'seller')->create();
    $verification = SellerVerification::factory()->for($seller, 'seller')->create([
        'status' => SellerVerification::STATUS_REJECTED,
        'submitted_at' => now()->subDays(3),
        'reviewed_at' => now()->subDay(),
        'reviewed_by' => $reviewer->id,
        'rejection_reason' => 'Old reason',
    ]);
    $oldSubmission = SellerVerificationSubmission::factory()->for($verification, 'sellerVerification')->create([
        'status' => SellerVerificationSubmission::STATUS_REJECTED,
        'submitted_at' => now()->subDays(3),
        'reviewed_at' => now()->subDay(),
        'reviewed_by' => $reviewer->id,
        'rejection_reason' => 'Old reason',
    ]);
    $oldPath = 'seller-verifications/'.$seller->id.'/'.$verification->id.'/'.Str::uuid().'.pdf';
    Storage::disk('verification_documents')->put($oldPath, '%PDF-1.4 old');
    SellerVerificationDocument::factory()->for($verification, 'sellerVerification')->create([
        'seller_verification_submission_id' => $oldSubmission->id,
        'private_path' => $oldPath,
        'original_name' => 'old.pdf',
    ]);

    $this->actingAs($seller)
        ->post(route('seller.storefront.verification.submit'), [
            'document_types' => [SellerVerificationDocument::TYPE_ALTERNATIVE_EVIDENCE],
            'documents' => [UploadedFile::fake()->create('new-evidence.pdf', 200, 'application/pdf')],
        ])
        ->assertRedirect(route('seller.storefront.edit'));

    $verification->refresh();

    expect($verification->status)->toBe(SellerVerification::STATUS_PENDING)
        ->and($verification->reviewed_at)->toBeNull()
        ->and($verification->reviewed_by)->toBeNull()
        ->and($verification->rejection_reason)->toBeNull()
        ->and(SellerVerificationSubmission::query()->where('seller_verification_id', $verification->id)->count())->toBe(2);

    $oldSubmission->refresh();
    expect($oldSubmission->status)->toBe(SellerVerificationSubmission::STATUS_REJECTED)
        ->and($oldSubmission->rejection_reason)->toBe('Old reason');

    Storage::disk('verification_documents')->assertExists($oldPath);
    expect(SellerVerificationDocument::query()->where('seller_verification_submission_id', $oldSubmission->id)->count())->toBe(1);
});

test('pending verified and suspended applications cannot be resubmitted', function (string $state): void {
    $seller = User::factory()->create();
    BusinessStorefront::factory()->for($seller, 'seller')->create();
    $factory = SellerVerification::factory()->for($seller, 'seller');

    match ($state) {
        'pending' => $factory->pending()->create(),
        'verified' => $factory->verifiedBusiness()->create(),
        'suspended' => $factory->suspended()->create(),
    };

    $this->actingAs($seller)
        ->post(route('seller.storefront.verification.submit'), validVerificationPayload())
        ->assertSessionHasErrors(['verification']);
})->with(['pending', 'verified', 'suspended']);

test('storefront edits do not alter verification status', function (): void {
    $seller = User::factory()->create();
    BusinessStorefront::factory()->for($seller, 'seller')->create(['business_name' => 'Old']);
    $verification = SellerVerification::factory()->for($seller, 'seller')->pending()->create();

    $this->actingAs($seller)
        ->put(route('seller.storefront.update'), validStorefrontPayload(['business_name' => 'New Name']))
        ->assertRedirect(route('seller.storefront.edit'));

    expect($verification->fresh()->status)->toBe(SellerVerification::STATUS_PENDING);
});
