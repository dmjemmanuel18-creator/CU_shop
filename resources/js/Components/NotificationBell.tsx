import { useEffect, useRef, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import type { SharedProps } from '../types';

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
            <strong>Notifications</strong>
            {unreadCount > 0 && (
              <button
                type="button"
                className="admin-text-link"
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
            <p className="notif-bell-empty">You have no notifications yet.</p>
          ) : (
            <div className="notif-bell-list">
              {recent.map((item) => (
                <button
                  key={item.id}
                  type="button"
                  className={`notif-bell-item${item.readAt ? '' : ' is-unread'}`}
                  onClick={() => openItem(item.id, item.actionUrl, Boolean(item.readAt))}
                >
                  <strong>{item.title}</strong>
                  {item.body && <small>{item.body}</small>}
                </button>
              ))}
            </div>
          )}

          <div className="notif-bell-foot">
            <Link href="/notifications" onClick={() => setOpen(false)}>View all notifications</Link>
          </div>
        </div>
      )}
    </div>
  );
}
