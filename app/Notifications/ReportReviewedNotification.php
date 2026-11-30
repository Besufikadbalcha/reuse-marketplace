<?php

namespace App\Notifications;

use App\Models\Report;

final class ReportReviewedNotification extends MarketplaceNotification
{
    private const OUTCOME_KEYS = [
        Report::RESOLUTION_REVIEWED => 'Your report about :target was reviewed.',
        Report::RESOLUTION_DISMISSED => 'Your report about :target was reviewed and no action was taken.',
        Report::RESOLUTION_ACTION_TAKEN => 'Your report about :target was reviewed and moderation action was taken.',
    ];

    public function __construct(Report $report)
    {
        parent::__construct(
            type: 'report_reviewed',
            translationKey: self::OUTCOME_KEYS[$report->resolution] ?? 'Your report about :target was reviewed.',
            params: ['target' => $report->targetTitle()],
            url: route('notifications.index'),
        );
    }
}
