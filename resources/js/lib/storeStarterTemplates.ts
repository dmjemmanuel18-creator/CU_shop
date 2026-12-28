import {
  createBlockByType,
  createColumnsBlock,
  generateBlockId,
  type BuilderNode,
  type BuilderPageTree,
  type BuilderThemeConfig,
} from './storeBuilderTypes';

export interface StoreTemplatePageBlueprint {
  slug: string;
  title: string;
  isHome: boolean;
  showInNav: boolean;
  seoTitle?: string;
  seoDescription?: string;
  summary: string;
  buildTree: () => BuilderPageTree;
}

export interface StoreStarterTemplate {
  key: string;
  name: string;
  vibe: string;
  bestFor: string;
  colorPreset: string;
  accentColor: string;
  backgroundColor: string;
  surfaceColor: string;
  textColor: string;
  mutedTextColor: string;
  borderColor: string;
  headingFont: string;
  bodyFont: string;
  buttonRadius: 'pill' | 'rounded' | 'sharp';
  cardStyle: 'elevated' | 'bordered' | 'flat' | 'glass';
  bannerStyle: 'emerald' | 'night' | 'paper';
  layoutStyle: 'grid' | 'menu' | 'list';
  headerVariant: 'classic' | 'centered' | 'minimal' | 'split';
  footerLayout: 'simple' | 'columns-2' | 'columns-3' | 'columns-4';
  highlights: string[];
  pages: StoreTemplatePageBlueprint[];
  buildTree: () => BuilderPageTree;
}

const vis = () => ({ desktop: true, tablet: true, mobile: true });

function subPageHeroSection(eyebrow: string, heading: string, copy: string, ctaLabel?: string, ctaHref?: string): BuilderNode {
  const children: BuilderNode[] = [
    { id: generateBlockId('blk'), type: 'badge', visibility: vis(), props: { text: eyebrow, icon: 'sparkles' }, style: { base: {} } },
    { id: generateBlockId('blk'), type: 'heading', visibility: vis(), props: { text: heading, level: 'h1' }, style: { base: {} } },
    { id: generateBlockId('blk'), type: 'text', visibility: vis(), props: { text: copy }, style: { base: { maxWidth: 640 } } },
  ];
  if (ctaLabel && ctaHref) {
    children.push({
      id: generateBlockId('blk'),
      type: 'button',
      visibility: vis(),
      props: { label: ctaLabel, href: ctaHref, variant: 'primary' },
      style: { base: { marginTop: 6 } },
    });
  }
  return {
    id: generateBlockId('sec'),
    type: 'section',
    label: `${heading} Header`,
    visibility: vis(),
    props: { layout: 'card', alignment: 'left', spacing: 'spacious' },
    style: { base: { paddingTop: 34, paddingBottom: 34 } },
    children,
  };
}

function faqAccordionSection(heading: string, qaPairs: [string, string][]): BuilderNode {
  return {
    id: generateBlockId('sec'),
    type: 'section',
    label: heading,
    visibility: vis(),
    props: { layout: 'default', alignment: 'left', spacing: 'normal' },
    style: { base: { paddingTop: 20, paddingBottom: 28 } },
    children: [
      { id: generateBlockId('blk'), type: 'heading', visibility: vis(), props: { text: heading, level: 'h2' }, style: { base: { marginBottom: 14 } } },
      {
        id: generateBlockId('acc'),
        type: 'accordion',
        label: 'FAQ List',
        visibility: vis(),
        props: {},
        style: { base: {} },
        children: qaPairs.map(([q, a], idx) => ({
          id: generateBlockId('aci'),
          type: 'accordion_item',
          label: q,
          visibility: vis(),
          props: { title: q, defaultOpen: idx === 0 },
          style: { base: {} },
          children: [
            { id: generateBlockId('blk'), type: 'text', visibility: vis(), props: { text: a }, style: { base: {} } },
          ],
        })),
      },
    ],
  };
}

function storyColumnsSection(leftHeading: string, leftCopy: string, rightHeading: string, rightCopy: string): BuilderNode {
  const cols = createColumnsBlock('2-equal');
  if (cols.children?.[0]) {
    cols.children[0].children = [
      { id: generateBlockId('blk'), type: 'heading', visibility: vis(), props: { text: leftHeading, level: 'h3' }, style: { base: {} } },
      { id: generateBlockId('blk'), type: 'text', visibility: vis(), props: { text: leftCopy }, style: { base: {} } },
    ];
  }
  if (cols.children?.[1]) {
    cols.children[1].children = [
      { id: generateBlockId('blk'), type: 'heading', visibility: vis(), props: { text: rightHeading, level: 'h3' }, style: { base: {} } },
      { id: generateBlockId('blk'), type: 'text', visibility: vis(), props: { text: rightCopy }, style: { base: {} } },
    ];
  }
  return {
    id: generateBlockId('sec'),
    type: 'section',
    label: 'Two-Column Story',
    visibility: vis(),
    props: { layout: 'default', alignment: 'left', spacing: 'normal' },
    style: { base: { paddingTop: 20, paddingBottom: 24 } },
    children: [cols],
  };
}

