import { useEffect, useRef, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import type { SharedProps } from '../types';

function formatRelativeTime(iso: string | null | undefined): string {
  if (!iso) return '';
  const date = new Date(iso);
  if (Number.isNaN(date.getTime())) return '';
  const diffSeconds = Math.max(0, Math.floor((Date.now() - date.getTime()) / 1000));
  if (diffSeconds < 60) return 'Just now';
  const diffMinutes = Math.floor(diffSeconds / 60);
  if (diffMinutes < 60) return `${diffMinutes}m ago`;
  const diffHours = Math.floor(diffMinutes / 60);
  if (diffHours < 24) return `${diffHours}h ago`;
  const diffDays = Math.floor(diffHours / 24);
  if (diffDays === 1) return 'Yesterday';
  if (diffDays < 7) return `${diffDays}d ago`;
  return date.toLocaleDateString('en-NG', { day: 'numeric', month: 'short' });
}

export default function NotificationBell() {
  const { auth, notifications } = usePage<SharedProps>().props;
  const [open, setOpen] = useState(false);
  const [liveStatus, setLiveStatus] = useState('');
  const boxRef = useRef<HTMLDivElement | null>(null);
  const triggerRef = useRef<HTMLButtonElement | null>(null);

  useEffect(() => {
    if (!open) return;
    const onPointerDown = (event: MouseEvent) => {
      if (boxRef.current && !boxRef.current.contains(event.target as Node)) {
        setOpen(false);
      }
    };
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        setOpen(false);
        triggerRef.current?.focus();
      }
    };
    document.addEventListener('mousedown', onPointerDown);
    document.addEventListener('keydown', onKeyDown);
    return () => {
      document.removeEventListener('mousedown', onPointerDown);
      document.removeEventListener('keydown', onKeyDown);
    };
  }, [open]);

  if (!auth.user) {
    return null;
  }

  const unreadCount = notifications?.unreadCount ?? 0;
  const recent = notifications?.recent ?? [];

  function openItem(id: number, actionUrl: string | null, alreadyRead: boolean) {
    setOpen(false);
    if (!alreadyRead) {
      router.post(`/notifications/${id}/read`, {}, {
        preserveScroll: true,
        onFinish: () => {
          if (actionUrl) router.visit(actionUrl);
        },
      });
      return;
    }

    if (actionUrl) {
      router.visit(actionUrl);
    }
  }

  return (
    <div className="notif-bell" ref={boxRef}>
      <span className="sr-only" role="status" aria-live="polite">{liveStatus}</span>
      <button
        ref={triggerRef}
        type="button"
        className="notif-bell-btn"
        aria-label={`Notifications${unreadCount > 0 ? `, ${unreadCount} unread` : ''}`}
        aria-expanded={open}
        onClick={() => setOpen((current) => !current)}
      >
        <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.9" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
          <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9" />
          <path d="M13.73 21a2 2 0 0 1-3.46 0" />
        </svg>
        {unreadCount > 0 && <span className="notif-bell-count">{unreadCount > 99 ? '99+' : unreadCount}</span>}
      </button>

      {open && (
        <div className="notif-bell-menu" role="dialog" aria-label="Notifications">
          <div className="notif-bell-head">
            <div className="notif-bell-head-title">
              <strong>Notifications</strong>
              {unreadCount > 0 && (
                <span className="notif-bell-head-pill">{unreadCount > 99 ? '99+' : unreadCount} new</span>
              )}
            </div>
            {unreadCount > 0 && (
              <button
                type="button"
                className="notif-bell-mark-all"
                onClick={() => router.post('/notifications/read-all', {}, {
                  preserveScroll: true,
                  onSuccess: () => setLiveStatus('All notifications marked as read.'),
                })}
              >
                Mark all read
              </button>
            )}
          </div>

          {recent.length === 0 ? (
            <div className="notif-bell-empty">
              <span className="notif-bell-empty-icon" aria-hidden="true">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round">
                  <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9" />
                  <path d="M13.73 21a2 2 0 0 1-3.46 0" />
                </svg>
              </span>
              <strong>You’re all caught up</strong>
              <p>Updates on orders, bookings, and requests will appear here.</p>
            </div>
          ) : (
            <div className="notif-bell-list">
              {recent.map((item) => {
                const isUnread = !item.readAt;
                const timeLabel = formatRelativeTime(item.createdAt);
                return (
                  <button
                    key={item.id}
                    type="button"
                    className={`notif-bell-item${isUnread ? ' is-unread' : ''}`}
                    onClick={() => openItem(item.id, item.actionUrl, !isUnread)}
                  >
                    <span className="notif-bell-item-indicator" aria-hidden="true">
                      <span className={`notif-bell-dot${isUnread ? ' is-active' : ''}`} />
                    </span>
                    <span className="notif-bell-item-copy">
                      <span className="notif-bell-item-top">
                        <strong>{item.title}</strong>
                        {timeLabel && <time dateTime={item.createdAt ?? undefined}>{timeLabel}</time>}
                      </span>
                      {item.body && <small>{item.body}</small>}
                    </span>
                  </button>
                );
              })}
            </div>
          )}

          <div className="notif-bell-foot">
            <Link className="notif-bell-view-all" href="/notifications" onClick={() => setOpen(false)}>
              <span>View all notifications</span>
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                <path d="M5 12h14" />
                <path d="m12 5 7 7-7 7" />
              </svg>
            </Link>
          </div>
        </div>
      )}
    </div>
  );
}
