<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProductReportRequest;
use App\Http\Requests\StoreSellerReportRequest;
use App\Models\Product;
use App\Models\Report;
use App\Models\User;
use App\Notifications\MarketplaceNotification;
use App\Notifications\ReportSubmittedNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function createProduct(Request $request, Product $product): View
    {
        $this->ensurePubliclyVisible($product);

        $reporter = $request->user();

        return view('reports.create', [
            'reportableType' => 'product',
            'reportable' => $product,
            'reasons' => $this->reasons(),
            'formAction' => route('reports.products.store', $product),
            'heading' => __('Report listing'),
            'hasOpenReport' => $reporter !== null && Report::hasOpenReportFor($reporter, $product),
            'reportableUrl' => route('products.show', $product->slug),
            'reportableBackLabel' => __('Back to listing'),
        ]);
    }

    public function storeProduct(StoreProductReportRequest $request, Product $product): RedirectResponse
    {
        $this->ensurePubliclyVisible($product);
        $validated = $request->safe()->only(['reason', 'explanation']);

        $report = Report::create([
            'reporter_id' => $request->user()->id,
            'product_id' => $product->id,
            'reason' => $validated['reason'],
            'explanation' => $validated['explanation'] ?? null,
            'status' => Report::STATUS_OPEN,
            'open_token' => 'product:'.$product->id,
        ]);

        $this->notifyActiveAdminsOfReport($report, $request->user()->id);

        return back(303)->with('status', __('Thank you for helping keep Reuse Marketplace safe. Your report has been received and will be reviewed by our team.'));
    }

    public function createSeller(Request $request, User $seller): View
    {
        $this->ensureReportableSeller($seller);

        $reporter = $request->user();

        return view('reports.create', [
            'reportableType' => 'seller',
            'reportable' => $seller,
            'reasons' => $this->reasons(),
            'formAction' => route('reports.sellers.store', $seller),
            'heading' => __('Report seller'),
            'hasOpenReport' => $reporter !== null && Report::hasOpenReportFor($reporter, $seller),
            'reportableUrl' => route('sellers.show', $seller),
            'reportableBackLabel' => __('Back to seller profile'),
        ]);
    }

    public function storeSeller(StoreSellerReportRequest $request, User $seller): RedirectResponse
    {
        $this->ensureReportableSeller($seller);
        $validated = $request->safe()->only(['reason', 'explanation']);

        $report = Report::create([
            'reporter_id' => $request->user()->id,
            'reported_user_id' => $seller->id,
            'reason' => $validated['reason'],
            'explanation' => $validated['explanation'] ?? null,
            'status' => Report::STATUS_OPEN,
            'open_token' => 'seller:'.$seller->id,
        ]);

        $this->notifyActiveAdminsOfReport($report, $request->user()->id);

        return back(303)->with('status', __('Thank you for helping keep Reuse Marketplace safe. Your report has been received and will be reviewed by our team.'));
    }

    private function notifyActiveAdminsOfReport(Report $report, int $reporterId): void
    {
        if (! MarketplaceNotification::databaseTableExists()) {
            return;
        }

        $admins = User::query()
            ->activeAdmins()
            ->whereKeyNot($reporterId)
            ->get();

        if ($admins->isEmpty()) {
            return;
        }

        Notification::send($admins, new ReportSubmittedNotification($report));
    }

    /**
     * @return array<string, string>
     */
    private function reasons(): array
    {
        return array_map(fn (string $label): string => __($label), Report::REASONS);
    }

    private function ensurePubliclyVisible(Product $product): void
    {
        abort_unless(Product::query()->publiclyVisible()->whereKey($product->id)->exists(), 404);
    }

    private function ensureReportableSeller(User $seller): void
    {
        abort_if($seller->isAdmin() || $seller->isArchived(), 404);
    }
}