export const STORE_STARTER_TEMPLATES: StoreStarterTemplate[] = [
  {
    key: 'campus_classic',
    name: 'Campus Classic',
    vibe: 'Balanced & Trustworthy',
    bestFor: 'Everyday student essentials, stationery & hybrid shops',
    colorPreset: 'campus_emerald',
    accentColor: '#059669',
    backgroundColor: '#F8FAFC',
    surfaceColor: '#FFFFFF',
    textColor: '#0F172A',
    mutedTextColor: '#64748B',
    borderColor: '#E2E8F0',
    headingFont: 'Manrope',
    bodyFont: 'DM Sans',
    buttonRadius: 'pill',
    cardStyle: 'elevated',
    bannerStyle: 'emerald',
    layoutStyle: 'grid',
    headerVariant: 'classic',
    footerLayout: 'columns-3',
    highlights: ['3 Full Pages', 'Smart Promo Carousel', 'About & Story', 'FAQ & Policies'],
    pages: [
      {
        slug: 'home',
        title: 'Home',
        isHome: true,
        showInNav: true,
        summary: 'Hero banner, quick facts, smart promo carousel, full catalog & reviews',
        buildTree: () => ({
          version: 2,
          stickers: [],
          nodes: [
            createBlockByType('hero'),
            createBlockByType('shop_details'),
            createBlockByType('product_showcase'),
            createBlockByType('catalog'),
            createBlockByType('reviews_showcase'),
            createBlockByType('call_to_action'),
          ],
        }),
      },
      {
        slug: 'about',
        title: 'About Us',
        isHome: false,
        showInNav: true,
        seoTitle: 'About Us - Campus Store',
        seoDescription: 'Learn our campus story, quality promise, and hall pickup hours.',
        summary: 'Brand story, trust badges, campus pickup locations & opening hours',
        buildTree: () => ({
          version: 2,
          stickers: [],
          nodes: [
            subPageHeroSection(
              'OUR STORY',
              'Built by students, for everyday campus life.',
              'We curate dependable, fairly priced essentials delivered right across Covenant University halls with transparent tracking and quick replies.',
            ),
            createBlockByType('trust_bar'),
            storyColumnsSection(
              'Quality you can check before you leave',
              'Every item is inspected before campus handover so what you see in photos is exactly what arrives.',
              'Fast pickup & hall drop-off',
              'Order online with Paystack or reach us directly on WhatsApp to coordinate pickup between classes.',
            ),
            createBlockByType('campus_details'),
            createBlockByType('hours'),
          ],
        }),
      },
      {
        slug: 'faq',
        title: 'FAQ & Policies',
        isHome: false,
        showInNav: true,
        seoTitle: 'FAQ & Order Policies',
        seoDescription: 'Answers about campus delivery, payment options, and return policies.',
        summary: 'Interactive FAQ accordion, order policies & direct seller contact',
        buildTree: () => ({
          version: 2,
          stickers: [],
          nodes: [
            subPageHeroSection(
              'HELP & POLICIES',
              'Frequently Asked Questions',
              'Everything you need to know about ordering, campus pickup spots, and exchanges.',
            ),
            faqAccordionSection('Common Buyer Questions', [
              ['How fast is campus pickup or hall delivery?', 'Most in-stock items are ready for same-day pickup or hall delivery within 30 to 90 minutes during opening hours.'],
              ['Can I pay online safely?', 'Yes. Online checkout is powered by Paystack with automatic order confirmation and digital receipts.'],
              ['What if an item does not fit or has an issue?', 'Message us directly via our contact channels within 24 hours of pickup so we can arrange an exchange or resolution.'],
            ]),
            createBlockByType('policies'),
            createBlockByType('contact'),
          ],
        }),
      },
    ],
    buildTree: () => STORE_STARTER_TEMPLATES[0].pages[0].buildTree(),
  },
  {
    key: 'streetwear_drop',
    name: 'Streetwear Drop',
    vibe: 'Dark Editorial & High-Energy',
    bestFor: 'Apparel, sneakers, merch drops & limited editions',
    colorPreset: 'midnight_drop',
    accentColor: '#10B981',
    backgroundColor: '#0B1120',
    surfaceColor: '#131C31',
    textColor: '#F8FAFC',
    mutedTextColor: '#94A3B8',
    borderColor: '#1E293B',
    headingFont: 'Syne',
    bodyFont: 'Space Grotesk',
    buttonRadius: 'sharp',
    cardStyle: 'bordered',
    bannerStyle: 'night',
    layoutStyle: 'grid',
    headerVariant: 'split',
    footerLayout: 'columns-3',
    highlights: ['4 Full Pages', 'Smart Hero Carousel', 'Lookbook Page', 'Sizing & Drops'],
    pages: [
      {
        slug: 'home',
        title: 'Drop Home',
        isHome: true,
        showInNav: true,
        summary: 'Marquee ticker, smart hero carousel, flash countdown, coupons & catalog',
        buildTree: () => ({
          version: 2,
          stickers: [],
          nodes: [
            createBlockByType('marquee'),
            createBlockByType('hero_carousel'),
            createBlockByType('flash_countdown'),
            createBlockByType('coupon_bar'),
            createBlockByType('product_showcase'),
            createBlockByType('catalog'),
            createBlockByType('reviews_showcase'),
          ],
        }),
      },
      {
        slug: 'lookbook',
        title: 'Lookbook',
        isHome: false,
        showInNav: true,
        seoTitle: 'Campus Lookbook & Drop Archive',
        seoDescription: 'See our latest streetwear pieces styled across campus.',
        summary: 'Editorial masonry gallery with lightbox, product spotlight & newest carousel',
        buildTree: () => ({
          version: 2,
          stickers: [],
          nodes: [
            subPageHeroSection(
              'SEASON LOOKBOOK',
              'Styled Across Campus.',
              'Click any photo to zoom in full-screen, then grab the exact drop below before sizes sell out.',
            ),
            {
              ...createBlockByType('lookbook_gallery'),
              props: { eyebrow: 'EDITORIAL', heading: 'Latest Fits', displayMode: 'masonry', columns: 3, images: [], layout: 'wide', spacing: 'normal' },
            },
            createBlockByType('product_spotlight'),
            {
              ...createBlockByType('product_showcase'),
              props: { eyebrow: 'SHOP THE LOOK', heading: 'Featured Pieces', displayMode: 'carousel', smartQuery: 'newest', limit: 6, layout: 'default', spacing: 'normal' },
            },
          ],
        }),
      },
      {
        slug: 'sizing',
        title: 'Sizing & Drops',
        isHome: false,
        showInNav: true,
        seoTitle: 'Size Guide & Pre-Order Drops',
        seoDescription: 'Fit guide, care tips, and pre-order drop schedules.',
        summary: 'Pre-order showcase, sizing FAQ accordion & return policy',
        buildTree: () => ({
          version: 2,
          stickers: [],
          nodes: [
            subPageHeroSection(
              'FIT & SCHEDULE',
              'Sizing Guide & Drop Info',
              'Not sure whether to size up for a boxy fit? Check our quick fit guide and pre-order drop rules below.',
            ),
            {
              ...createBlockByType('product_showcase'),
              props: { eyebrow: 'UPCOMING DROPS', heading: 'Available for Pre-Order', displayMode: 'carousel', smartQuery: 'preorders', limit: 6, layout: 'default', spacing: 'normal' },
            },
            faqAccordionSection('Sizing & Care FAQ', [
              ['Are tees and hoodies oversized or true-to-size?', 'Our heavyweight streetwear cuts have a relaxed boxy fit. Pick your normal size for a clean drape or size up one for an oversized look.'],
              ['How do pre-order drops work?', 'Reserve your piece online to lock in your size. We message you as soon as the batch lands on campus for pickup.'],
              ['Can I swap sizes if it does not fit?', 'Unworn items with tags intact can be exchanged within 48 hours subject to size availability.'],
            ]),
            createBlockByType('policies'),
          ],
        }),
      },
      {
        slug: 'about',
        title: 'About',
        isHome: false,
        showInNav: true,
        summary: 'Brand manifesto, trust bar & direct socials',
        buildTree: () => ({
          version: 2,
          stickers: [],
          nodes: [
            subPageHeroSection(
              'THE LABEL',
              'Limited Runs. Zero Restocks.',
              'Designed in small numbered batches for students who want statement pieces that stand out from regular campus wear.',
            ),
            createBlockByType('trust_bar'),
            createBlockByType('contact'),
          ],
        }),
      },
    ],
    buildTree: () => STORE_STARTER_TEMPLATES[1].pages[0].buildTree(),
  },
  {
    key: 'bites_cafe',
    name: 'Bites & Cafe Menu',
    vibe: 'Warm, Appetizing & Fast-Order',
    bestFor: 'Food vendors, bakeries, smoothies & night snacks',
    colorPreset: 'warm_terracotta',
    accentColor: '#C2410C',
    backgroundColor: '#FFFBF6',
    surfaceColor: '#FFFFFF',
    textColor: '#291811',
    mutedTextColor: '#785B4A',
    borderColor: '#F0E4D7',
    headingFont: 'Fraunces',
    bodyFont: 'DM Sans',
    buttonRadius: 'pill',
    cardStyle: 'elevated',
    bannerStyle: 'paper',
    layoutStyle: 'menu',
    headerVariant: 'classic',
    footerLayout: 'columns-3',
    highlights: ['3 Full Pages', 'Live Menu Board', 'Coupon Strip', 'Delivery & Hours Page'],
    pages: [
      {
        slug: 'home',
        title: 'Home',
        isHome: true,
        showInNav: true,
        summary: 'Coupon bar, hero, quick facts, 2-column menu board & hot combo deals',
        buildTree: () => ({
          version: 2,
          stickers: [],
          nodes: [
            createBlockByType('coupon_bar'),
            createBlockByType('hero'),
            createBlockByType('shop_details'),
            createBlockByType('menu_board'),
            {
              ...createBlockByType('product_showcase'),
              props: {
                eyebrow: 'COMBO SPECIALS',
                heading: 'Hot Campus Deals',
                description: 'Discounted combos and popular bites ready for fast hall drop-off.',
                displayMode: 'carousel',
                smartQuery: 'promo_priority',
                limit: 6,
                layout: 'default',
                spacing: 'normal',
              },
            },
            createBlockByType('reviews_showcase'),
          ],
        }),
      },
      {
        slug: 'menu',
        title: 'Full Menu',
        isHome: false,
        showInNav: true,
        seoTitle: 'Full Food & Drinks Menu',
        seoDescription: 'Browse fresh meals, snacks, drinks, and campus combo deals.',
        summary: 'Category tiles, complete menu board & full searchable catalog',
        buildTree: () => ({
          version: 2,
          stickers: [],
          nodes: [
            subPageHeroSection(
              'FRESHLY PREPARED',
              "Today's Full Menu",
              'Order ahead between lectures or grab a late-night snack pack straight to your hall.',
            ),
            createBlockByType('category_tiles'),
            createBlockByType('menu_board'),
            createBlockByType('catalog'),
          ],
        }),
      },
      {
        slug: 'delivery',
        title: 'Delivery & Hours',
        isHome: false,
        showInNav: true,
        seoTitle: 'Hall Delivery Zones & Opening Hours',
        seoDescription: 'Check kitchen hours, campus hall delivery fees, and bulk order notes.',
        summary: 'Campus delivery fees, live open/closed hours, FAQ & contact',
        buildTree: () => ({
          version: 2,
          stickers: [],
          nodes: [
            subPageHeroSection(
              'FAST CAMPUS DROP-OFF',
              'Hall Delivery & Kitchen Hours',
              'See where we deliver across campus, current delivery fees, and how to place group or fellowship orders.',
            ),
            createBlockByType('campus_details'),
            createBlockByType('hours'),
            faqAccordionSection('Ordering & Allergens FAQ', [
              ['How long does prep and delivery take?', 'Fresh orders typically arrive within 20 to 45 minutes depending on hall distance and peak lunch rush.'],
              ['Do you take bulk or birthday tray orders?', 'Yes! Send us a message at least 24 hours ahead for group packs, event trays, or custom cakes.'],
            ]),
            createBlockByType('contact'),
          ],
        }),
      },
    ],
    buildTree: () => STORE_STARTER_TEMPLATES[2].pages[0].buildTree(),
  },
  {
    key: 'beauty_studio',
    name: 'Beauty & Services Studio',
    vibe: 'Soft Editorial & Booking-First',
    bestFor: 'Hair/barbers, makeup, skincare, photography & tailoring',
    colorPreset: 'blush_studio',
    accentColor: '#BE185D',
    backgroundColor: '#FFF8FB',
    surfaceColor: '#FFFFFF',
    textColor: '#3B0D24',
    mutedTextColor: '#7A5065',
    borderColor: '#F7DFEA',
    headingFont: 'Playfair Display',
    bodyFont: 'Plus Jakarta Sans',
    buttonRadius: 'pill',
    cardStyle: 'elevated',
    bannerStyle: 'paper',
    layoutStyle: 'list',
    headerVariant: 'centered',
    footerLayout: 'columns-3',
    highlights: ['4 Full Pages', 'Before / After Slider', 'Services & Rates', 'Portfolio Gallery'],
    pages: [
      {
        slug: 'home',
        title: 'Home',
        isHome: true,
        showInNav: true,
        summary: 'Centered hero, trust bar, before/after slider, services menu & reviews',
        buildTree: () => ({
          version: 2,
          stickers: [],
          nodes: [
            createBlockByType('hero'),
            createBlockByType('trust_bar'),
            createBlockByType('before_after'),
            createBlockByType('menu_board'),
            createBlockByType('catalog'),
            createBlockByType('reviews_showcase'),
            createBlockByType('contact'),
          ],
        }),
      },
      {
        slug: 'services',
        title: 'Services & Rates',
        isHome: false,
        showInNav: true,
        seoTitle: 'Services Menu & Booking Rates',
        seoDescription: 'Transparent student pricing, session durations, and booking policies.',
        summary: 'Coupon perks, service rate board, opening hours & booking policies',
        buildTree: () => ({
          version: 2,
          stickers: [],
          nodes: [
            subPageHeroSection(
              'RATE CARD',
              'Services & Transparent Pricing',
              'Browse every session package, duration estimate, and add-on below, then book your preferred slot.',
            ),
            createBlockByType('coupon_bar'),
            createBlockByType('menu_board'),
            createBlockByType('hours'),
            createBlockByType('policies'),
          ],
        }),
      },
      {
        slug: 'gallery',
        title: 'Gallery',
        isHome: false,
        showInNav: true,
        seoTitle: 'Client Transformations & Lookbook',
        seoDescription: 'Real client results, before-and-after comparisons, and verified reviews.',
        summary: 'Lookbook gallery with lightbox, before/after comparison & reviews',
        buildTree: () => ({
          version: 2,
          stickers: [],
          nodes: [
            subPageHeroSection(
              'PORTFOLIO',
              'Real Client Results',
              'Explore our recent campus bookings and drag the slider to see the transformation up close.',
            ),
            createBlockByType('lookbook_gallery'),
            createBlockByType('before_after'),
            createBlockByType('reviews_showcase'),
          ],
        }),
      },
      {
        slug: 'faq',
        title: 'Booking FAQ',
        isHome: false,
        showInNav: true,
        summary: 'Prep checklist FAQ accordion & direct booking contact',
        buildTree: () => ({
          version: 2,
          stickers: [],
          nodes: [
            subPageHeroSection(
              'BEFORE YOUR APPOINTMENT',
              'Booking & Prep Guide',
              'Quick notes to make sure your session starts on time and turns out flawless.',
            ),
            faqAccordionSection('Appointment Questions', [
              ['How do I lock in an appointment slot?', 'Choose a service from our menu, submit your preferred date & time, and we confirm promptly.'],
              ['Can I reschedule if my lecture timetable changes?', 'Yes - let us know at least 3 hours beforehand and we will happily move your slot.'],
            ]),
            createBlockByType('contact'),
          ],
        }),
      },
    ],
    buildTree: () => STORE_STARTER_TEMPLATES[3].pages[0].buildTree(),
  },
  {
    key: 'tech_gadgets_lab',
    name: 'Tech & Gadgets Lab',
    vibe: 'Crisp Cyber Navy & High-Contrast',
    bestFor: 'Accessories, laptops, audio gear & phone repairs',
    colorPreset: 'cyber_ocean',
    accentColor: '#0284C7',
    backgroundColor: '#09131F',
    surfaceColor: '#102033',
    textColor: '#F0F9FF',
    mutedTextColor: '#93B3CC',
    borderColor: '#1D3552',
    headingFont: 'Space Grotesk',
    bodyFont: 'Inter',
    buttonRadius: 'rounded',
    cardStyle: 'glass',
    bannerStyle: 'night',
    layoutStyle: 'grid',
    headerVariant: 'split',
    footerLayout: 'columns-4',
    highlights: ['3 Full Pages', 'Smart Hero Carousel', 'Deals & Bundles', 'Warranty & Support'],
    pages: [
      {
        slug: 'home',
        title: 'Home',
        isHome: true,
        showInNav: true,
        summary: 'Smart hero carousel, warranty trust bar, product spotlight, newest arrivals & catalog',
        buildTree: () => ({
          version: 2,
          stickers: [],
          nodes: [
            createBlockByType('hero_carousel'),
            createBlockByType('trust_bar'),
            createBlockByType('product_spotlight'),
            {
              ...createBlockByType('product_showcase'),
              props: {
                eyebrow: 'NEW IN LAB',
                heading: 'Latest Tech Arrivals',
                displayMode: 'carousel',
                smartQuery: 'newest',
                limit: 6,
                layout: 'default',
                spacing: 'normal',
              },
            },
            createBlockByType('catalog'),
            createBlockByType('reviews_showcase'),
          ],
        }),
      },
      {
        slug: 'deals',
        title: 'Deals & Bundles',
        isHome: false,
        showInNav: true,
        seoTitle: 'Flash Tech Deals & Student Bundles',
        seoDescription: 'Discounted chargers, audio gear, laptop accessories, and active coupons.',
        summary: 'Flash countdown, click-to-copy coupon bar & active promo showcase',
        buildTree: () => ({
          version: 2,
          stickers: [],
          nodes: [
            createBlockByType('flash_countdown'),
            createBlockByType('coupon_bar'),
            {
              ...createBlockByType('product_showcase'),
              props: {
                eyebrow: 'PRICE DROPS',
                heading: 'Active Discounts & Promos',
                displayMode: 'grid',
                columns: 3,
                smartQuery: 'on_promo',
                limit: 9,
                layout: 'default',
                spacing: 'normal',
              },
            },
            createBlockByType('category_tiles'),
          ],
        }),
      },
      {
        slug: 'support',
        title: 'Warranty & Support',
        isHome: false,
        showInNav: true,
        seoTitle: 'Warranty, Repairs & Tech Support',
        seoDescription: 'Testing guarantees, swap policy, and direct technician contact.',
        summary: 'Warranty FAQ accordion, order policies & direct tech support channels',
        buildTree: () => ({
          version: 2,
          stickers: [],
          nodes: [
            subPageHeroSection(
              'TESTED & VERIFIED',
              'Warranty & Campus Tech Support',
              'Every gadget is tested before handover. Check our swap warranty and reach out if you need help picking compatible gear.',
            ),
            faqAccordionSection('Warranty & Compatibility FAQ', [
              ['Are gadgets tested before pickup?', 'Yes - we verify charging, audio, and battery health with you at pickup.'],
              ['Do accessories come with a replacement guarantee?', 'Factory-defective cables, buds, or adapters can be swapped within 7 days with your Campus Store receipt.'],
            ]),
            createBlockByType('policies'),
            createBlockByType('contact'),
          ],
        }),
      },
    ],
    buildTree: () => STORE_STARTER_TEMPLATES[4].pages[0].buildTree(),
  },
  {
    key: 'minimal_boutique',
    name: 'Minimal Boutique',
    vibe: 'Airy Botanical & Gallery-Led',
    bestFor: 'Jewelry, gifts, thrift curation, books & decor',
    colorPreset: 'sage_boutique',
    accentColor: '#2F6F55',
    backgroundColor: '#F5F7F4',
    surfaceColor: '#FFFFFF',
    textColor: '#1B2E25',
    mutedTextColor: '#5C7066',
    borderColor: '#DCE6DF',
    headingFont: 'Outfit',
    bodyFont: 'Inter',
    buttonRadius: 'rounded',
    cardStyle: 'flat',
    bannerStyle: 'paper',
    layoutStyle: 'grid',
    headerVariant: 'minimal',
    footerLayout: 'columns-2',
    highlights: ['3 Full Pages', 'Collection Tiles', 'Collections Page', 'Our Story Page'],
    pages: [
      {
        slug: 'home',
        title: 'Home',
        isHome: true,
        showInNav: true,
        summary: 'Editorial hero, collection tiles, smart showcase, catalog & reviews',
        buildTree: () => ({
          version: 2,
          stickers: [],
          nodes: [
            createBlockByType('hero'),
            createBlockByType('category_tiles'),
            createBlockByType('product_showcase'),
            createBlockByType('catalog'),
            createBlockByType('reviews_showcase'),
          ],
        }),
      },
      {
        slug: 'collections',
        title: 'Collections',
        isHome: false,
        showInNav: true,
        seoTitle: 'Curated Collections & Gift Ideas',
        seoDescription: 'Browse curated categories, spotlight finds, and lookbook highlights.',
        summary: 'Category tiles, product spotlight & editorial lookbook gallery',
        buildTree: () => ({
          version: 2,
          stickers: [],
          nodes: [
            subPageHeroSection(
              'CURATED FINDS',
              'Browse Our Collections',
              'Thoughtfully selected pieces for dorm styling, gifting, and everyday aesthetics.',
            ),
            createBlockByType('category_tiles'),
            createBlockByType('product_spotlight'),
            createBlockByType('lookbook_gallery'),
          ],
        }),
      },
      {
        slug: 'story',
        title: 'Our Story',
        isHome: false,
        showInNav: true,
        seoTitle: 'Our Story & Gift Packaging',
        seoDescription: 'About our campus boutique, gift wrapping, and pickup details.',
        summary: 'Two-column story, campus pickup details, policies & contact',
        buildTree: () => ({
          version: 2,
          stickers: [],
          nodes: [
            subPageHeroSection(
              'ABOUT THE BOUTIQUE',
              'Small Details Make the Difference.',
              'Every order is carefully wrapped and ready for gifting or personal keepsakes.',
            ),
            storyColumnsSection(
              'Curated with intention',
              'We focus on timeless pieces that elevate everyday student spaces without stretching your budget.',
              'Complimentary gift notes',
              'Ordering a birthday or roomie surprise? Drop your message in the order notes at checkout.',
            ),
            createBlockByType('campus_details'),
            createBlockByType('policies'),
            createBlockByType('contact'),
          ],
        }),
      },
    ],
    buildTree: () => STORE_STARTER_TEMPLATES[5].pages[0].buildTree(),
  },
];

