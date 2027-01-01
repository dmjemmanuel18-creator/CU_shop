<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderMessage;
use App\Models\User;
use App\Services\NotificationDispatcher;
use App\Support\UploadLimits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class OrderMessageController extends Controller
{
    public function index(Request $request, string $orderNumber): JsonResponse
    {
        $order = Order::with(['store', 'messages.sender:id,name'])->where('order_number', $orderNumber)->firstOrFail();
        $user = $request->user();
        $this->authorizeOrderChat($user, $order);

        $senderRole = $this->resolveSenderRole($user, $order);
        $order->messages()
            ->where('sender_role', '!=', $senderRole)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json([
            'messages' => $order->messages()->with('sender:id,name')->get()->map(fn (OrderMessage $message) => $this->serializeMessage($message))->values(),
        ]);
    }

    public function store(Request $request, string $orderNumber, NotificationDispatcher $notifications): JsonResponse|RedirectResponse
    {
        $order = Order::with('store.user')->where('order_number', $orderNumber)->firstOrFail();
        $user = $request->user();
        $this->authorizeOrderChat($user, $order);

        UploadLimits::guardIncomingPostSize($request, 'attachment', 4 * 1024 * 1024);

        $validated = $request->validate([
            'body' => ['required', 'string', 'min:1', 'max:2000'],
            'attachment' => ['nullable', 'image', 'mimes:jpg,jpeg,jfif,png,webp', 'max:4096'],
        ]);

        $attachmentPath = $request->hasFile('attachment')
            ? $request->file('attachment')->store('order-messages/' . $order->id, 'local')
            : null;

        try {
            $message = $order->messages()->create([
                'sender_id' => $user->id,
                'sender_role' => $this->resolveSenderRole($user, $order),
                'body' => trim($validated['body']),
                'attachment_path' => $attachmentPath,
            ]);
        } catch (\Throwable $exception) {
            if ($attachmentPath) {
                Storage::disk('local')->delete($attachmentPath);
            }
            throw $exception;
        }

        $notifications->notifyOrderMessage($order, $message->load('sender:id,name'));

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $this->serializeMessage($message->load('sender:id,name')),
            ], 201);
        }

        return back()->with('status', 'Message sent.');
    }

    public function attachment(Request $request, OrderMessage $message): BinaryFileResponse
    {
        $message->loadMissing('order.store');
        abort_unless($message->order && filled($message->attachment_path), 404);
        $this->authorizeOrderChat($request->user(), $message->order);
        abort_unless(Storage::disk('local')->exists((string) $message->attachment_path), 404);

        $fullPath = Storage::disk('local')->path((string) $message->attachment_path);
        $filename = basename($fullPath);
        $mime = Storage::disk('local')->mimeType((string) $message->attachment_path) ?: 'application/octet-stream';

        return response()->file($fullPath, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="' . addslashes($filename) . '"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function authorizeOrderChat(User $user, Order $order): void
    {
        $isBuyer = $order->user_id !== null && (int) $order->user_id === (int) $user->id;
        $isSeller = $order->store
            ? $order->store->isManagedBy($user)
            : ((int) $order->seller_user_id === (int) $user->id);

        abort_unless($isBuyer || $isSeller || $user->isAdmin(), 403);
    }

    private function resolveSenderRole(User $user, Order $order): string
    {
        if ($user->isAdmin()) {
            return 'admin';
        }

        if ($order->store ? $order->store->isManagedBy($user) : ((int) $order->seller_user_id === (int) $user->id)) {
            return 'seller';
        }

        return 'buyer';
    }

    /** @return array<string, mixed> */
    private function serializeMessage(OrderMessage $message): array
    {
        return [
            'id' => (int) $message->id,
            'senderRole' => $message->sender_role,
            'senderName' => $message->sender?->name ?? ucfirst($message->sender_role),
            'body' => $message->body,
            'hasAttachment' => filled($message->attachment_path),
            'attachmentUrl' => filled($message->attachment_path) ? route('order-messages.attachment', ['message' => $message->id]) : null,
            'createdAt' => $message->created_at?->toIso8601String(),
        ];
    }
}
