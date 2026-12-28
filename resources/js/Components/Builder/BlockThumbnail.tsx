import type { ReactNode } from 'react';

/**
 * Tiny wireframe previews (160x100) shown on every card in the Block Palette so sellers can
 * recognise a layout at a glance. Colors come from CSS classes so they follow the builder theme.
 */

const R = (x: number, y: number, w: number, h: number, cls = 'wf-box', rx = 3) => (
  <rect key={`${cls}-${x}-${y}-${w}-${h}`} x={x} y={y} width={w} height={h} rx={rx} className={cls} />
);
const L = (x: number, y: number, w: number, cls = 'wf-line') => R(x, y, w, 4, cls, 2);
const C = (cx: number, cy: number, r: number, cls = 'wf-accent') => (
  <circle key={`c-${cx}-${cy}-${r}`} cx={cx} cy={cy} r={r} className={cls} />
);
const IMG = (x: number, y: number, w: number, h: number) => (
  <g key={`img-${x}-${y}`}>
    {R(x, y, w, h, 'wf-img', 4)}
    <path d={`M${x + 4} ${y + h - 5} l${w / 4} -${h / 3} l${w / 5} ${h / 5} l${w / 4} -${h / 3} l${w / 4} ${h / 2}`} className="wf-stroke" fill="none" />
    {C(x + w - 9, y + 9, 3.5, 'wf-sun')}
  </g>
);
const BTN = (x: number, y: number, w: number, cls = 'wf-accent') => R(x, y, w, 9, cls, 4.5);
const PROD = (x: number, y: number, w: number) => (
  <g key={`p-${x}-${y}`}>
    {R(x, y, w, 40, 'wf-card', 4)}
    {R(x + 3, y + 3, w - 6, 20, 'wf-img', 3)}
    {L(x + 4, y + 27, w * 0.55)}
    {R(x + 4, y + 33, w * 0.35, 3, 'wf-accent', 1.5)}
  </g>
);