export function applyTemplateThemeTokens(
  template: StoreStarterTemplate,
  currentTheme: BuilderThemeConfig,
): BuilderThemeConfig {
  return {
    ...currentTheme,
    colorPreset: template.colorPreset,
    accentColor: template.accentColor,
    backgroundColor: template.backgroundColor,
    surfaceColor: template.surfaceColor,
    textColor: template.textColor,
    mutedTextColor: template.mutedTextColor,
    borderColor: template.borderColor,
    headingFont: template.headingFont,
    bodyFont: template.bodyFont,
    buttonRadius: template.buttonRadius,
    cardStyle: template.cardStyle,
    bannerStyle: template.bannerStyle,
    layoutStyle: template.layoutStyle,
    header: {
      variant: template.headerVariant,
      sticky: currentTheme.header?.sticky ?? true,
      showSearch: currentTheme.header?.showSearch ?? false,
      showAllShopsLink: currentTheme.header?.showAllShopsLink ?? true,
      announcementText: currentTheme.header?.announcementText ?? '',
      announcementBg: currentTheme.header?.announcementBg ?? null,
      announcementTextColor: currentTheme.header?.announcementTextColor ?? null,
      navLinks: currentTheme.header?.navLinks ?? [],
    },
    footer: {
      ...currentTheme.footer,
      layout: template.footerLayout,
      columns:
        currentTheme.footer.columns && currentTheme.footer.columns.length > 0
          ? currentTheme.footer.columns
          : [
              {
                id: generateBlockId('fcol'),
                heading: 'Quick Links',
                text: '',
                links: [
                  { id: generateBlockId('flnk'), label: 'Shop Products', url: '#shopfront-products' },
                  { id: generateBlockId('flnk'), label: 'Track Order', url: '/track-order' },
                ],
              },
            ],
    },
  };
}


