<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SupportMessage;
use App\Models\UserNotification;
use App\Services\AuditLogger;
use App\Support\AdminContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class AdminSupportController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('q', ''));
        $statusFilter = trim((string) $request->query('status', 'all'));
        $categoryFilter = trim((string) $request->query('category', 'all'));

        $query = SupportMessage::query()
            ->with(['user:id,name,email,role', 'replier:id,name'])
            ->latest();

        if (in_array($statusFilter, SupportMessage::STATUSES, true)) {
            $query->where('status', $statusFilter);
        } else {
            $statusFilter = 'all';
        }

        if (array_key_exists($categoryFilter, SupportMessage::CATEGORIES)) {
            $query->where('category', $categoryFilter);
        } else {
            $categoryFilter = 'all';
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('reference_code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('subject', 'like', "%{$search}%")
                    ->orWhere('message', 'like', "%{$search}%")
                    ->orWhere('order_number', 'like', "%{$search}%");
            });
        }

        $tickets = $query
            ->paginate(20)
            ->withQueryString()
            ->through(fn (SupportMessage $t) => [
                'id' => (int) $t->id,
                'referenceCode' => $t->reference_code,
                'userId' => $t->user_id ? (int) $t->user_id : null,
                'userRole' => $t->user?->role,
                'name' => $t->name,
                'email' => $t->email,
                'contactChannel' => $t->contact_channel,
                'contactChannelLabel' => SupportMessage::CONTACT_CHANNELS[$t->contact_channel] ?? $t->contact_channel,
                'contactHandle' => $t->contact_handle,
                'category' => $t->category,
                'categoryLabel' => SupportMessage::CATEGORIES[$t->category] ?? $t->category,
                'orderNumber' => $t->order_number,
                'subject' => $t->subject,
                'message' => $t->message,
                'status' => $t->status,
                'adminReply' => $t->admin_reply,
                'repliedBy' => $t->replier?->name,
                'repliedAt' => $t->replied_at?->toIso8601String(),
                'createdAt' => $t->created_at?->toIso8601String(),
            ]);

        return Inertia::render('Admin/Support', [
            'badges' => AdminContext::badges(),
            'tickets' => $tickets,
            'stats' => [
                'open' => SupportMessage::where('status', 'open')->count(),
                'inProgress' => SupportMessage::where('status', 'in_progress')->count(),
                'resolved' => SupportMessage::whereIn('status', ['resolved', 'closed'])->count(),
                'total' => SupportMessage::count(),
            ],
            'categories' => collect(SupportMessage::CATEGORIES)
                ->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label])
                ->values(),
            'filters' => [
                'q' => $search,
                'status' => $statusFilter,
                'category' => $categoryFilter,
            ],
        ]);
    }

    public function update(Request $request, SupportMessage $supportMessage, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(SupportMessage::STATUSES)],
            'admin_reply' => ['nullable', 'string', 'max:3000'],
            'send_email' => ['sometimes', 'boolean'],
        ]);

        $before = $supportMessage->only(['status', 'admin_reply']);
        $replyText = filled($validated['admin_reply'] ?? null) ? trim((string) $validated['admin_reply']) : null;
        $replyChanged = $replyText !== null && $replyText !== $supportMessage->admin_reply;

        $supportMessage->update([
            'status' => $validated['status'],
            'admin_reply' => $replyText ?? $supportMessage->admin_reply,
            'replied_by' => $replyText !== null ? $request->user()->id : $supportMessage->replied_by,
            'replied_at' => $replyChanged ? now() : $supportMessage->replied_at,
        ]);

        if ($replyChanged) {
            if ($supportMessage->user_id) {
                UserNotification::create([
                    'user_id' => $supportMessage->user_id,
                    'type' => 'support_ticket_replied',
                    'title' => "Reply on support request {$supportMessage->reference_code}",
                    'body' => str($replyText)->limit(180)->toString(),
                    'action_url' => '/support#my-requests',
                ]);
            }

            if ($request->boolean('send_email', true)) {
                try {
                    $body = implode("\n", [
                        "Hi {$supportMessage->name},",
                        '',
                        "Our Campus Store support team replied to your request ({$supportMessage->reference_code} - {$supportMessage->subject}):",
                        '',
                        $replyText,
                        '',
                        'If you need more help, reply to this email or visit https://campusstore.com.ng/support.',
                    ]);

                    Mail::raw($body, function ($mail) use ($supportMessage): void {
                        $mail->to($supportMessage->email, $supportMessage->name)
                            ->subject("Re: [{$supportMessage->reference_code}] {$supportMessage->subject}");
                    });
                } catch (Throwable $exception) {
                    report($exception);
                }
            }
        }

        $audit->log(
            actor: $request->user(),
            action: 'support_message.updated',
            targetType: 'support_message',
            targetId: (int) $supportMessage->id,
            reason: "Updated support ticket {$supportMessage->reference_code} to {$validated['status']}.",
            before: $before,
            after: $supportMessage->fresh()->only(['status', 'admin_reply']),
            request: $request,
        );

        return back()->with('status', "Support request {$supportMessage->reference_code} updated.");
    }

    public function destroy(Request $request, SupportMessage $supportMessage, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $snapshot = $supportMessage->only(['id', 'reference_code', 'email', 'subject', 'status']);
        $supportMessage->delete();

        $audit->log(
            actor: $request->user(),
            action: 'support_message.deleted',
            targetType: 'support_message',
            targetId: (int) $snapshot['id'],
            reason: $validated['reason'],
            before: $snapshot,
            after: [],
            request: $request,
        );

        return back()->with('status', "Support request {$snapshot['reference_code']} deleted.");
    }
}