const THUMBS: Record<string, ReactNode> = {
  // ---------- Presets ----------
  split_story: (
    <>
      {R(8, 10, 144, 80, 'wf-card', 6)}
      {R(16, 20, 26, 5, 'wf-accent-soft', 2.5)}
      {L(16, 32, 62, 'wf-dark')}
      {L(16, 40, 50, 'wf-dark')}
      {L(16, 52, 66)}
      {L(16, 58, 58)}
      {BTN(16, 70, 34)}
      {IMG(92, 18, 52, 64)}
    </>
  ),
  value_props_3col: (
    <>
      {[10, 58, 106].map((x) => (
        <g key={x}>
          {R(x, 20, 44, 60, 'wf-card', 5)}
          {R(x + 6, 27, 18, 4, 'wf-accent-soft', 2)}
          {L(x + 6, 38, 30, 'wf-dark')}
          {L(x + 6, 48, 32)}
          {L(x + 6, 55, 26)}
        </g>
      ))}
    </>
  ),
  bento_showcase: (
    <>
      {R(8, 10, 84, 80, 'wf-accent-soft', 6)}
      {L(16, 62, 44, 'wf-dark')}
      {L(16, 72, 56)}
      {C(30, 36, 10)}
      {R(98, 10, 54, 38, 'wf-card', 6)}
      {L(104, 20, 30, 'wf-dark')}
      {L(104, 30, 38)}
      {R(98, 52, 54, 38, 'wf-card', 6)}
      {L(104, 62, 30, 'wf-dark')}
      {L(104, 72, 38)}
    </>
  ),
  faq_section: (
    <>
      {L(40, 8, 80, 'wf-dark')}
      {[24, 42, 60, 78].map((y, i) => (
        <g key={y}>
          {R(14, y, 132, 14, 'wf-card', 4)}
          {L(20, y + 5, 72, 'wf-dark')}
          {R(134, y + 4, 6, 6, i === 0 ? 'wf-accent' : 'wf-line', 3)}
        </g>
      ))}
    </>
  ),
  gradient_promo_banner: (
    <>
      {R(6, 10, 148, 80, 'wf-gradient', 8)}
      {R(58, 22, 44, 6, 'wf-gold', 3)}
      {L(36, 36, 88, 'wf-white')}
      {L(48, 44, 64, 'wf-white')}
      {L(44, 54, 72, 'wf-white-soft')}
      {BTN(62, 68, 36, 'wf-gold')}
    </>
  ),

  // ---------- Containers & grids ----------
  section: (
    <>
      {R(4, 14, 152, 72, 'wf-band', 4)}
      {R(14, 24, 132, 52, 'wf-dashed', 4)}
      {L(24, 34, 70, 'wf-dark')}
      {L(24, 44, 100)}
      {L(24, 51, 84)}
      {BTN(24, 62, 30)}
    </>
  ),
  'cols-2': (
    <>
      {R(8, 16, 68, 68, 'wf-card', 5)}
      {R(84, 16, 68, 68, 'wf-card', 5)}
      {L(14, 26, 36, 'wf-dark')}
      {L(14, 36, 52)}
      {L(14, 43, 44)}
      {L(90, 26, 36, 'wf-dark')}
      {L(90, 36, 52)}
      {L(90, 43, 44)}
    </>
  ),
  'cols-60-40': (
    <>
      {R(8, 16, 88, 68, 'wf-card', 5)}
      {R(104, 16, 48, 68, 'wf-card', 5)}
      {L(14, 26, 48, 'wf-dark')}
      {L(14, 36, 70)}
      {L(14, 43, 62)}
      {IMG(108, 20, 40, 44)}
    </>
  ),
  'cols-3': (
    <>
      {[8, 58, 108].map((x) => (
        <g key={x}>
          {R(x, 16, 44, 68, 'wf-card', 5)}
          {L(x + 5, 26, 24, 'wf-dark')}
          {L(x + 5, 36, 32)}
          {L(x + 5, 43, 26)}
        </g>
      ))}
    </>
  ),
  'cols-4': (
    <>
      {[6, 45, 84, 123].map((x) => (
        <g key={x}>
          {R(x, 20, 31, 60, 'wf-card', 4)}
          {L(x + 4, 28, 16, 'wf-dark')}
          {L(x + 4, 38, 22)}
          {L(x + 4, 45, 18)}
        </g>
      ))}
    </>
  ),
  'cols-bento': (
    <>
      {R(8, 10, 84, 80, 'wf-accent-soft', 6)}
      {C(34, 40, 12)}
      {R(98, 10, 54, 38, 'wf-card', 6)}
      {R(98, 52, 54, 38, 'wf-card', 6)}
    </>
  ),
  stack: (
    <>
      {R(20, 12, 120, 76, 'wf-dashed', 6)}
      {R(30, 20, 100, 14, 'wf-card', 4)}
      {R(30, 40, 100, 14, 'wf-card', 4)}
      {R(30, 60, 100, 14, 'wf-card', 4)}
      <path d="M146 24 v52" className="wf-stroke" fill="none" />
    </>
  ),
  card: (
    <>
      {R(24, 8, 112, 84, 'wf-card wf-shadow', 8)}
      {R(34, 18, 28, 6, 'wf-accent-soft', 3)}
      {L(34, 32, 64, 'wf-dark')}
      {L(34, 44, 90)}
      {L(34, 51, 76)}
      {BTN(34, 68, 34)}
    </>
  ),
  tabs: (
    <>
      {R(10, 12, 38, 12, 'wf-accent', 6)}
      {R(52, 12, 38, 12, 'wf-line', 6)}
      {R(94, 12, 38, 12, 'wf-line', 6)}
      {R(10, 32, 140, 58, 'wf-card', 5)}
      {L(18, 42, 60, 'wf-dark')}
      {L(18, 54, 110)}
      {L(18, 61, 96)}
    </>
  ),
  accordion: (
    <>
      {R(12, 12, 136, 16, 'wf-card', 4)}
      {L(20, 18, 70, 'wf-dark')}
      {R(136, 16, 6, 6, 'wf-accent', 3)}
      {R(12, 32, 136, 32, 'wf-card', 4)}
      {L(20, 38, 80, 'wf-dark')}
      {L(20, 48, 112)}
      {L(20, 55, 90)}
      {R(12, 68, 136, 16, 'wf-card', 4)}
      {L(20, 74, 60, 'wf-dark')}
      {R(136, 72, 6, 6, 'wf-line', 3)}
    </>
  ),
  button_group: (
    <>
      {BTN(18, 40, 58)}
      {R(84, 40, 58, 9, 'wf-outline', 4.5)}
    </>
  ),

  // ---------- Content & media ----------
  heading: (
    <>
      {L(18, 34, 120, 'wf-dark')}
      {R(18, 46, 80, 6, 'wf-dark', 3)}
      {L(18, 62, 40, 'wf-accent')}
    </>
  ),
  text: (
    <>
      {[26, 36, 46, 56, 66].map((y, i) => L(18, y, i === 4 ? 70 : 124))}
    </>
  ),
  button: (
    <>
      {R(36, 36, 88, 26, 'wf-accent', 13)}
      {L(54, 47, 40, 'wf-white')}
      <path d="M104 49 h8 m-3 -3 l3 3 l-3 3" className="wf-stroke-white" fill="none" />
    </>
  ),
  image: <>{IMG(14, 10, 132, 80)}</>,
  badge: (
    <>
      {R(36, 38, 88, 24, 'wf-accent-soft', 12)}
      {C(50, 50, 4)}
      {L(60, 48, 54, 'wf-accent')}
    </>
  ),
  callout: (
    <>
      {R(10, 14, 140, 72, 'wf-accent-soft', 8)}
      {R(20, 24, 32, 5, 'wf-accent', 2.5)}
      {L(20, 36, 80, 'wf-dark')}
      {L(20, 46, 112)}
      {BTN(20, 62, 36)}
    </>
  ),
  icon_list: (
    <>
      {[16, 40, 64].map((y) => (
        <g key={y}>
          {R(16, y, 16, 16, 'wf-accent-soft', 5)}
          {C(24, y + 8, 3.5)}
          {L(40, y + 2, 64, 'wf-dark')}
          {L(40, y + 10, 92)}
        </g>
      ))}
    </>
  ),
  divider: (
    <>
      {L(14, 28, 70)}
      {R(14, 48, 132, 2, 'wf-dark', 1)}
      {L(14, 66, 90)}
    </>
  ),
  spacer: (
    <>
      {L(40, 12, 80)}
      {R(24, 30, 112, 40, 'wf-dashed', 4)}
      <path d="M80 34 v32 M74 40 l6 -6 l6 6 M74 60 l6 6 l6 -6" className="wf-stroke" fill="none" />
      {L(40, 82, 80)}
    </>
  ),

  // ---------- Live storefront sections ----------
  hero: (
    <>
      {R(6, 6, 148, 40, 'wf-gradient', 6)}
      {R(14, 30, 28, 28, 'wf-card wf-shadow', 8)}
      {C(28, 44, 7, 'wf-accent')}
      {L(50, 54, 52, 'wf-dark')}
      {L(50, 63, 72)}
      {BTN(14, 76, 38)}
      {R(58, 76, 38, 9, 'wf-outline', 4.5)}
    </>
  ),
  announcement: (
    <>
      {R(8, 36, 144, 26, 'wf-accent', 13)}
      {C(22, 49, 4, 'wf-gold')}
      {L(32, 47, 104, 'wf-white')}
    </>
  ),
  shop_details: (
    <>
      {R(6, 28, 148, 44, 'wf-card', 6)}
      {[14, 52, 90, 128].map((x) => (
        <g key={x}>
          {C(x + 8, 42, 5, 'wf-accent-soft')}
          {L(x, 54, 24, 'wf-dark')}
          {L(x, 61, 18)}
        </g>
      ))}
    </>
  ),
  catalog: (
    <>
      {R(8, 6, 88, 10, 'wf-card', 5)}
      {R(102, 6, 22, 10, 'wf-accent-soft', 5)}
      {R(128, 6, 24, 10, 'wf-line', 5)}
      {PROD(6, 24, 44)}
      {PROD(58, 24, 44)}
      {PROD(110, 24, 44)}
      {PROD(6, 68, 44)}
      {PROD(58, 68, 44)}
    </>
  ),
  contact: (
    <>
      {L(16, 12, 50, 'wf-dark')}
      {[28, 48, 68].map((y) => (
        <g key={y}>
          {R(16, y, 128, 14, 'wf-card', 7)}
          {C(28, y + 7, 4, 'wf-accent')}
          {L(38, y + 5, 52, 'wf-dark')}
        </g>
      ))}
    </>
  ),
  campus_details: (
    <>
      {L(16, 10, 56, 'wf-dark')}
      {C(22, 32, 5, 'wf-accent')}
      {L(32, 30, 70)}
      {C(22, 48, 5, 'wf-accent')}
      {L(32, 46, 84)}
      {R(16, 60, 128, 10, 'wf-card', 3)}
      {R(16, 74, 128, 10, 'wf-card', 3)}
    </>
  ),
  hours: (
    <>
      {L(16, 8, 50, 'wf-dark')}
      {R(112, 6, 32, 9, 'wf-accent-soft', 4.5)}
      {[22, 33, 44, 55, 66, 77].map((y, i) => (
        <g key={y}>
          {L(16, y, 34, i === 2 ? 'wf-accent' : 'wf-line')}
          {L(98, y, 46)}
        </g>
      ))}
    </>
  ),
  policies: (
    <>
      {L(16, 10, 56, 'wf-dark')}
      {R(16, 24, 128, 28, 'wf-card', 4)}
      {L(22, 30, 40, 'wf-dark')}
      {L(22, 40, 110)}
      {R(16, 58, 128, 28, 'wf-card', 4)}
      {L(22, 64, 40, 'wf-dark')}
      {L(22, 74, 96)}
    </>
  ),
  call_to_action: (
    <>
      {R(8, 24, 144, 52, 'wf-card wf-shadow', 8)}
      {L(18, 36, 58, 'wf-dark')}
      {L(18, 46, 74)}
      {R(18, 58, 30, 4, 'wf-line', 2)}
      {BTN(106, 44, 36)}
    </>
  ),

  // ---------- Phase 3 Commerce & Smart Query Carousels ----------
  hero_carousel: (
    <>
      {R(6, 10, 148, 76, 'wf-gradient', 8)}
      {R(16, 20, 32, 6, 'wf-gold', 3)}
      {L(16, 32, 62, 'wf-white')}
      {L(16, 40, 48, 'wf-white')}
      {L(16, 52, 34, 'wf-gold')}
      {BTN(16, 64, 36, 'wf-gold')}
      {IMG(96, 18, 48, 56)}
      {C(138, 20, 7, 'wf-gold')}
      {C(72, 92, 2.5, 'wf-accent')}
      {C(80, 92, 2.5, 'wf-line')}
      {C(88, 92, 2.5, 'wf-line')}
    </>
  ),
  product_showcase: (
    <>
      {L(10, 10, 62, 'wf-dark')}
      {C(134, 12, 5, 'wf-card')}
      {C(146, 12, 5, 'wf-accent')}
      {PROD(8, 24, 44)}
      {PROD(58, 24, 44)}
      {PROD(108, 24, 44)}
      {R(40, 26, 10, 6, 'wf-gold', 3)}
      {R(90, 26, 10, 6, 'wf-gold', 3)}
    </>
  ),
  product_spotlight: (
    <>
      {R(8, 10, 144, 80, 'wf-card wf-shadow', 7)}
      {IMG(14, 16, 58, 68)}
      {R(80, 20, 28, 5, 'wf-accent-soft', 2.5)}
      {L(80, 31, 56, 'wf-dark')}
      {L(80, 41, 34, 'wf-accent')}
      {L(80, 51, 60)}
      {BTN(80, 66, 46)}
    </>
  ),
  menu_board: (
    <>
      {L(12, 10, 56, 'wf-dark')}
      {[24, 54].map((y) =>
        [10, 84].map((x) => (
          <g key={`${x}-${y}`}>
            {R(x, y, 66, 24, 'wf-card', 4)}
            {R(x + 4, y + 4, 16, 16, 'wf-img', 3)}
            {L(x + 24, y + 6, 28, 'wf-dark')}
            {L(x + 24, y + 14, 18, 'wf-accent')}
          </g>
        )),
      )}
    </>
  ),
  category_tiles: (
    <>
      {[8, 58, 108].map((x) => (
        <g key={x}>
          {R(x, 18, 44, 64, 'wf-img', 6)}
          {R(x + 5, 62, 34, 13, 'wf-card', 4)}
          {L(x + 9, 67, 24, 'wf-dark')}
        </g>
      ))}
    </>
  ),
  flash_countdown: (
    <>
      {R(6, 16, 148, 68, 'wf-gradient', 8)}
      {L(16, 30, 64, 'wf-white')}
      {L(16, 40, 48, 'wf-white-soft')}
      {BTN(16, 56, 36, 'wf-gold')}
      {[88, 105, 122, 139].map((x) => (
        <g key={x}>
          {R(x, 34, 14, 22, 'wf-card', 3)}
          {L(x + 3, 43, 8, 'wf-dark')}
        </g>
      ))}
    </>
  ),
  coupon_bar: (
    <>
      {R(10, 30, 140, 40, 'wf-dashed', 8)}
      {R(18, 42, 48, 5, 'wf-dark', 2.5)}
      {L(18, 52, 62)}
      {R(96, 38, 46, 24, 'wf-accent-soft', 6)}
      {L(104, 48, 30, 'wf-accent')}
    </>
  ),
  reviews_showcase: (
    <>
      {L(10, 10, 56, 'wf-dark')}
      {[8, 84].map((x) => (
        <g key={x}>
          {R(x, 24, 68, 60, 'wf-card', 6)}
          {[0, 8, 16, 24, 32].map((dx) => C(x + 10 + dx, 34, 2.5, 'wf-gold'))}
          {L(x + 8, 46, 50)}
          {L(x + 8, 54, 42)}
          {L(x + 8, 68, 28, 'wf-dark')}
        </g>
      ))}
    </>
  ),
  lookbook_gallery: (
    <>
      {IMG(8, 10, 68, 80)}
      {IMG(82, 10, 70, 38)}
      {IMG(82, 52, 33, 38)}
      {IMG(119, 52, 33, 38)}
    </>
  ),
  before_after: (
    <>
      {R(12, 12, 68, 76, 'wf-img', 5)}
      {R(80, 12, 68, 76, 'wf-accent-soft', 5)}
      {R(79, 10, 2, 80, 'wf-dark', 1)}
      {C(80, 50, 9, 'wf-card')}
      {C(80, 50, 4, 'wf-accent')}
    </>
  ),
  marquee: (
    <>
      {R(4, 38, 152, 24, 'wf-gradient', 4)}
      {L(12, 48, 34, 'wf-white')}
      {C(54, 50, 2.5, 'wf-gold')}
      {L(64, 48, 38, 'wf-white')}
      {C(110, 50, 2.5, 'wf-gold')}
      {L(120, 48, 28, 'wf-white')}
    </>
  ),
  trust_bar: (
    <>
      {R(6, 28, 148, 44, 'wf-card', 6)}
      {[12, 48, 84, 120].map((x) => (
        <g key={x}>
          {C(x + 12, 41, 5, 'wf-accent-soft')}
          {L(x + 2, 52, 22, 'wf-dark')}
          {L(x + 4, 60, 18)}
        </g>
      ))}
    </>
  ),
};

export default function BlockThumbnail({ id }: { id: string }) {
  const art = THUMBS[id];
  return (
    <div className="builder-thumb" aria-hidden="true">
      <svg viewBox="0 0 160 100" preserveAspectRatio="xMidYMid meet">
        <rect x="0" y="0" width="160" height="100" className="wf-bg" />
        {art ?? R(40, 30, 80, 40, 'wf-card', 6)}
      </svg>
    </div>
  );
}