export type PageThemeCategory = 'home' | 'about' | 'menu' | 'lookbook' | 'deals' | 'faq';

export const PAGE_THEME_GROUPS: { key: PageThemeCategory; label: string; hint: string }[] = [
  { key: 'home', label: 'Home', hint: 'Main storefront landing layouts' },
  { key: 'about', label: 'About', hint: 'Brand story, pillars & pickup info' },
  { key: 'menu', label: 'Menu', hint: 'Menus, service rate cards & categories' },
  { key: 'lookbook', label: 'Gallery', hint: 'Lookbooks, before/after & spotlights' },
  { key: 'deals', label: 'Deals', hint: 'Flash countdowns, coupons & drops' },
  { key: 'faq', label: 'FAQ', hint: 'Accordions, policies, delivery & contact' },
];

export interface PageThemeVariant {
  id: string;
  category: PageThemeCategory;
  theme: StoreStarterTemplate;
  layoutBadge: string;
  description: string;
  buildPageTree: () => BuilderPageTree;
}

export function detectPageThemeCategory(slug: string, isHome: boolean): PageThemeCategory {
  if (isHome || slug === 'home') return 'home';
  const s = slug.toLowerCase();
  if (/(about|story|team|brand)/.test(s)) return 'about';
  if (/(menu|service|rate|price|catalog)/.test(s)) return 'menu';
  if (/(lookbook|gallery|portfolio|photo|style)/.test(s)) return 'lookbook';
  if (/(deal|drop|promo|sale|sizing|bundle|collection)/.test(s)) return 'deals';
  if (/(faq|help|policy|policies|support|warranty|delivery|contact|hour)/.test(s)) return 'faq';
  return 'about';
}

