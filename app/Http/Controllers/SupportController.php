<?php

namespace App\Http\Controllers;

use App\Models\SupportMessage;
use App\Models\UserNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class SupportController extends Controller
{
    public function show(Request $request): Response
    {
        $user = $request->user();

        $supportEmail = (string) (config('campus.support_email')
            ?: config('mail.reply_to.address')
            ?: 'support@campusstore.com.ng');

        $recentTickets = $user
            ? SupportMessage::query()
                ->where('user_id', $user->id)
                ->latest()
                ->take(8)
                ->get()
                ->map(fn (SupportMessage $ticket) => [
                    'id' => (int) $ticket->id,
                    'referenceCode' => $ticket->reference_code,
                    'category' => $ticket->category,
                    'categoryLabel' => SupportMessage::CATEGORIES[$ticket->category] ?? 'General Question',
                    'subject' => $ticket->subject,
                    'message' => $ticket->message,
                    'orderNumber' => $ticket->order_number,
                    'status' => $ticket->status,
                    'adminReply' => $ticket->admin_reply,
                    'repliedAt' => $ticket->replied_at?->toIso8601String(),
                    'createdAt' => $ticket->created_at?->toIso8601String(),
                ])->values()
            : [];

        return Inertia::render('Support/Index', [
            'supportEmail' => $supportEmail,
            'categories' => collect(SupportMessage::CATEGORIES)
                ->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label])
                ->values(),
            'contactChannels' => collect(SupportMessage::CONTACT_CHANNELS)
                ->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label])
                ->values(),
            'recentTickets' => $recentTickets,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:160'],
            'contact_channel' => ['required', Rule::in(array_keys(SupportMessage::CONTACT_CHANNELS))],
            'contact_handle' => ['nullable', 'string', 'max:120'],
            'category' => ['required', Rule::in(array_keys(SupportMessage::CATEGORIES))],
            'order_number' => ['nullable', 'string', 'max:40'],
            'subject' => ['required', 'string', 'min:3', 'max:160'],
            'message' => ['required', 'string', 'min:10', 'max:3000'],
        ], [
            'message.min' => 'Please share a few more details (at least 10 characters) so our team can help quickly.',
        ]);

        $referenceCode = 'SUP-' . strtoupper(Str::random(6));
        while (SupportMessage::where('reference_code', $referenceCode)->exists()) {
            $referenceCode = 'SUP-' . strtoupper(Str::random(6));
        }

        $ticket = SupportMessage::create([
            'reference_code' => $referenceCode,
            'user_id' => $request->user()?->id,
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'contact_channel' => $validated['contact_channel'],
            'contact_handle' => filled($validated['contact_handle'] ?? null) ? trim((string) $validated['contact_handle']) : null,
            'category' => $validated['category'],
            'order_number' => filled($validated['order_number'] ?? null) ? strtoupper(trim((string) $validated['order_number'])) : null,
            'subject' => trim($validated['subject']),
            'message' => trim($validated['message']),
            'status' => 'open',
        ]);

        if ($request->user()) {
            UserNotification::create([
                'user_id' => $request->user()->id,
                'type' => 'support_ticket_received',
                'title' => "Support request received ({$ticket->reference_code})",
                'body' => "We got your message about \"{$ticket->subject}\". Our team will reply soon.",
                'action_url' => '/support#my-requests',
            ]);
        }

        $supportInbox = (string) (config('campus.support_email')
            ?: config('mail.reply_to.address')
            ?: config('mail.from.address'));

        if ($supportInbox !== '') {
            try {
                $categoryLabel = SupportMessage::CATEGORIES[$ticket->category] ?? $ticket->category;
                $channelLabel = SupportMessage::CONTACT_CHANNELS[$ticket->contact_channel] ?? $ticket->contact_channel;
                $body = implode("\n", array_filter([
                    "New Campus Store Support Request ({$ticket->reference_code})",
                    str_repeat('-', 48),
                    "From: {$ticket->name} <{$ticket->email}>",
                    "Preferred contact: {$channelLabel}" . ($ticket->contact_handle ? " ({$ticket->contact_handle})" : ''),
                    "Topic: {$categoryLabel}",
                    $ticket->order_number ? "Order number: {$ticket->order_number}" : null,
                    "Subject: {$ticket->subject}",
                    '',
                    $ticket->message,
                ]));

                Mail::raw($body, function ($mail) use ($supportInbox, $ticket): void {
                    $mail->to($supportInbox)
                        ->replyTo($ticket->email, $ticket->name)
                        ->subject("[{$ticket->reference_code}] {$ticket->subject}");
                });
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return back()->with('status', "Message sent! Your support reference is {$ticket->reference_code}. We’ll reply as soon as possible.");
    }
}
