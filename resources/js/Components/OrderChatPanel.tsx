import { formatDateTime } from '../lib/format';
import { prepareProductImage, PRODUCT_IMAGE_ACCEPT } from '../lib/imageUpload';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { router } from '@inertiajs/react';

export interface OrderChatMessage {
  id: number;
  senderRole: string;
  senderName: string;
  body: string;
  hasAttachment: boolean;
  attachmentUrl: string | null;
  createdAt: string | null;
}

type Props = {
  orderNumber: string;
  messages: OrderChatMessage[];
  readOnly?: boolean;
};

export default function OrderChatPanel({ orderNumber, messages: initialMessages, readOnly = false }: Props) {
  const [messages, setMessages] = useState<OrderChatMessage[]>(initialMessages);
  const [body, setBody] = useState('');
  const [attachment, setAttachment] = useState<File | null>(null);
  const [sending, setSending] = useState(false);
  const [error, setError] = useState('');

  async function submit(event: FormEvent) {
    event.preventDefault();
    if (!body.trim()) return;
    setSending(true);
    setError('');

    try {
      const formData = new FormData();
      formData.append('body', body.trim());
      if (attachment) {
        formData.append('attachment', attachment);
      }
      const csrfToken = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content;
      const response = await fetch(`/orders/${encodeURIComponent(orderNumber)}/messages`, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          Accept: 'application/json',
          ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
        },
        body: formData,
      });

      const data = await response.json();
      if (!response.ok) {
        throw new Error(String(data.message ?? 'Could not send message.'));
      }

      if (data.message) {
        setMessages((prev) => [...prev, data.message]);
      } else {
        router.reload();
      }
      setBody('');
      setAttachment(null);
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Could not send message.');
    } finally {
      setSending(false);
    }
  }

  return (
    <div className="order-chat-panel">
      <div className="order-chat-head">
        <strong>Order conversation (#{orderNumber})</strong>
        <small>{messages.length} {messages.length === 1 ? 'message' : 'messages'}</small>
      </div>

      <div className="order-chat-thread" role="log" aria-live="polite" aria-label="Order messages">
        {messages.length === 0 ? (
          <p className="order-chat-empty">No in-app messages yet.</p>
        ) : (
          messages.map((msg) => (
            <div key={msg.id} className={`order-chat-bubble order-chat-bubble--${msg.senderRole}`}>
              <div className="order-chat-meta">
                <strong>{msg.senderName}</strong>
                <span>{msg.senderRole}</span>
                {msg.createdAt && <small>{formatDateTime(msg.createdAt)}</small>}
              </div>
              <p>{msg.body}</p>
              {msg.hasAttachment && msg.attachmentUrl && (
                <a className="order-chat-attachment" href={msg.attachmentUrl} target="_blank" rel="noreferrer">
                  View image attachment
                </a>
              )}
            </div>
          ))
        )}
      </div>

      {!readOnly && (
        <form onSubmit={submit} className="order-chat-form">
          <textarea
            rows={2}
            aria-label="Order message"
            value={body}
            onChange={(e) => setBody(e.target.value)}
            placeholder="Write a message about pickup, delivery, or this order..."
            maxLength={2000}
            required
          />
          <div className="order-chat-controls">
            <input
              type="file"
              aria-label="Attach an image"
              accept={PRODUCT_IMAGE_ACCEPT}
              onChange={(e) => {
                const raw = e.target.files?.[0] ?? null;
                if (!raw) {
                  setAttachment(null);
                  return;
                }
                setError('');
                void prepareProductImage(raw).then((prepared) => {
                  if (!prepared.file) {
                    setAttachment(null);
                    setError(prepared.error || 'Could not process this attachment.');
                    e.target.value = '';
                    return;
                  }
                  setAttachment(prepared.file);
                });
              }}
            />
            <button type="submit" className="admin-button admin-button--primary" disabled={sending}>
              {sending ? 'Sending…' : 'Send message'}
            </button>
          </div>
          {error && <small className="account-field-error" role="alert">{error}</small>}
        </form>
      )}
    </div>
  );
}
