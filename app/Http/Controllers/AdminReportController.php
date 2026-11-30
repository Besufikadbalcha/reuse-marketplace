<?php

namespace App\Http\Controllers;

use App\Http\Requests\ArchiveReportedProductRequest;
use App\Http\Requests\DismissReportRequest;
use App\Http\Requests\ReviewReportRequest;
use App\Models\Product;
use App\Models\Report;
use App\Models\SellerArchiveEvent;
use App\Notifications\ReportReviewedNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminReportController extends Controller
{
    private const STATUSES = ['all', 'open', 'reviewed'];

    private const TYPES = ['all', 'product', 'seller'];

    public function index(Request $request): View
    {
        $validated = $request->validate([
            'status' => ['sometimes', 'string', Rule::in(self::STATUSES)],
            'reason' => ['sometimes', 'string', Rule::in(array_merge([''], array_keys(Report::REASONS)))],
            'type' => ['sometimes', 'string', Rule::in(self::TYPES)],
        ]);

        $status = $validated['status'] ?? 'all';
        $reason = $validated['reason'] ?? '';
        $type = $validated['type'] ?? 'all';

        $reports = Report::query()
            ->with(['reporter', 'product', 'reportedUser', 'reviewer'])
            ->when($status === Report::STATUS_OPEN, fn (Builder $query): Builder => $query->open())
            ->when($status === Report::STATUS_REVIEWED, fn (Builder $query): Builder => $query->reviewed())
            ->when($reason !== '', fn (Builder $query): Builder => $query->where('reason', $reason))
            ->when($type === 'product', fn (Builder $query): Builder => $query->whereNotNull('product_id'))
            ->when($type === 'seller', fn (Builder $query): Builder => $query->whereNotNull('reported_user_id'))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.reports.index', [
            'reports' => $reports,
            'status' => $status,
            'reason' => $reason,
            'type' => $type,
            'statusFilters' => [
                'all' => __('All'),
                'open' => __('Open'),
                'reviewed' => __('Reviewed'),
            ],
            'reasonFilters' => array_merge(
                ['' => __('All reasons')],
                array_map(fn (string $label): string => __($label), Report::REASONS),
            ),
            'typeFilters' => [
                'all' => __('All'),
                'product' => __('Product'),
                'seller' => __('Seller'),
            ],
        ]);
    }

    public function show(Report $report): View
    {
        $report->load([
            'reporter',
            'product' => [
                'category',
                'seller',
                'location',
                'images' => fn (HasMany $query): HasMany => $query->orderBy('sort_order'),
            ],
            'reportedUser',
            'reviewer',
        ]);

        return view('admin.reports.show', ['report' => $report]);
    }

    public function review(ReviewReportRequest $request, Report $report): RedirectResponse
    {
        $validated = $request->safe()->only(['resolution', 'note']);

        $reviewedReport = DB::transaction(function () use ($request, $report, $validated): ?Report {
            $lockedReport = Report::query()
                ->whereKey($report->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedReport->isOpen()) {
                return null;
            }

            $lockedReport->update([
                'status' => Report::STATUS_REVIEWED,
                'resolution' => $validated['resolution'],
                'review_note' => $validated['note'],
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'open_token' => null,
            ]);

            return $lockedReport;
        });

        if ($reviewedReport === null) {
            return back(303)->with('error', __('Another administrator has already reviewed this report.'));
        }

        if ($reviewedReport->reporter !== null) {
            $reviewedReport->reporter->notify(new ReportReviewedNotification($reviewedReport));
        }

        return redirect()->route('admin.reports.show', $reviewedReport)
            ->with('status', __('Report marked as reviewed.'));
    }

    public function dismiss(DismissReportRequest $request, Report $report): RedirectResponse
    {
        $reason = $request->string('dismiss_reason')->toString();

        $dismissedReport = DB::transaction(function () use ($reason, $report, $request): ?Report {
            $lockedReport = Report::query()
                ->whereKey($report->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedReport->isOpen()) {
                return null;
            }

            $lockedReport->update([
                'status' => Report::STATUS_REVIEWED,
                'resolution' => Report::RESOLUTION_DISMISSED,
                'review_note' => $reason,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'open_token' => null,
            ]);

            return $lockedReport;
        }, attempts: 3);

        if ($dismissedReport === null) {
            return back(303)->with('error', __('Another administrator has already reviewed this report.'));
        }

        if ($dismissedReport->reporter !== null) {
            $dismissedReport->reporter->notify(new ReportReviewedNotification($dismissedReport));
        }

        return redirect()->route('admin.reports.show', $dismissedReport)
            ->with('status', __('Report dismissed. No listing changes were made.'));
    }

    public function archiveProduct(ArchiveReportedProductRequest $request, Report $report): RedirectResponse
    {
        $product = $report->product;

        if ($product === null) {
            return back()->with('error', __('Only product reports can archive a listing.'));
        }

        if ($product->isArchived()) {
            return back()->with('error', __('This listing is already archived.'));
        }

        if (! in_array($product->status, [Product::STATUS_PENDING, Product::STATUS_APPROVED], true)) {
            return back()->with('error', __('Only pending or approved listings can be deleted.'));
        }

        $reason = $request->string('reason')->toString();

        $result = DB::transaction(function () use ($reason, $report, $request): array {
            $lockedReport = Report::query()
                ->whereKey($report->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedProduct = Product::query()
                ->whereKey($lockedReport->product_id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                in_array($lockedProduct->status, [Product::STATUS_PENDING, Product::STATUS_APPROVED], true),
                409,
                __('Only pending or approved listings can be deleted.'),
            );
            abort_unless(! $lockedProduct->isArchived(), 409, __('This listing is already archived.'));

            $updated = Product::query()
                ->whereKey($lockedProduct->id)
                ->whereNull('archived_at')
                ->update(['archived_at' => now()]);

            abort_unless($updated === 1, 409, __('This listing is already archived.'));

            SellerArchiveEvent::create([
                'seller_id' => $lockedProduct->seller_id,
                'actor_id' => $request->user()->id,
                'action' => SellerArchiveEvent::ACTION_ARCHIVE,
                'reason' => $reason,
                'listings_affected' => 1,
                'listings_restored' => 0,
                'metadata' => [
                    'scope' => 'listing',
                    'product_ids' => [$lockedProduct->id],
                    'report_id' => $lockedReport->id,
                    'source' => 'report',
                ],
            ]);

            $reviewedNow = false;

            if ($lockedReport->isOpen()) {
                $lockedReport->update([
                    'status' => Report::STATUS_REVIEWED,
                    'resolution' => Report::RESOLUTION_ACTION_TAKEN,
                    'review_note' => $reason,
                    'reviewed_by' => $request->user()->id,
                    'reviewed_at' => now(),
                    'open_token' => null,
                ]);

                $reviewedNow = true;
            }

            return [
                'report' => $lockedReport->refresh(),
                'reviewed_now' => $reviewedNow,
            ];
        }, attempts: 3);

        if ($result['reviewed_now'] && $result['report']->reporter !== null) {
            $result['report']->reporter->notify(new ReportReviewedNotification($result['report']));
        }

        return redirect()->route('admin.reports.show', $report)
            ->with('status', __('Listing archived from report.'));
    }
}
