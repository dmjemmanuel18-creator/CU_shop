import type { ReactNode } from 'react';

export type IconName =
  | 'shopping-bag'
  | 'cart'
  | 'basket'
  | 'store'
  | 'search'
  | 'map-pin'
  | 'shirt'
  | 'book'
  | 'laptop'
  | 'package'
  | 'message'
  | 'user'
  | 'user-plus'
  | 'arrow-up-right'
  | 'arrow-right'
  | 'arrow-left'
  | 'truck'
  | 'sparkles'
  | 'wallet'
  | 'shield-check'
  | 'close'
  | 'check'
  | 'copy'
  | 'lock';

const paths: Record<IconName, ReactNode> = {
  'shopping-bag': <><path d="M5 8h14l1 12H4L5 8Z" /><path d="M9 8V6a3 3 0 0 1 6 0v2" /></>,
  cart: <><path d="M3 4h2l2.2 10.8a2 2 0 0 0 2 1.6h8.6a2 2 0 0 0 1.9-1.4L22 8H6" /><circle cx="10" cy="20" r="1.2" /><circle cx="18" cy="20" r="1.2" /></>,
  basket: <><path d="M3 11h18l-1.7 9H4.7L3 11Z" /><path d="m7 11 4-7m6 7-4-7M8 14l1 3m7-3-1 3" /></>,
  store: <><path d="M4 10v10h16V10M3 10l2-6h14l2 6" /><path d="M3 10c0 1.7 1.2 3 2.8 3S9 11.7 9 10c0 1.7 1.2 3 3 3s3-1.3 3-3c0 1.7 1.2 3 3 3s3-1.3 3-3M9 20v-5h6v5" /></>,
  search: <><circle cx="10.8" cy="10.8" r="6.8" /><path d="m16 16 4.5 4.5" /></>,
  'map-pin': <><path d="M19 10c0 5-7 11-7 11S5 15 5 10a7 7 0 1 1 14 0Z" /><circle cx="12" cy="10" r="2.2" /></>,
  shirt: <><path d="m8 5-5 3 2 4 3-1v9h8v-9l3 1 2-4-5-3-2 2h-4L8 5Z" /><path d="M10 7c0 1.5.8 2.5 2 2.5S14 8.5 14 7" /></>,
  book: <><path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H20v17H6.5A2.5 2.5 0 0 0 4 22V5.5Z" /><path d="M4 18a2 2 0 0 1 2-2h14M8 7h8m-8 4h7" /></>,
  laptop: <><rect x="5" y="4" width="14" height="11" rx="1.5" /><path d="M2.5 19h19l-1.5-3H4l-1.5 3Z" /></>,
  package: <><path d="m12 3 9 5-9 5-9-5 9-5Z" /><path d="M3 8v9l9 5 9-5V8M12 13v9m-4-17 9 5" /></>,
  message: <><path d="M20 11.5a7.5 7.5 0 0 1-7.5 7.5H6l-3 2v-6.5A7.5 7.5 0 1 1 20 11.5Z" /><path d="M8 11h.01M12 11h.01M16 11h.01" /></>,
  user: <><circle cx="12" cy="8" r="3.5" /><path d="M4.5 21a7.5 7.5 0 0 1 15 0" /></>,
  'user-plus': <><circle cx="9" cy="8" r="3.5" /><path d="M2.5 21a6.5 6.5 0 0 1 13 0m4-12v7m-3.5-3.5h7" /></>,
  'arrow-up-right': <><path d="M7 17 17 7M8 7h9v9" /></>,
  'arrow-right': <><path d="M4 12h15m-6-6 6 6-6 6" /></>,
  'arrow-left': <><path d="M20 12H5m6 6-6-6 6-6" /></>,
  truck: <><path d="M3 6h11v11H3zM14 10h4l3 3v4h-7z" /><circle cx="7.5" cy="19" r="1.5" /><circle cx="18" cy="19" r="1.5" /></>,
  sparkles: <><path d="m12 3 1.5 5.5L19 10l-5.5 1.5L12 17l-1.5-5.5L5 10l5.5-1.5L12 3Z" /><path d="m19 15 .8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8L19 15ZM5 3l.6 1.4L7 5l-1.4.6L5 7l-.6-1.4L3 5l1.4-.6L5 3Z" /></>,
  wallet: <><rect x="3" y="5" width="18" height="15" rx="2" /><path d="M3 8h18m-5 5h5m-3 0h.01" /></>,
  'shield-check': <><path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11Z" /><path d="m9 12 2 2 4-4" /></>,
  close: <><path d="m6 6 12 12M18 6 6 18" /></>,
  check: <path d="m5 12 4 4L19 6" />,
  copy: <><rect x="8" y="8" width="12" height="12" rx="2" /><path d="M16 8V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h3" /></>,
  lock: <><rect x="4" y="10" width="16" height="11" rx="2" /><path d="M8 10V7a4 4 0 0 1 8 0v3m-4 5v2" /></>,
};

interface IconProps {
  name: IconName;
  size?: number;
  className?: string;
}

export default function Icon({ name, size = 16, className }: IconProps) {
  return (
    <svg
      className={`site-icon${className ? ` ${className}` : ''}`}
      width={size}
      height={size}
      viewBox="0 0 24 24"
      fill="none"
      stroke="currentColor"
      strokeWidth="1.7"
      strokeLinecap="round"
      strokeLinejoin="round"
      aria-hidden="true"
      focusable="false"
    >
      {paths[name]}
    </svg>
  );
}
