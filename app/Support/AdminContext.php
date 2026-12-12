<?php

namespace App\Support;

use App\Models\ModerationReport;
use App\Models\NotificationLog;
use App\Models\OrderDispute;
use App\Models\RefundRequest;
use App\Models\Store;

class AdminContext
{
    public static function badges(): array
    {
        return [
            'pendingVerifications' => Store::where('verification_status', 'pending')->count(),
            'openReports' => ModerationReport::where('status', 'open')->count(),
            'openRefunds' => RefundRequest::whereIn('status', ['requested', 'failed'])->count(),
            'openDisputes' => OrderDispute::whereIn('status', ['open', 'seller_responded'])->count(),
            'failedNotifications' => NotificationLog::where('status', 'failed')->count(),
        ];
    }
}
