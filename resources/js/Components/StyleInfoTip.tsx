import { useCallback, useEffect, useId, useRef, useState } from 'react';
import type { MouseEvent } from 'react';
import { createPortal } from 'react-dom';

type Props = {
  text: string;
  label?: string;
};

type TipPosition = {
  top: number;
  left: number;
  placement: 'top' | 'bottom';
  arrowLeft: number;
};

const TOOLTIP_MAX_WIDTH = 240;
const VIEWPORT_PADDING = 10;
const OFFSET = 8;

export default function StyleInfoTip({ text, label }: Props) {
  const triggerRef = useRef<HTMLSpanElement | null>(null);
  const tooltipId = useId();
  const [open, setOpen] = useState(false);
  const [position, setPosition] = useState<TipPosition | null>(null);

  const computePosition = useCallback(() => {
    const el = triggerRef.current;
    if (!el || typeof window === 'undefined') return;
    const rect = el.getBoundingClientRect();
    const estimatedHeight = 84;
    const spaceAbove = rect.top - VIEWPORT_PADDING;
    const placement: 'top' | 'bottom' = spaceAbove >= estimatedHeight ? 'top' : 'bottom';

    const idealLeft = rect.left + rect.width / 2 - TOOLTIP_MAX_WIDTH / 2;
    const maxLeft = Math.max(VIEWPORT_PADDING, window.innerWidth - TOOLTIP_MAX_WIDTH - VIEWPORT_PADDING);
    const left = Math.min(Math.max(idealLeft, VIEWPORT_PADDING), maxLeft);
    const top = placement === 'top' ? rect.top - OFFSET : rect.bottom + OFFSET;
    const arrowLeft = Math.min(
      Math.max(rect.left + rect.width / 2 - left, 14),
      TOOLTIP_MAX_WIDTH - 14,
    );

    setPosition({ top, left, placement, arrowLeft });
  }, []);

  const show = useCallback(() => {
    computePosition();
    setOpen(true);
  }, [computePosition]);

  const hide = useCallback(() => {
    setOpen(false);
  }, []);

  useEffect(() => {
    if (!open) return;
    const handleDismiss = () => setOpen(false);
    const handleKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape') setOpen(false);
    };
    window.addEventListener('scroll', handleDismiss, true);
    window.addEventListener('resize', handleDismiss);
    window.addEventListener('keydown', handleKeyDown);
    return () => {
      window.removeEventListener('scroll', handleDismiss, true);
      window.removeEventListener('resize', handleDismiss);
      window.removeEventListener('keydown', handleKeyDown);
    };
  }, [open]);

  function handleClick(event: MouseEvent<HTMLSpanElement>) {
    event.preventDefault();
    event.stopPropagation();
    if (open) {
      hide();
    } else {
      show();
    }
  }

  return (
    <>
      <span
        ref={triggerRef}
        className="shop-editor-info-tip"
        role="button"
        tabIndex={0}
        aria-label={label ? `About ${label}` : 'Property explanation'}
        aria-describedby={open ? tooltipId : undefined}
        onMouseEnter={show}
        onMouseLeave={hide}
        onFocus={show}
        onBlur={hide}
        onClick={handleClick}
        onKeyDown={(event) => {
          if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            event.stopPropagation();
            if (open) hide();
            else show();
          }
        }}
      >
        i
      </span>
      {open && position && typeof document !== 'undefined' && createPortal(
        <span
          id={tooltipId}
          role="tooltip"
          className={`shop-editor-info-popover shop-editor-info-popover--${position.placement}`}
          style={{
            top: position.top,
            left: position.left,
            width: TOOLTIP_MAX_WIDTH,
          }}
        >
          <span
            className="shop-editor-info-popover-arrow"
            style={{ left: position.arrowLeft }}
            aria-hidden="true"
          />
          {text}
        </span>,
        document.body,
      )}
    </>
  );
}
