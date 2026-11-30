<?php

namespace App\Notifications;

use App\Models\Report;

final class ReportSubmittedNotification extends MarketplaceNotification
{
    public function __construct(Report $report)
    {
        parent::__construct(
            type: 'report_submitted',
            translationKey: 'New report submitted for :target.',
            params: [
                'target' => $report->targetTitle(),
                'report_id' => $report->id,
            ],
            url: route('admin.reports.show', $report),
        );
    }
}
