<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AdminContext
{
    public static function badges(): array
    {
        $row = DB::selectOne("
            SELECT
                (SELECT COUNT(*) FROM store_verification_requests WHERE status = 'pending') AS pending_verifications,
                (SELECT COUNT(*) FROM moderation_reports WHERE status = 'open') AS open_reports,
                (SELECT COUNT(*) FROM refund_requests WHERE status IN ('requested', 'failed')) AS open_refunds,
                (SELECT COUNT(*) FROM order_disputes WHERE status IN ('open', 'seller_responded')) AS open_disputes,
                (SELECT COUNT(*) FROM notification_logs WHERE status = 'failed') AS failed_notifications
        ");

        $openSupportTickets = Schema::hasTable('support_messages')
            ? (int) DB::table('support_messages')->whereIn('status', ['open', 'in_progress'])->count()
            : 0;

        return [
            'pendingVerifications' => (int) ($row->pending_verifications ?? 0),
            'openReports' => (int) ($row->open_reports ?? 0),
            'openRefunds' => (int) ($row->open_refunds ?? 0),
            'openDisputes' => (int) ($row->open_disputes ?? 0),
            'failedNotifications' => (int) ($row->failed_notifications ?? 0),
            'openSupportTickets' => $openSupportTickets,
        ];
    }
}