function buildTailoredPageForTheme(tpl: StoreStarterTemplate, category: PageThemeCategory): {
  layoutBadge: string;
  description: string;
  buildPageTree: () => BuilderPageTree;
} {
  // Prefer an exact matching page already authored inside the multi-page site template
  const exactMatch = tpl.pages.find((pg) => detectPageThemeCategory(pg.slug, pg.isHome) === category);
  if (exactMatch) {
    return {
      layoutBadge: `${tpl.headerVariant} · ${tpl.cardStyle}`,
      description: exactMatch.summary,
      buildPageTree: exactMatch.buildTree,
    };
  }

  // Otherwise craft a unique page layout tailored to BOTH the page's requirements AND this parent theme's style
  if (category === 'about') {
    return {
      layoutBadge: `${tpl.headingFont} Story`,
      description: `${tpl.name}-styled story header, trust badges, campus pickup & contact`,
      buildPageTree: () => ({
        version: 2,
        stickers: [],
        nodes: [
          ...(tpl.key === 'streetwear_drop' ? [createBlockByType('marquee')] : []),
          subPageHeroSection(
            tpl.vibe.toUpperCase(),
            `Inside ${tpl.name}`,
            `Discover what makes our campus store different - curated quality, transparent pricing, and fast Covenant University pickup.`,
          ),
          createBlockByType('trust_bar'),
          storyColumnsSection(
            'Crafted for campus life',
            'Every order is carefully checked before handover so you get dependable value right on campus.',
            'Direct student support',
            'Reach us anytime for sizing help, custom requests, or quick hall pickup coordination.',
          ),
          createBlockByType('campus_details'),
          createBlockByType('contact'),
        ],
      }),
    };
  }

  if (category === 'menu') {
    return {
      layoutBadge: `${tpl.layoutStyle} Menu`,
      description: `${tpl.name}-styled menu board, category filters & quick-add pricing`,
      buildPageTree: () => ({
        version: 2,
        stickers: [],
        nodes: [
          subPageHeroSection(
            'MENU & RATES',
            'Browse Our Full Menu',
            'Clear campus pricing with instant add-to-cart and active promo highlights.',
          ),
          createBlockByType('coupon_bar'),
          createBlockByType('category_tiles'),
          createBlockByType('menu_board'),
          createBlockByType('hours'),
        ],
      }),
    };
  }

  if (category === 'lookbook') {
    const galleryMode = tpl.key === 'streetwear_drop' ? 'masonry' : tpl.key === 'minimal_boutique' ? 'grid' : 'carousel';
    return {
      layoutBadge: `${galleryMode} Gallery`,
      description: `${tpl.name}-styled ${galleryMode} lookbook, product spotlight & reviews`,
      buildPageTree: () => ({
        version: 2,
        stickers: [],
        nodes: [
          subPageHeroSection(
            'VISUAL GALLERY',
            'Lookbook & Highlights',
            'Tap any image to inspect full-screen, then jump straight to featured items below.',
          ),
          {
            ...createBlockByType('lookbook_gallery'),
            props: {
              eyebrow: 'SHOWCASE',
              heading: 'Campus Gallery',
              displayMode: galleryMode,
              columns: tpl.key === 'minimal_boutique' ? 2 : 3,
              images: [],
              layout: 'wide',
              spacing: 'normal',
            },
          },
          ...(tpl.key === 'beauty_studio' ? [createBlockByType('before_after')] : []),
          createBlockByType('product_spotlight'),
          createBlockByType('reviews_showcase'),
        ],
      }),
    };
  }

  if (category === 'deals') {
    return {
      layoutBadge: 'Promo Priority',
      description: `${tpl.name}-styled flash countdown, click-to-copy vouchers & promo grid`,
      buildPageTree: () => ({
        version: 2,
        stickers: [],
        nodes: [
          ...(tpl.key === 'streetwear_drop' || tpl.key === 'tech_gadgets_lab' ? [createBlockByType('marquee')] : []),
          createBlockByType('flash_countdown'),
          createBlockByType('coupon_bar'),
          {
            ...createBlockByType('product_showcase'),
            props: {
              eyebrow: 'TOP SAVINGS',
              heading: 'Active Discounts & Featured Deals',
              description: 'Automatically sorted by highest percentage off.',
              displayMode: tpl.key === 'tech_gadgets_lab' ? 'grid' : 'carousel',
              columns: 3,
              smartQuery: 'promo_priority',
              limit: 8,
              layout: 'default',
              spacing: 'normal',
            },
          },
          createBlockByType('product_spotlight'),
        ],
      }),
    };
  }

  // 'faq'
  return {
    layoutBadge: 'FAQ & Support',
    description: `${tpl.name}-styled FAQ accordion, delivery/hours, policies & direct chat`,
    buildPageTree: () => ({
      version: 2,
      stickers: [],
      nodes: [
        subPageHeroSection(
          'HELP & POLICIES',
          'Questions, Delivery & Policies',
          'Quick answers about ordering, campus pickup/delivery, and buyer protection.',
        ),
        faqAccordionSection('Frequently Asked Questions', [
          ['How quickly can I receive my order on campus?', 'In-stock orders are fulfilled same-day during opening hours via campus pickup or hall delivery.'],
          ['What payment options are accepted?', 'Pay safely online with Paystack or coordinate directly through our verified contact channels.'],
          ['How do returns or exchanges work?', 'Reach out within 24 hours of receiving your item so we can resolve any issue promptly.'],
        ]),
        createBlockByType('campus_details'),
        createBlockByType('policies'),
        createBlockByType('contact'),
      ],
    }),
  };
}

export function getPageThemesForGroup(category: PageThemeCategory): PageThemeVariant[] {
  return STORE_STARTER_TEMPLATES.map((tpl) => {
    const built = buildTailoredPageForTheme(tpl, category);
    return {
      id: `${tpl.key}__${category}`,
      category,
      theme: tpl,
      layoutBadge: built.layoutBadge,
      description: built.description,
      buildPageTree: built.buildPageTree,
    };
  });
}
