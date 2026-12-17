import { useRef } from 'react';
import type { PropsWithChildren, CSSProperties } from 'react';
import { useDialogFocus } from '../lib/useDialogFocus';

type Props = PropsWithChildren<{
  open: boolean;
  onClose: () => void;
  ariaLabel: string;
  dialogClassName?: string;
  dialogStyle?: CSSProperties;
}>;

export default function AccessibleDialog({
  open,
  onClose,
  ariaLabel,
  dialogClassName = 'admin-form-dialog',
  dialogStyle,
  children,
}: Props) {
  const dialogRef = useRef<HTMLElement | null>(null);
  useDialogFocus(open, dialogRef, onClose);

  if (!open) return null;

  return (
    <div
      className="admin-dialog-backdrop"
      role="presentation"
      onMouseDown={(event) => {
        if (event.target === event.currentTarget) {
          onClose();
        }
      }}
    >
      <section
        ref={dialogRef}
        className={dialogClassName}
        style={dialogStyle}
        role="dialog"
        aria-modal="true"
        aria-label={ariaLabel}
        tabIndex={-1}
      >
        {children}
      </section>
    </div>
  );
}
