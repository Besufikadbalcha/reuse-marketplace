<?php

namespace App\Http\Controllers;

use App\Http\Requests\SubmitSellerVerificationRequest;
use App\Http\Requests\UpdateBusinessStorefrontRequest;
use App\Models\BusinessStorefront;
use App\Models\SellerVerification;
use App\Models\SellerVerificationDocument;
use App\Models\SellerVerificationSubmission;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class SellerStorefrontController extends Controller
{
    public function edit(Request $request): View
    {
        $seller = $request->user();
        $storefront = $seller->businessStorefront;
        $verification = $seller->sellerVerification()
            ->with([
                'submissions.documents',
                'submissions.reviewer:id,name',
                'documents',
            ])
            ->first();

        return view('seller.storefront.edit', [
            'storefront' => $storefront,
            'verification' => $verification,
            'submissions' => $verification?->submissions ?? collect(),
            'documentTypes' => $this->documentTypes(),
            'canSubmitVerification' => $this->canSubmitVerification($seller, $verification),
        ]);
    }

    public function update(UpdateBusinessStorefrontRequest $request): RedirectResponse
    {
        $seller = $request->user();
        $storefront = $seller->businessStorefront()->firstOrNew();
        $oldLogoPath = $storefront->logo_path;
        $newLogoPath = null;

        $data = [
            'business_name' => $request->string('business_name')->trim()->toString(),
            'description' => $request->filled('description')
                ? $request->string('description')->trim()->toString()
                : null,
            'city_region' => $request->string('city_region')->trim()->toString(),
        ];

        if ($request->hasFile('logo')) {
            $file = $request->file('logo');
            $extension = strtolower((string) $file?->getClientOriginalExtension());
            $extension = $extension === 'jpeg' ? 'jpg' : $extension;
            $newLogoPath = BusinessStorefront::LOGO_PATH_PREFIX.$seller->id.'/'.Str::uuid().'.'.$extension;
            $stored = $file?->storeAs(dirname($newLogoPath), basename($newLogoPath), 'local');

            if ($stored === false) {
                throw new RuntimeException('Unable to store storefront logo.');
            }

            $data['logo_path'] = $newLogoPath;
        }

        try {
            DB::transaction(function () use ($seller, $storefront, $data): void {
                $storefront->seller_id = $seller->id;
                $storefront->fill($data);
                $storefront->save();
            });
        } catch (Throwable $exception) {
            if ($newLogoPath !== null) {
                Storage::disk('local')->delete($newLogoPath);
            }

            throw $exception;
        }

        if ($newLogoPath !== null && is_string($oldLogoPath) && $oldLogoPath !== '' && $oldLogoPath !== $newLogoPath) {
            Storage::disk('local')->delete($oldLogoPath);
        }

        return redirect()->route('seller.storefront.edit')
            ->with('status', __('Business storefront saved.'));
    }

    public function submitVerification(SubmitSellerVerificationRequest $request): RedirectResponse
    {
        $seller = $request->user();
        $storedPaths = [];

        try {
            DB::transaction(function () use ($request, $seller, &$storedPaths): void {
                $lockedSeller = User::query()->whereKey($seller->id)->lockForUpdate()->firstOrFail();
                $storefront = $lockedSeller->businessStorefront()->first();

                if ($storefront === null) {
                    throw new RuntimeException('Storefront is required before verification submission.');
                }

                $verification = SellerVerification::query()
                    ->where('seller_id', $lockedSeller->id)
                    ->lockForUpdate()
                    ->first();

                if ($verification === null) {
                    $verification = SellerVerification::query()->create([
                        'seller_id' => $lockedSeller->id,
                        'status' => SellerVerification::STATUS_UNVERIFIED,
                    ]);
                }

                if (! in_array($verification->status, SellerVerification::SUBMITTABLE_STATUSES, true)) {
                    throw new RuntimeException('Verification cannot be submitted in its current state.');
                }

                $now = now();
                $submission = SellerVerificationSubmission::query()->create([
                    'seller_verification_id' => $verification->id,
                    'status' => SellerVerificationSubmission::STATUS_PENDING,
                    'submitted_at' => $now,
                ]);

                $types = $request->input('document_types', []);
                $files = $request->file('documents', []);

                foreach ($files as $index => $file) {
                    $type = is_array($types) ? ($types[$index] ?? null) : null;

                    if (! is_string($type) || ! in_array($type, SellerVerificationDocument::TYPES, true)) {
                        throw new RuntimeException('Invalid verification document type.');
                    }

                    $extension = strtolower((string) $file->getClientOriginalExtension());
                    $extension = $extension === 'jpeg' ? 'jpg' : $extension;
                    $path = SellerVerificationDocument::PRIVATE_PATH_PREFIX
                        .$lockedSeller->id.'/'.$verification->id.'/'.Str::uuid().'.'.$extension;

                    $stored = $file->storeAs(dirname($path), basename($path), 'verification_documents');

                    if ($stored === false) {
                        throw new RuntimeException('Unable to store verification document.');
                    }

                    $storedPaths[] = $path;

                    SellerVerificationDocument::query()->create([
                        'seller_verification_id' => $verification->id,
                        'seller_verification_submission_id' => $submission->id,
                        'document_type' => $type,
                        'private_path' => $path,
                        'original_name' => Str::limit((string) $file->getClientOriginalName(), 255, ''),
                    ]);
                }

                $verification->forceFill([
                    'status' => SellerVerification::STATUS_PENDING,
                    'submitted_at' => $now,
                    'reviewed_at' => null,
                    'reviewed_by' => null,
                    'rejection_reason' => null,
                ])->save();
            });
        } catch (Throwable $exception) {
            if ($storedPaths !== []) {
                Storage::disk('verification_documents')->delete($storedPaths);
            }

            throw $exception;
        }

        return redirect()->route('seller.storefront.edit')
            ->with('status', __('Verification application submitted for review.'));
    }

    /**
     * @return array<string, string>
     */
    private function documentTypes(): array
    {
        return collect(SellerVerificationDocument::TYPES)
            ->mapWithKeys(fn (string $type): array => [$type => SellerVerificationDocument::typeLabel($type)])
            ->all();
    }

    private function canSubmitVerification($seller, ?SellerVerification $verification): bool
    {
        if ($seller->businessStorefront === null) {
            return false;
        }

        $status = $verification?->status ?? SellerVerification::STATUS_UNVERIFIED;

        return in_array($status, SellerVerification::SUBMITTABLE_STATUSES, true);
    }
}
