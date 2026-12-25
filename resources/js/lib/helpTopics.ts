import type { IconName } from '../Components/Icon';

export interface HelpQuestion {
  q: string;
  a: string;
}

export interface HelpModule {
  id: string;
  title: string;
  shortTitle: string;
  audience: 'Everyone' | 'Buyers' | 'Sellers';
  icon: IconName;
  summary: string;
  quickLink?: { label: string; href: string };
  steps: { title: string; detail: string }[];
  faqs: HelpQuestion[];
}

export const HELP_MODULES: HelpModule[] = [
  {
    id: 'getting-started',
    title: 'Getting Started & Your Account',
    shortTitle: 'Accounts & Profile',
    audience: 'Everyone',
    icon: 'user',
    summary: 'Everything you need to create your Campus Store account, confirm your email, and keep your contact and hostel details up to date.',
    quickLink: { label: 'Open your profile', href: '/profile' },
    steps: [
      {
        title: 'Create your free account',
        detail: 'Tap Sign Up, enter your name, email address, and password. You can sign up as a regular shopper or start right away as a seller.',
      },
      {
        title: 'Confirm your email address',
        detail: 'Check your email inbox for your Campus Store confirmation link and tap it once. This unlocks ordering, saving favorites, and selling.',
      },
      {
        title: 'Save your hostel & contact details once',
        detail: 'In your Profile, add your hostel, room, and preferred way to chat (WhatsApp, Telegram, Snapchat, or Instagram). Next time you check out, we fill these in for you automatically.',
      },
    ],
    faqs: [
      {
        q: 'I signed up as a regular buyer — can I start selling later?',
        a: 'Yes! You do not need a new account. Tap Start Selling anywhere on the site, pick a selling plan, and your account switches to a seller account automatically.',
      },
      {
        q: 'What if I did not receive my email confirmation link?',
        a: 'Check your Spam or Promotions folder first. You can also tap "Resend confirmation email" on the verification notice screen to send a fresh link.',
      },
      {
        q: 'I forgot my password. How do I get back in?',
        a: 'Go to the Log In page, tap "Forgot password?", enter your email address, and follow the reset link we email you.',
      },
    ],
  },
  {
    id: 'exploring-marketplace',
    title: 'Browsing the Marketplace & Shops',
    shortTitle: 'Explore & Shops',
    audience: 'Buyers',
    icon: 'search',
    summary: 'How to discover products, filter campus shops that are open right now, save favorites, and get notified when sold-out items return.',
    quickLink: { label: 'Explore marketplace', href: '/explore' },
    steps: [
      {
        title: 'Browse by category or search directly',
        detail: 'Use the search bar or category icons on Home and Explore to find food, fashion, gadgets, books, beauty items, or campus services in seconds.',
      },
      {
        title: 'Check which shops are Open Now',
        detail: 'On the All Shops page, switch on the "Open now" filter to see student shops that are currently open based on their daily hours.',
      },
      {
        title: 'Save favorites & watch sold-out items',
        detail: 'Tap the heart on any item or shop to save it for later. If an item is currently out of stock, leave your email on its page to get an automatic alert the moment the seller restocks it.',
      },
    ],
    faqs: [
      {
        q: 'What is "Trending on Campus" and "Recently Viewed"?',
        a: 'Trending highlights items that Covenant University students have been checking out the most lately. Recently Viewed remembers items you opened so you can jump back to them easily.',
      },
      {
        q: 'How can I contact a seller before buying?',
        a: 'Open any shop or product page and tap the seller’s contact buttons. You will see every social platform the seller added — WhatsApp, Telegram, Snapchat, or Instagram.',
      },
    ],
  },
  {
    id: 'cart-checkout-payments',
    title: 'Shopping Cart, Checkout & Payments',
    shortTitle: 'Cart & Checkout',
    audience: 'Buyers',
    icon: 'cart',
    summary: 'Adding items from one or multiple sellers, choosing pickup or delivery, applying discount codes, and paying safely.',
    quickLink: { label: 'View your cart', href: '/cart' },
    steps: [
      {
        title: 'Add items to your cart',
        detail: 'Pick your size, color, or quantity on any item and add it to your cart. You can even add items from different campus shops at once and check out together.',
      },
      {
        title: 'Choose Pickup or Campus Delivery',
        detail: 'Select whether you want to pick up the item yourself on campus or have it delivered to your hostel or hall (delivery fee is shown clearly before you pay).',
      },
      {
        title: 'Pay securely or order via chat',
        detail: 'For online checkout, pay with card, bank transfer, or USSD through Paystack. For sellers who accept chat orders, you can place the order and message them directly to arrange payment.',
      },
    ],
    faqs: [
      {
        q: 'Can I use a shop coupon code at checkout?',
        a: 'Yes! If a shop shared a discount code, type it into the coupon box at checkout and tap Apply to see the discount deducted before you pay.',
      },
      {
        q: 'What is "Paystack charges" on my receipt?',
        a: 'That is the small standard payment-processing fee charged by Paystack for handling card and transfer payments securely.',
      },
      {
        q: 'What happens if I check out items from two different shops at once?',
        a: 'Campus Store neatly groups them into separate orders for each shop so you can pay for and track every shop’s delivery clearly.',
      },
    ],
  },
  {
    id: 'orders-pickup-tracking',
    title: 'Orders, Pickup Codes & Tracking',
    shortTitle: 'Orders & Tracking',
    audience: 'Buyers',
    icon: 'truck',
    summary: 'Follow your order from placement to handover, use optional pickup codes for extra safety, chat with your seller, and leave honest reviews.',
    quickLink: { label: 'Track an order', href: '/track-order' },
    steps: [
      {
        title: 'Follow every step of your order',
        detail: 'Open "My Orders" from your account menu (or visit Track an Order with your order number) to see when the seller is preparing your order or when it is ready.',
      },
      {
        title: 'Use your optional 6-digit Pickup Code',
        detail: 'If you turned on the pickup code at checkout, you will see a 6-digit number on your order page. Only share this code with the seller when you physically receive your item.',
      },
      {
        title: 'Chat inside the order & leave a review',
        detail: 'Use the built-in Order Chat to coordinate meetup times or ask questions. Once completed, rate the product and shop to help other students.',
      },
    ],
    faqs: [
      {
        q: 'Is the 6-digit pickup code compulsory?',
        a: 'No, it is completely optional. You can switch it on during checkout whenever you want extra handover confirmation.',
      },
      {
        q: 'Can I track an order without logging in?',
        a: 'Yes — open Track an Order and enter your order number along with the email address or phone number used for the order.',
      },
    ],
  },
  {
    id: 'refunds-disputes',
    title: 'Cancellations, Refunds & Disputes',
    shortTitle: 'Refunds & Disputes',
    audience: 'Buyers',
    icon: 'shield-check',
    summary: 'What to do if you change your mind, receive the wrong item, or need Campus Store support to step in.',
    quickLink: { label: 'Read refund policy', href: '/refund-policy' },
    steps: [
      {
        title: 'Cancel early if you change your mind',
        detail: 'If your order has not been prepared or paid yet, open your order page and tap Cancel Order.',
      },
      {
        title: 'Request a refund on a paid order',
        detail: 'If an item is damaged, missing, or never delivered, open the order page and tap Request Refund with a short explanation.',
      },
      {
        title: 'Open a dispute if you and the seller cannot agree',
        detail: 'If a refund request is declined or unanswered, open a Dispute from your order page. Campus Store administrators will review both sides and help settle it fairly.',
      },
    ],
    faqs: [
      {
        q: 'How do I report a suspicious shop or listing?',
        a: 'Use the Report button on any shop or product page to flag misleading items, scams, or rule violations straight to our moderation team.',
      },
    ],
  },
  {
    id: 'start-selling-plans',
    title: 'Starting to Sell & Choosing a Plan',
    shortTitle: 'Selling Plans',
    audience: 'Sellers',
    icon: 'wallet',
    summary: 'Compare Direct Selling (no storefront needed) and Campus Shops (Basic & Pro), understand commissions, and learn how monthly renewals work.',
    quickLink: { label: 'Compare seller plans', href: '/seller-plan' },
    steps: [
      {
        title: 'Pick your selling style',
        detail: 'Want to list a few individual items quickly? Start with Direct Selling (Direct Free or Direct Plus). Want a branded shop page with your own link, coupons, and storefront? Pick Shop Basic or Shop Pro.',
      },
      {
        title: 'Understand platform commissions',
        detail: 'Free and Basic tiers have a standard split commission on online Paystack sales, while Direct Plus and Shop Pro enjoy a lower commission rate plus extra growth tools.',
      },
      {
        title: 'Grace period if you miss a renewal',
        detail: 'If a monthly renewal payment is missed, we give you a 7-day grace window to renew without abruptly losing everything. Your items remain safe.',
      },
    ],
    faqs: [
      {
        q: 'What happens to my products if my shop plan expires?',
        a: 'After the 7-day grace period, your storefront is paused until you renew — but your active products stay visible as individual marketplace listings so you do not lose sales.',
      },
      {
        q: 'Can I upgrade from Basic to Pro (or Direct Free to Direct Plus) anytime?',
        a: 'Yes! Visit Seller Plans anytime to upgrade immediately. If you previously customized a Pro storefront, your saved design is restored automatically when you return to Pro.',
      },
    ],
  },
  {
    id: 'campus-shop-admin',
    title: 'Running Your Campus Shop (Seller Admin)',
    shortTitle: 'Campus Shop Tools',
    audience: 'Sellers',
    icon: 'store',
    summary: 'How shop owners add products, manage stock, customize storefronts, run flash sales, handle bookings, and track payouts.',
    quickLink: { label: 'Open Seller Admin', href: '/seller-admin' },
    steps: [
      {
        title: 'Set up your storefront & payout bank account',
        detail: 'Add your shop name, logo, opening hours, pickup spot, delivery areas, social contacts, and Nigerian bank account so online Paystack payments settle straight to you.',
      },
      {
        title: 'Add products, options & flash sales',
        detail: 'Create listings with photos, sizes/colors, and stock counts. You can also schedule timed flash sales with automatic start and end dates, or upload many products at once using a spreadsheet file.',
      },
      {
        title: 'Manage orders, bookings, coupons & design',
        detail: 'Update order progress, confirm buyer pickup codes, accept service bookings, create discount codes for customers, and (on Shop Pro) style your storefront colors, banners, and layout.',
      },
    ],
    faqs: [
      {
        q: 'How do bulk product uploads work?',
        a: 'In Seller Admin → Products, download our ready-made spreadsheet template, fill in your items, and upload it back to add or update products in seconds.',
      },
      {
        q: 'Can I pause a product without deleting it?',
        a: 'Yes — toggle any product off to hide it temporarily from shoppers while keeping all its photos and details saved.',
      },
    ],
  },
  {
    id: 'direct-selling',
    title: 'Direct Selling (Without a Shop)',
    shortTitle: 'Direct Selling',
    audience: 'Sellers',
    icon: 'box',
    summary: 'Sell individual items across Covenant University without setting up a full storefront, or unlock Direct Plus for unlimited items and a public seller profile.',
    quickLink: { label: 'Manage direct listings', href: '/sell' },
    steps: [
      {
        title: 'List items individually',
        detail: 'On Direct Free, list individual products right from your Direct Listings workspace at ₦0/month. Buyers discover your items across Explore and All Products.',
      },
      {
        title: 'Upgrade to Direct Plus for more power',
        detail: 'Direct Plus unlocks unlimited listings, a lower Paystack commission rate, a dedicated Direct Plus workspace, printable QR codes, verified seller eligibility, and your own shareable Direct Seller page.',
      },
      {
        title: 'Share your personal seller page (Direct Plus)',
        detail: 'Direct Plus sellers get a dedicated profile link listing all their active items and every contact channel they added — great for Instagram bios and WhatsApp broadcasts.',
      },
    ],
    faqs: [
      {
        q: 'Do buyers see all my contact options on my Direct Seller page?',
        a: 'Yes — WhatsApp, Telegram, Snapchat, and Instagram buttons appear automatically for every handle you add in your settings.',
      },
    ],
  },
  {
    id: 'qr-codes',
    title: 'QR Codes & Offline Sharing',
    shortTitle: 'QR Codes',
    audience: 'Sellers',
    icon: 'qr-code',
    summary: 'Turn your shop, Direct Seller page, or any single product into a scannable QR code for hostel flyers, stickers, packaging, and WhatsApp statuses.',
    steps: [
      {
        title: 'Available on Direct Plus & Shop Pro',
        detail: 'Open the dedicated QR Codes section in your Seller Admin or Direct Plus menu to find your ready-to-scan store or profile QR code.',
      },
      {
        title: 'Generate a QR code for any single product',
        detail: 'In your Products list, tap the QR Code button on any individual item to get a direct link straight to that exact product.',
      },
      {
        title: 'Download & share anywhere',
        detail: 'Download the crisp QR image or print a poster card so fellow students can point their phone camera and buy immediately.',
      },
    ],
    faqs: [
      {
        q: 'Why is the QR Codes menu locked on my account?',
        a: 'QR Codes are included with Direct Plus and Shop Pro plans. Upgrading unlocks both storefront/profile QR codes and per-product QR codes immediately.',
      },
    ],
  },
  {
    id: 'verification',
    title: 'Verified Campus Seller Badges',
    shortTitle: 'Verification',
    audience: 'Sellers',
    icon: 'shield-check',
    summary: 'Build instant trust with shoppers by earning the Verified badge — proving you are a real Covenant University student seller.',
    steps: [
      {
        title: 'Submit your student details',
        detail: 'From your Seller Verification section (Shop Basic/Pro or Direct Plus), provide your Covenant University student email (@stu.cu.edu.ng) or student ID proof.',
      },
      {
        title: 'Confirm & get reviewed',
        detail: 'Confirm the quick link sent to your student email so our team can approve your application and switch on your Verified badge.',
      },
      {
        title: 'Easy yearly renewal',
        detail: 'Verification lasts for 1 full year. We send friendly reminders 30 days and 7 days before expiry so your badge never lapses unexpectedly.',
      },
    ],
    faqs: [
      {
        q: 'Why should I get verified?',
        a: 'Verified shops and Direct Plus sellers display a visible trust badge on their listings and shop cards, helping students feel confident ordering and paying online.',
      },
    ],
  },
  {
    id: 'trials-promos-subscriptions',
    title: 'Free Trials, Promo Codes & Subscriptions',
    shortTitle: 'Trials & Billing',
    audience: 'Sellers',
    icon: 'sparkles',
    summary: 'How to claim open free trials, apply promo codes (even if you already have a plan!), and cancel auto-renewal anytime.',
    quickLink: { label: 'Redeem a promo code', href: '/redeem-code' },
    steps: [
      {
        title: 'Claim an open trial or enter a promo code',
        detail: 'Visit Redeem Promo Code (from your account menu or the promo popup). Type a code or tap an open offer to unlock the plan at ₦0 upfront.',
      },
      {
        title: 'Already on that plan? It extends your next payment!',
        detail: 'If you already pay for the exact plan a promo code offers, redeeming it automatically pushes your next billing date forward by the free trial length.',
      },
      {
        title: 'Cancel auto-renewal anytime',
        detail: 'Open Manage Subscriptions from your Profile to turn off automatic monthly billing. You keep every day you already paid for until the cycle ends.',
      },
    ],
    faqs: [
      {
        q: 'How do I bring back the promo popup after closing it?',
        a: 'Whenever a promo is live and you haven’t claimed it yet, tap the "Promo offer available" pill in the top navigation bar to reopen it anytime.',
      },
      {
        q: 'Can I use the same promo code twice?',
        a: 'Each promo campaign can be claimed once per account while the offer window is open and spots remain.',
      },
    ],
  },
  {
    id: 'referrals',
    title: 'Refer & Earn Rewards',
    shortTitle: 'Refer & Earn',
    audience: 'Everyone',
    icon: 'user-plus',
    summary: 'Invite friends to Campus Store using your personal link and earn free-commission weeks or 50% off your next plan renewal.',
    quickLink: { label: 'Get your referral link', href: '/profile#referrals' },
    steps: [
      {
        title: 'Copy your personal invite link',
        detail: 'Open your Profile and scroll to Refer & Earn. Copy your unique referral link or code and share it with friends on campus.',
      },
      {
        title: 'Your friend joins & confirms their account',
        detail: 'Once your friend signs up using your link and confirms their email address, your reward unlocks automatically.',
      },
      {
        title: 'Enjoy rewards up to 3 times',
        detail: 'Regular buyers and Direct Free sellers receive a commission-free week; paid plan members receive 50% off their next subscription payment — earnable up to 3 separate times!',
      },
    ],
    faqs: [
      {
        q: 'Where can I see who joined with my link?',
        a: 'Your Profile → Refer & Earn section tracks how many friends signed up, how many rewards you’ve earned, and how many referral slots you have left.',
      },
    ],
  },
  {
    id: 'app-notifications',
    title: 'Installing Campus Store on Your Phone & Alerts',
    shortTitle: 'App & Alerts',
    audience: 'Everyone',
    icon: 'download',
    summary: 'Add Campus Store directly to your phone’s home screen like a native app and customize which alerts you want to receive.',
    quickLink: { label: 'Notification settings', href: '/profile#notifications' },
    steps: [
      {
        title: 'Install straight to your Home Screen',
        detail: 'Tap the "Install App" button in the footer or mobile menu. On Android/Chrome it installs in one tap; on iPhone Safari tap Share → "Add to Home Screen".',
      },
      {
        title: 'Navigate smoothly with the built-in Back button',
        detail: 'When using the installed app, a handy Back button sits in the corner so you can jump back to the previous page on any screen size.',
      },
      {
        title: 'Control your notifications',
        detail: 'Tap the bell icon in the header to read updates, or visit Profile → Notifications to turn order alerts, seller alerts, and low-stock warnings on or off.',
      },
    ],
    faqs: [
      {
        q: 'Does installing the app take up a lot of phone storage?',
        a: 'Not at all — it is super lightweight, opens full-screen without browser clutter, and updates automatically whenever we improve the site.',
      },
    ],
  },
];
