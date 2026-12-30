import { useForm } from '@inertiajs/react';
import type { CSSProperties, KeyboardEvent } from 'react';
import { useEffect, useRef, useState } from 'react';
import Icon from '../../Components/Icon';
import SiteLayout from '../../Components/SiteLayout';
import { PHONE_INPUT_PROPS, sanitizePhoneInput } from '../../lib/phoneInput';
import { formatNaira } from '../../lib/format';
import { prepareProductImage } from '../../lib/imageUpload';

const MAX_LOGO_BYTES = 2 * 1024 * 1024;
const MAX_BANNER_BYTES = 5 * 1024 * 1024;

interface DailyHours {
  open: boolean;
  start: string;
  end: string;
}

interface DeliveryZone {
  name: string;
  fee: number;
}

interface DraftStore {
  id: number;
  name: string;
  slug: string;
  tagline: string | null;
  bio: string | null;
  category: string;
  businessType: string;
  subcategories: string[];
  accentColor: string;
  bannerStyle: string;
  layoutStyle: string;
  announcementBanner: string | null;
  logoUrl: string | null;
  coverImageUrl: string | null;
  landingCardImageUrl: string | null;
  whatsappNumber: string | null;
  telegramHandle: string | null;
  snapchatHandle: string | null;
  instagramHandle: string | null;
  tiktokHandle?: string | null;
  campusZone: string | null;
  pickupLocation: string | null;
  deliveryZones: DeliveryZone[];
  offersPickup: boolean;
  offersDelivery: boolean;
  prepOrDeliveryTime: string | null;
  operatingHours: Record<string, DailyHours>;
  returnPolicy: string | null;
  orderInstructions: string | null;
  matricNumber: string | null;
  hallOfResidence: string | null;
  acceptsOnlinePayment: boolean;
  bankCode: string | null;
  bankName: string | null;
  payoutAccountName: string | null;
  payoutAccountLastFour: string | null;
}

interface PrefillDefaults {
  whatsappNumber: string | null;
  telegramHandle: string | null;
  snapchatHandle: string | null;
  instagramHandle: string | null;
  tiktokHandle?: string | null;
  campusZone: string | null;
  pickupLocation: string | null;
  offersPickup: boolean;
  matricNumber: string | null;
  acceptsOnlinePayment: boolean;
  bankCode: string | null;
  bankName: string | null;
  payoutAccountName: string | null;
  payoutAccountLastFour: string | null;
}

interface CreateStoreProps {
  storeCategories: string[];
  businessTypes: Record<string, string>;
  proPlan: boolean;
  layoutStyles: Record<string, string>;
  campusZones: string[];
  prepTimes: string[];
  bannerStyles: Record<string, string>;
  draftStore: DraftStore | null;
  prefillDefaults?: PrefillDefaults | null;
  paystackAvailable: boolean;
  paystackBanks: { name: string; code: string }[];
  platformCommissionPercentage: number;
}

const steps = ['Identity', 'Branding', 'Campus', 'Orders', 'Review'];
const weekdays = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
const returnPolicies = [
  'No refunds on perishable food.',
  '24-hour exchange for an incorrect size.',
  'Contact the shop to discuss returns.',
];

function blankHours(): Record<string, DailyHours> {
  return Object.fromEntries(weekdays.map((day) => [day, { open: false, start: '09:00', end: '17:00' }])) as Record<string, DailyHours>;
}

function makeSlug(value: string): string {
  return value.toLowerCase().trim().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0, 60);
}

export default function Create({
  storeCategories,
  businessTypes,
  proPlan,
  layoutStyles,
  campusZones,
  prepTimes,
  bannerStyles,
  draftStore,
  prefillDefaults = null,
  paystackAvailable,
  paystackBanks,
  platformCommissionPercentage,
}: CreateStoreProps) {
  const [stage, setStage] = useState(draftStore ? 4 : 0);
  const [direction, setDirection] = useState<'forward' | 'backward'>('forward');
  const [slugTouched, setSlugTouched] = useState(Boolean(draftStore?.slug));
  const [slugCheck, setSlugCheck] = useState<'idle' | 'checking' | 'available' | 'taken' | 'invalid'>('idle');
  const [slugMessage, setSlugMessage] = useState('');
  const [tagInput, setTagInput] = useState('');
  const [zoneName, setZoneName] = useState('');
  const [zoneFee, setZoneFee] = useState('0');
  const [policyCustom, setPolicyCustom] = useState(Boolean(draftStore?.returnPolicy && !returnPolicies.includes(draftStore.returnPolicy)));
  const [agreementError, setAgreementError] = useState('');
  const [stepError, setStepError] = useState('');
  const [submitError, setSubmitError] = useState('');
  const [uploadErrors, setUploadErrors] = useState<{ logo?: string; cover_image?: string; landing_card_image?: string }>({});
  const stagePanelRef = useRef<HTMLDivElement | null>(null);
  const [logoPreview, setLogoPreview] = useState<string | null>(draftStore?.logoUrl ?? null);
  const [coverPreview, setCoverPreview] = useState<string | null>(proPlan ? draftStore?.coverImageUrl ?? null : null);
  const [landingCardPreview, setLandingCardPreview] = useState<string | null>(proPlan ? draftStore?.landingCardImageUrl ?? null : null);

  const form = useForm({
    status: 'draft' as 'draft' | 'active',
    agreement: false,
    name: draftStore?.name ?? '',
    slug: draftStore?.slug ?? '',
    tagline: draftStore?.tagline ?? '',
    bio: draftStore?.bio ?? '',
    category: draftStore?.category ?? '',
    business_type: draftStore?.businessType ?? 'products',
    subcategories: draftStore?.subcategories ?? [] as string[],
    logo: null as File | null,
    cover_image: null as File | null,
    landing_card_image: null as File | null,
    accent_color: draftStore?.accentColor ?? '#059669',
    banner_style: proPlan ? draftStore?.bannerStyle ?? 'emerald' : 'emerald',
    layout_style: proPlan ? draftStore?.layoutStyle ?? 'grid' : 'grid',
    announcement_banner: proPlan ? draftStore?.announcementBanner ?? '' : '',
    whatsapp_number: draftStore?.whatsappNumber ?? prefillDefaults?.whatsappNumber ?? '',
    telegram_handle: draftStore?.telegramHandle ?? prefillDefaults?.telegramHandle ?? '',
    snapchat_handle: draftStore?.snapchatHandle ?? prefillDefaults?.snapchatHandle ?? '',
    instagram_handle: draftStore?.instagramHandle ?? prefillDefaults?.instagramHandle ?? '',
    tiktok_handle: draftStore?.tiktokHandle ?? prefillDefaults?.tiktokHandle ?? '',
    campus_zone: draftStore?.campusZone ?? prefillDefaults?.campusZone ?? '',
    pickup_location: draftStore?.pickupLocation ?? prefillDefaults?.pickupLocation ?? '',
    delivery_zones: draftStore?.deliveryZones ?? [] as DeliveryZone[],
    offers_pickup: draftStore?.offersPickup ?? (prefillDefaults ? prefillDefaults.offersPickup : true),
    offers_delivery: draftStore?.offersDelivery ?? true,
    prep_or_delivery_time: draftStore?.prepOrDeliveryTime ?? '',
    operating_hours: { ...blankHours(), ...(draftStore?.operatingHours ?? {}) },
    return_policy: draftStore?.returnPolicy ?? '',
    order_instructions: draftStore?.orderInstructions ?? '',
    matric_number: draftStore?.matricNumber ?? prefillDefaults?.matricNumber ?? '',
    hall_of_residence: draftStore?.hallOfResidence ?? '',
    accepts_online_payment: draftStore?.acceptsOnlinePayment ?? prefillDefaults?.acceptsOnlinePayment ?? false,
    bank_code: draftStore?.bankCode ?? prefillDefaults?.bankCode ?? '',
    account_number: '',
  });

  useEffect(() => {
    const slug = form.data.slug.trim();
    if (!slug) {
      setSlugCheck('idle');
      setSlugMessage('');
      return;
    }

    const abort = new AbortController();
    const timer = window.setTimeout(async () => {
      setSlugCheck('checking');
      try {
        const response = await fetch(`/api/stores/check-slug?slug=${encodeURIComponent(slug)}`, {
          headers: { Accept: 'application/json' },
          signal: abort.signal,
        });
        if (!response.ok) throw new Error('Slug check failed');
        const result: { valid: boolean; available: boolean; message: string } = await response.json();
        setSlugCheck(!result.valid ? 'invalid' : result.available ? 'available' : 'taken');
        setSlugMessage(result.message);
      } catch (error) {
        if (!abort.signal.aborted) {
          setSlugCheck('idle');
          setSlugMessage('Availability will be confirmed when you save.');
        }
      }
    }, 450);

    return () => {
      window.clearTimeout(timer);
      abort.abort();
    };
  }, [form.data.slug]);

  useEffect(() => {
    if (!form.data.logo) {
      setLogoPreview(draftStore?.logoUrl ?? null);
      return;
    }
    const imageUrl = URL.createObjectURL(form.data.logo);
    setLogoPreview(imageUrl);
    return () => URL.revokeObjectURL(imageUrl);
  }, [form.data.logo, draftStore?.logoUrl]);

  useEffect(() => {
    if (!form.data.cover_image) {
      setCoverPreview(draftStore?.coverImageUrl ?? null);
      return;
    }
    const imageUrl = URL.createObjectURL(form.data.cover_image);
    setCoverPreview(imageUrl);
    return () => URL.revokeObjectURL(imageUrl);
  }, [form.data.cover_image, draftStore?.coverImageUrl]);

  useEffect(() => {
    if (!form.data.landing_card_image) {
      setLandingCardPreview(draftStore?.landingCardImageUrl ?? null);
      return;
    }
    const imageUrl = URL.createObjectURL(form.data.landing_card_image);
    setLandingCardPreview(imageUrl);
    return () => URL.revokeObjectURL(imageUrl);
  }, [form.data.landing_card_image, draftStore?.landingCardImageUrl]);

  const previewStyle = { '--shop-accent': form.data.accent_color } as CSSProperties;

  function scrollToStageTop() {
    window.requestAnimationFrame(() => {
      stagePanelRef.current?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
  }

  function goTo(nextStage: number, nextDirection: 'forward' | 'backward') {
    setDirection(nextDirection);
    setStepError('');
    setSubmitError('');
    setStage(nextStage);
    scrollToStageTop();
  }

  async function handleImagePick(
    field: 'logo' | 'cover_image' | 'landing_card_image',
    input: HTMLInputElement,
    maxBytes: number,
  ) {
    const file = input.files?.[0] ?? null;
    if (!file) {
      form.setData(field, null);
      setUploadErrors((prev) => ({ ...prev, [field]: undefined }));
      return;
    }

    const result = await prepareProductImage(file, maxBytes);
    if (result.error || !result.file) {
      input.value = '';
      form.setData(field, null);
      setUploadErrors((prev) => ({ ...prev, [field]: result.error ?? 'Could not read this image.' }));
      return;
    }

    setUploadErrors((prev) => ({ ...prev, [field]: undefined }));
    form.setData(field, result.file);
  }

  function continueWizard() {
    if (stage === 0) {
      if (!form.data.name.trim() || !form.data.category) {
        setStepError('Add a shop name and primary category to continue.');
        scrollToStageTop();
        return;
      }
      if (!form.data.slug.trim() || slugCheck === 'taken' || slugCheck === 'invalid' || slugCheck === 'checking') {
        setStepError(slugCheck === 'checking' ? 'Wait for the shop URL check to finish.' : 'Choose a valid shop URL to continue.');
        scrollToStageTop();
        return;
      }
    }
    if (stage === 1 && (uploadErrors.logo || uploadErrors.cover_image || uploadErrors.landing_card_image)) {
      setStepError(uploadErrors.logo || uploadErrors.cover_image || uploadErrors.landing_card_image || 'Fix the image upload error to continue.');
      scrollToStageTop();
      return;
    }
    if (stage === 2) {
      const hasContactMethod = [form.data.whatsapp_number, form.data.telegram_handle, form.data.snapchat_handle, form.data.instagram_handle, form.data.tiktok_handle]
        .some((value) => value.trim().length > 0);
      if (!hasContactMethod) {
        setStepError('Add at least one contact method: WhatsApp, Telegram, Snapchat, Instagram, or TikTok.');
        scrollToStageTop();
        return;
      }
      if (form.data.offers_pickup && !form.data.pickup_location.trim()) {
        setStepError('Add your pickup spot or turn off campus pickup.');
        scrollToStageTop();
        return;
      }
      if (form.data.offers_delivery && form.data.delivery_zones.length === 0) {
        setStepError('Add at least one delivery zone or turn off campus delivery.');
        scrollToStageTop();
        return;
      }
    }
    if (stage === 3 && form.data.accepts_online_payment && paystackAvailable) {
      const hasSavedAccount = Boolean(draftStore?.payoutAccountLastFour || prefillDefaults?.payoutAccountLastFour);
      if (!form.data.bank_code) {
        setStepError('Choose your payout bank for Paystack online payments.');
        scrollToStageTop();
        return;
      }
      if (!hasSavedAccount && !/^\d{10}$/.test(form.data.account_number.trim())) {
        setStepError('Enter your 10-digit account number to enable Paystack online payments.');
        scrollToStageTop();
        return;
      }
      if (form.data.account_number.trim() && !/^\d{10}$/.test(form.data.account_number.trim())) {
        setStepError('Your payout account number must be exactly 10 digits.');
        scrollToStageTop();
        return;
      }
    }
    goTo(Math.min(stage + 1, 4), 'forward');
  }

  function addTag(event: KeyboardEvent<HTMLInputElement>) {
    if (event.key !== 'Enter') return;
    event.preventDefault();
    const value = tagInput.trim();
    if (!value || form.data.subcategories.length >= 5 || form.data.subcategories.includes(value)) return;
    form.setData('subcategories', [...form.data.subcategories, value]);
    setTagInput('');
  }

  function addDeliveryZone() {
    const name = zoneName.trim();
    if (!name || form.data.delivery_zones.some((zone) => zone.name.toLowerCase() === name.toLowerCase())) return;
    form.setData('delivery_zones', [...form.data.delivery_zones, { name, fee: Math.max(0, Number(zoneFee) || 0) }]);
    setZoneName('');
    setZoneFee('0');
  }

  function updateHours(day: string, key: keyof DailyHours, value: boolean | string) {
    form.setData('operating_hours', {
      ...form.data.operating_hours,
      [day]: { ...form.data.operating_hours[day], [key]: value },
    });
  }

  function applyMondayHours() {
    const monday = form.data.operating_hours.Monday;
    const updated = { ...form.data.operating_hours };
    weekdays.slice(1, 5).forEach((day) => { updated[day] = { ...monday }; });
    form.setData('operating_hours', updated);
  }

  const errorEntries = Object.entries(form.errors).filter(([, msg]) => Boolean(msg));
  const stageForErrorField = (field: string): number => {
    if (
      ['name', 'slug', 'tagline', 'bio', 'category', 'business_type', 'subcategories'].includes(field)
      || field.startsWith('subcategories.')
    ) return 0;
    if (['logo', 'logo_url', 'cover_image', 'cover_image_url', 'landing_card_image', 'landing_card_image_url', 'accent_color', 'banner_style', 'layout_style', 'announcement_banner'].includes(field)) return 1;
    if (
      ['contact_method', 'whatsapp_number', 'telegram_handle', 'snapchat_handle', 'instagram_handle', 'tiktok_handle', 'campus_zone', 'pickup_location', 'delivery_zones', 'offers_pickup', 'offers_delivery', 'prep_or_delivery_time', 'operating_hours'].includes(field)
      || field.startsWith('delivery_zones.')
      || field.startsWith('operating_hours.')
    ) return 2;
    if (['accepts_online_payment', 'bank_code', 'account_number', 'return_policy', 'order_instructions'].includes(field)) return 3;
    return 4;
  };

  const fieldError = (prefix: string): string | undefined => {
    const errors = form.errors as Record<string, string | undefined>;
    if (errors[prefix]) return errors[prefix];
    const nested = Object.keys(errors).find((key) => key.startsWith(`${prefix}.`) && errors[key]);
    return nested ? errors[nested] : undefined;
  };

  function submitStore(status: 'draft' | 'active') {
    if (status === 'active' && !form.data.agreement) {
      setAgreementError('Confirm the campus vendor agreement before launching.');
      return;
    }
    setAgreementError('');
    setStepError('');
    setSubmitError('');
    form.transform((data) => ({ ...data, status }));
    form.post('/stores', {
      preserveScroll: true,
      onError: (errors) => {
        const firstField = Object.keys(errors)[0];
        if (!firstField) return;
        const firstMsg = String(errors[firstField] ?? 'Please review the highlighted fields and try again.');
        const targetStage = stageForErrorField(firstField);
        if (targetStage !== stage) {
          setDirection('backward');
          setStage(targetStage);
        }
        setStepError(firstMsg);
        scrollToStageTop();
      },
      onHttpException: (response) => {
        const code = response?.status;
        const message = code === 413
          ? 'Your uploaded images are too large for the server. Please pick smaller JPG/PNG photos and try again.'
          : code === 419
            ? 'Your session expired. Refresh this page and try again.'
            : code === 403
              ? 'You do not currently have permission to save this shop. Check your active seller plan and try again.'
              : code === 429
                ? 'Too many attempts. Please wait a moment and try again.'
                : 'Something went wrong on the server while saving your shop. Please try again in a moment.';
        setSubmitError(message);
        setStepError(message);
        return false;
      },
      onNetworkError: () => {
        const message = 'Could not reach the server. Check your internet connection and try again.';
        setSubmitError(message);
        setStepError(message);
        return false;
      },
      onFinish: () => form.transform((data) => data),
    });
  }

  const businessTypeName = businessTypes[form.data.business_type] ?? 'Your shop';
  const primaryContactLabel = form.data.whatsapp_number.trim()
    ? 'WhatsApp'
    : form.data.telegram_handle.trim()
      ? 'Telegram'
      : form.data.snapchat_handle.trim()
        ? 'Snapchat'
        : form.data.instagram_handle.trim()
          ? 'Instagram'
          : form.data.tiktok_handle.trim()
            ? 'TikTok'
          : 'contact method';
  const completedItems = [
    Boolean(form.data.name && form.data.slug && form.data.category),
    Boolean(form.data.accent_color && (form.data.logo || logoPreview || form.data.name)),
    Boolean((form.data.whatsapp_number || form.data.telegram_handle || form.data.snapchat_handle || form.data.instagram_handle || form.data.tiktok_handle) && (form.data.offers_pickup || form.data.offers_delivery)),
    Boolean(form.data.whatsapp_number || form.data.telegram_handle || form.data.snapchat_handle || form.data.instagram_handle || form.data.tiktok_handle),
    Boolean(form.data.agreement || form.data.status === 'draft'),
  ].filter(Boolean).length;

  return (
    <SiteLayout title="Create your shop" headerVariant="shop-setup">
      <main className="shop-wizard-page">
        <div className="shop-wizard-layout">
          <section className="shop-wizard-form-panel" aria-label="Shop setup wizard">
            <nav className="shop-wizard-stepper" aria-label="Shop setup stages">
              {steps.map((label, index) => <button
                type="button"
                key={label}
                className={`shop-wizard-step${stage === index ? ' is-current' : ''}${stage > index ? ' is-complete' : ''}`}
                onClick={() => index < stage && goTo(index, 'backward')}
                disabled={index > stage}
                aria-current={stage === index ? 'step' : undefined}
              ><span>{stage > index ? '✓' : index + 1}</span><small>{label}</small></button>)}
            </nav>

            <div ref={stagePanelRef} className={`shop-wizard-stage auth-form-wrap signup-stage-content${direction === 'backward' ? ' signup-stage-content-backward' : ''}`} key={stage}>
              <div className="shop-wizard-stage-heading">
                <span className="eyebrow">STAGE {stage + 1} OF 5</span>
                <h1>{stage === 0 ? 'Give your shop a name.' : stage === 1 ? 'Make it feel like you.' : stage === 2 ? 'Set up campus logistics.' : stage === 3 ? 'Set buyer expectations.' : 'Review and launch.'}</h1>
                <p>{stage === 0 ? 'Start with the basics students need to find you.' : stage === 1 ? 'Choose the look and storefront style that fits your brand.' : stage === 2 ? 'Tell buyers where you serve and when you are open.' : stage === 3 ? 'Choose how buyers contact you and read your policies.' : 'Check the details before saving or publishing your shop.'}</p>
              </div>

              {stepError && <div className="form-alert" role="alert">{stepError}</div>}
              {form.hasErrors && <div className="form-alert" role="alert">{Object.values(form.errors).find(Boolean) || 'Please review the highlighted details.'}</div>}

              {stage === 0 && <div className="shop-wizard-fields">
                <label htmlFor="shop-name">Store name <b>*</b></label>
                <input id="shop-name" value={form.data.name} onChange={(event) => {
                  const value = event.target.value;
                  form.setData('name', value);
                  if (!slugTouched) form.setData('slug', makeSlug(value));
                }} placeholder="e.g. Tolu’s Thrift & Kicks" maxLength={120} />
                {form.errors.name && <small className="field-error">{form.errors.name}</small>}

                <label htmlFor="shop-slug">Store handle / URL <b>*</b></label>
                <div className="shop-slug-entry"><span>/</span><input id="shop-slug" value={form.data.slug} onChange={(event) => { setSlugTouched(true); const slug = makeSlug(event.target.value); setSlugCheck(slug ? 'checking' : 'idle'); setSlugMessage(slug ? 'Checking availability…' : ''); form.setData('slug', slug); }} placeholder="tolus-thrift" maxLength={60} /></div>
                <small className={`slug-check slug-check-${slugCheck}`} role="status">{slugCheck === 'checking' ? 'Checking availability…' : slugMessage}</small>
                {form.errors.slug && <small className="field-error">{form.errors.slug}</small>}

                <label htmlFor="shop-category">Primary category <b>*</b></label>
                <select id="shop-category" value={form.data.category} onChange={(event) => {
                  const category = event.target.value;
                  const businessType = category === 'Food & Snacks' ? 'food' : category === 'Campus Services' ? 'services' : 'products';
                  form.setData('category', category);
                  form.setData('business_type', businessType);
                }}>
                  <option value="" disabled>Select a category</option>
                  {storeCategories.map((category) => <option key={category} value={category}>{category}</option>)}
                </select>

                <label htmlFor="shop-tags">Tags / subcategories <small>(up to 5)</small></label>
                <input id="shop-tags" value={tagInput} onChange={(event) => setTagInput(event.target.value)} onKeyDown={addTag} placeholder="Type a tag and press Enter" disabled={form.data.subcategories.length >= 5} />
                <div className="shop-tag-list">{form.data.subcategories.map((tag) => <button type="button" key={tag} onClick={() => form.setData('subcategories', form.data.subcategories.filter((item) => item !== tag))}>{tag}<span aria-hidden="true">×</span></button>)}</div>

                <label htmlFor="shop-tagline">Short tagline <small>(100 characters)</small></label>
                <input id="shop-tagline" value={form.data.tagline} maxLength={100} onChange={(event) => form.setData('tagline', event.target.value)} placeholder="Good finds, made for campus life." />
                <label htmlFor="shop-about">About your store <small>(500 characters)</small></label>
                <textarea id="shop-about" rows={4} maxLength={500} value={form.data.bio} onChange={(event) => form.setData('bio', event.target.value)} placeholder="Tell students what makes your shop special." />
                {form.errors.category && <small className="field-error">{form.errors.category}</small>}
              </div>}

              {stage === 1 && <div className="shop-wizard-fields">
                {proPlan ? <>
                  <div className="shop-upload-grid">
                    <label className="shop-upload-card" htmlFor="shop-logo-file">
                      <span className="shop-upload-preview shop-upload-logo"><img src={logoPreview || '/images/campus-store-logo.png'} alt="Shop logo preview" /></span>
                      <b>Shop logo / avatar</b><small>Square image, JPG/PNG/WebP, up to 2 MB</small>
                      <input id="shop-logo-file" type="file" accept=".jpg,.jpeg,.jfif,.png,.webp,image/jpeg,image/png,image/webp" onChange={(event) => void handleImagePick('logo', event.currentTarget, MAX_LOGO_BYTES)} />
                      {(uploadErrors.logo || form.errors.logo) && <small className="field-error">{uploadErrors.logo || form.errors.logo}</small>}
                    </label>
                    <label className="shop-upload-card shop-upload-card-banner" htmlFor="shop-cover-file">
                      <span className={`shop-upload-preview shop-upload-banner shop-banner-${form.data.banner_style}`} style={{ backgroundImage: `linear-gradient(135deg, rgba(15, 23, 42, .12), rgba(15, 23, 42, .35)), url("${coverPreview || '/images/shop-placeholder.svg'}")` }} />
                      <b>Cover banner</b><small>Wide image, 16:5 feel, JPG/PNG/WebP up to 5 MB</small>
                      <input id="shop-cover-file" type="file" accept=".jpg,.jpeg,.jfif,.png,.webp,image/jpeg,image/png,image/webp" onChange={(event) => void handleImagePick('cover_image', event.currentTarget, MAX_BANNER_BYTES)} />
                      {(uploadErrors.cover_image || form.errors.cover_image) && <small className="field-error">{uploadErrors.cover_image || form.errors.cover_image}</small>}
                    </label>
                    <label className="shop-upload-card shop-upload-card-deck" htmlFor="shop-landing-card-file">
                      <span className="shop-upload-preview shop-upload-deck-preview" style={landingCardPreview ? { backgroundImage: `linear-gradient(135deg, rgba(15, 23, 42, .48), rgba(15, 23, 42, .62)), url("${landingCardPreview}")` } : undefined}>
                        <img src={logoPreview || '/images/campus-store-logo.png'} alt="" />
                      </span>
                      <b>Shop card image</b><small>Optional photo for Explore, All Shops &amp; Landing cards. Leave blank to reuse your Cover banner. JPG/PNG/WebP up to 5 MB.</small>
                      <input id="shop-landing-card-file" type="file" accept=".jpg,.jpeg,.jfif,.png,.webp,image/jpeg,image/png,image/webp" onChange={(event) => void handleImagePick('landing_card_image', event.currentTarget, MAX_BANNER_BYTES)} />
                      {(uploadErrors.landing_card_image || form.errors.landing_card_image) && <small className="field-error">{uploadErrors.landing_card_image || form.errors.landing_card_image}</small>}
                    </label>
                  </div>
                  <p className="shop-form-hint">No image yet? Your shop will use Campus Store artwork and the selected banner style.</p>

                  <label>Banner fallback style</label>
                  <div className="shop-banner-style-grid">{Object.entries(bannerStyles).map(([value, label]) => <button type="button" key={value} className={`shop-banner-style-card shop-banner-${value}${form.data.banner_style === value ? ' is-selected' : ''}`} onClick={() => form.setData('banner_style', value)}><span />{label}</button>)}</div>

                  <label htmlFor="accent-color">Brand accent color</label>
                  <div className="shop-color-picker"><input id="accent-color" type="color" value={/^#[0-9A-Fa-f]{6}$/.test(form.data.accent_color) ? form.data.accent_color : '#059669'} onChange={(event) => form.setData('accent_color', event.target.value)} /><input aria-label="Accent color hex" value={form.data.accent_color} maxLength={7} onChange={(event) => form.setData('accent_color', event.target.value)} /></div>
                  {form.errors.accent_color && <small className="field-error">{form.errors.accent_color}</small>}

                  <label>Catalog layout</label>
                  <div className="shop-layout-style-grid">{Object.entries(layoutStyles).map(([value, label]) => <button type="button" key={value} className={`shop-layout-card${form.data.layout_style === value ? ' is-selected' : ''}`} onClick={() => form.setData('layout_style', value)}><span className={`shop-layout-icon shop-layout-icon-${value}`} /><b>{label}</b><small>{value === 'grid' ? 'Large product photos for fashion, thrift, and gadgets.' : value === 'menu' ? 'Compact rows suited to food and drinks.' : 'Wide cards suited to services and bookings.'}</small></button>)}</div>

                  <label htmlFor="shop-announcement">Storefront announcement <small>(optional, 140 characters)</small></label>
                  <input id="shop-announcement" maxLength={140} value={form.data.announcement_banner} onChange={(event) => form.setData('announcement_banner', event.target.value)} placeholder="Free delivery to Peter Hall today!" />
                </> : <>
                  <div className="shop-upload-grid">
                    <label className="shop-upload-card" htmlFor="shop-logo-file">
                      <span className="shop-upload-preview shop-upload-logo"><img src={logoPreview || '/images/campus-store-logo.png'} alt="Shop logo preview" /></span>
                      <b>Shop logo / avatar</b><small>Square image, JPG/PNG/WebP, up to 2 MB</small>
                      <input id="shop-logo-file" type="file" accept=".jpg,.jpeg,.jfif,.png,.webp,image/jpeg,image/png,image/webp" onChange={(event) => void handleImagePick('logo', event.currentTarget, MAX_LOGO_BYTES)} />
                      {(uploadErrors.logo || form.errors.logo) && <small className="field-error">{uploadErrors.logo || form.errors.logo}</small>}
                    </label>
                  </div>
                  <label htmlFor="accent-color">Brand accent color</label>
                  <div className="shop-color-picker"><input id="accent-color" type="color" value={/^#[0-9A-Fa-f]{6}$/.test(form.data.accent_color) ? form.data.accent_color : '#059669'} onChange={(event) => form.setData('accent_color', event.target.value)} /><input aria-label="Accent color hex" value={form.data.accent_color} maxLength={7} onChange={(event) => form.setData('accent_color', event.target.value)} /></div>
                  {form.errors.accent_color && <small className="field-error">{form.errors.accent_color}</small>}
                  <p className="shop-form-hint">Basic shops use the clean default campus storefront, with your logo and accent color.</p>
                </>}
              </div>}

              {stage === 2 && <div className="shop-wizard-fields">
                <p className="shop-form-hint">Add at least one way for buyers to reach you. WhatsApp, Telegram, Snapchat, Instagram, and TikTok are all accepted.</p>
                <div className="shop-form-two-col">
                  <div><label htmlFor="shop-whatsapp">WhatsApp number <small>(optional)</small></label><input id="shop-whatsapp" name="whatsapp_number" {...PHONE_INPUT_PROPS} value={form.data.whatsapp_number} onChange={(event) => form.setData('whatsapp_number', sanitizePhoneInput(event.target.value))} placeholder="+234 800 000 0000" maxLength={24} />{form.errors.whatsapp_number && <small className="field-error">{form.errors.whatsapp_number}</small>}</div>
                  <div><label htmlFor="shop-telegram">Telegram handle <small>(optional)</small></label><input id="shop-telegram" value={form.data.telegram_handle} onChange={(event) => form.setData('telegram_handle', event.target.value)} placeholder="@yourshop" /></div>
                  <div><label htmlFor="shop-snapchat">Snapchat username <small>(optional)</small></label><input id="shop-snapchat" value={form.data.snapchat_handle} onChange={(event) => form.setData('snapchat_handle', event.target.value)} placeholder="yourshop" /></div>
                  <div><label htmlFor="shop-instagram">Instagram handle <small>(optional)</small></label><input id="shop-instagram" value={form.data.instagram_handle} onChange={(event) => form.setData('instagram_handle', event.target.value)} placeholder="@yourshop" /></div>
                  <div><label htmlFor="shop-tiktok">TikTok handle <small>(optional)</small></label><input id="shop-tiktok" value={form.data.tiktok_handle} onChange={(event) => form.setData('tiktok_handle', event.target.value)} placeholder="@yourshop" /></div>
                </div>
                <label htmlFor="campus-zone">Campus zone</label>
                <select id="campus-zone" value={form.data.campus_zone} onChange={(event) => form.setData('campus_zone', event.target.value)}>
                  <option value="">Choose an area (optional)</option>
                  {campusZones.map((zone) => <option key={zone} value={zone}>{zone}</option>)}
                </select>

                <div className="shop-fulfillment-group" role="group" aria-label="Pickup and delivery options">
                  <div className={`shop-fulfillment-card${form.data.offers_pickup ? ' is-enabled' : ''}`}>
                    <div className="shop-toggle-row">
                      <span><b>Campus pickup</b><small>Let buyers collect orders at a campus spot.</small></span>
                      <input type="checkbox" checked={form.data.offers_pickup} onChange={(event) => form.setData('offers_pickup', event.target.checked)} aria-label="Offer campus pickup" />
                    </div>
                    {form.data.offers_pickup && (
                      <div className="shop-fulfillment-body">
                        <label htmlFor="pickup-location">Pickup hall <b>*</b></label>
                        <select id="pickup-location" value={form.data.pickup_location} onChange={(event) => form.setData('pickup_location', event.target.value)}>
                          <option value="">Choose a hall</option>
                          {campusZones.map((hall) => <option key={hall} value={hall}>{hall}</option>)}
                        </select>
                        {form.errors.pickup_location && <small className="field-error">{form.errors.pickup_location}</small>}
                      </div>
                    )}
                  </div>

                  <div className="shop-fulfillment-divider" aria-hidden="true"><span>Delivery</span></div>

                  <div className={`shop-fulfillment-card${form.data.offers_delivery ? ' is-enabled' : ''}`}>
                    <div className="shop-toggle-row">
                      <span><b>Hostel / campus delivery</b><small>Set the areas you deliver to and any delivery fee.</small></span>
                      <input type="checkbox" checked={form.data.offers_delivery} onChange={(event) => form.setData('offers_delivery', event.target.checked)} aria-label="Offer campus delivery" />
                    </div>
                    {form.data.offers_delivery && (
                      <div className="shop-fulfillment-body shop-delivery-builder">
                        <div className="shop-zone-add-row"><input aria-label="Delivery area" value={zoneName} onChange={(event) => setZoneName(event.target.value)} placeholder="Hostel or delivery zone" /><label><span>₦</span><input aria-label="Delivery fee in naira" type="number" min="0" value={zoneFee} onChange={(event) => setZoneFee(event.target.value)} /></label><button type="button" onClick={addDeliveryZone}>Add zone</button></div>
                        <div className="shop-zone-list">{form.data.delivery_zones.map((zone) => <span key={zone.name}>{zone.name} · {zone.fee === 0 ? 'Free' : formatNaira(zone.fee)}<button type="button" aria-label={`Remove ${zone.name}`} onClick={() => form.setData('delivery_zones', form.data.delivery_zones.filter((item) => item.name !== zone.name))}>×</button></span>)}</div>
                        {fieldError('delivery_zones') && <small className="field-error">{fieldError('delivery_zones')}</small>}
                      </div>
                    )}
                  </div>
                </div>

                <label>Typical prep / delivery time</label>
                <div className="shop-pill-group">{prepTimes.map((time) => <button type="button" key={time} className={form.data.prep_or_delivery_time === time ? 'is-selected' : ''} onClick={() => form.setData('prep_or_delivery_time', form.data.prep_or_delivery_time === time ? '' : time)}>{time}</button>)}</div>

                <div className="shop-hours-heading"><div><label>Weekly operating hours</label><small>Optional. Closed days are left off.</small></div><button type="button" onClick={applyMondayHours}>Apply Monday to Mon-Fri</button></div>
                <div className="shop-hours-table">{weekdays.map((day) => <div className="shop-hours-row" key={day}><b>{day}</b><input type="checkbox" checked={form.data.operating_hours[day].open} onChange={(event) => updateHours(day, 'open', event.target.checked)} aria-label={`${day} open`} /><span>{form.data.operating_hours[day].open ? 'Open' : 'Closed'}</span><input type="time" disabled={!form.data.operating_hours[day].open} value={form.data.operating_hours[day].start} onChange={(event) => updateHours(day, 'start', event.target.value)} aria-label={`${day} opening time`} /><span>to</span><input type="time" disabled={!form.data.operating_hours[day].open} value={form.data.operating_hours[day].end} onChange={(event) => updateHours(day, 'end', event.target.value)} aria-label={`${day} closing time`} /></div>)}</div>
                {fieldError('operating_hours') && <small className="field-error">{fieldError('operating_hours')}</small>}
              </div>}

              {stage === 3 && <div className="shop-wizard-fields">
                <fieldset className="shop-order-channel-card">
                  <legend>Accepted order channels</legend>
                  <label><input type="checkbox" checked={Boolean(form.data.whatsapp_number.trim() || form.data.telegram_handle.trim() || form.data.snapchat_handle.trim() || form.data.instagram_handle.trim() || form.data.tiktok_handle.trim())} disabled readOnly /><span><b>Contact checkout</b><small>Buyers can send the order summary through any contact method saved for your shop.</small></span><strong>{primaryContactLabel}</strong></label>
                  <label><input type="checkbox" checked={form.data.accepts_online_payment} disabled={!paystackAvailable} onChange={(event) => form.setData('accepts_online_payment', event.target.checked)} /><span><b>Online checkout with Paystack</b><small>{paystackAvailable ? 'Accept card, bank transfer, and USSD payments. Payouts go to your verified bank account.' : 'Online checkout will be available after Campus Store configures Paystack.'}</small></span><strong>{paystackAvailable ? 'Available' : 'Unavailable'}</strong></label>
                  {form.errors.accepts_online_payment && <small className="field-error">{form.errors.accepts_online_payment}</small>}
                  {form.data.accepts_online_payment && <div className="shop-payout-fields">
                    <label htmlFor="paystack-bank">Payout bank <b>*</b></label>
                    <select id="paystack-bank" value={form.data.bank_code} onChange={(event) => form.setData('bank_code', event.target.value)} required>
                      <option value="">Choose your Nigerian bank</option>
                      {paystackBanks.map((bank) => <option value={bank.code} key={bank.code}>{bank.name}</option>)}
                    </select>
                    {form.errors.bank_code && <small className="field-error">{form.errors.bank_code}</small>}
                    {draftStore?.payoutAccountLastFour && <small>Saved payout account ending in {draftStore.payoutAccountLastFour}{draftStore.bankName ? ` · ${draftStore.bankName}` : ''}. Leave the account number blank to keep it.</small>}
                    <label htmlFor="paystack-account-number">10-digit account number <b>*</b></label>
                    <input id="paystack-account-number" type="text" inputMode="numeric" autoComplete="off" maxLength={10} value={form.data.account_number} onChange={(event) => form.setData('account_number', event.target.value.replace(/\D/g, '').slice(0, 10))} placeholder="Enter account number" />
                    {form.errors.account_number && <small className="field-error">{form.errors.account_number}</small>}
                    {draftStore?.payoutAccountName && <small>Verified account name: {draftStore.payoutAccountName}</small>}
                    <p className="shop-form-hint">Paystack verifies the account before enabling checkout. The {platformCommissionPercentage}% {proPlan ? 'Pro' : 'Basic'}-tier commission is split equally: half is added to the buyer’s checkout total and half is deducted from the seller’s proceeds. Paystack processing charges are deducted separately from the seller payout.</p>
                  </div>}
                  {!paystackAvailable && <p className="shop-form-hint">Contact checkout remains available through {primaryContactLabel}. Paystack credentials are required to enable online payments.</p>}
                </fieldset>

                <label htmlFor="order-instructions">Buyer notes / order instructions <small>(optional)</small></label>
                <textarea id="order-instructions" rows={3} maxLength={1000} value={form.data.order_instructions} onChange={(event) => form.setData('order_instructions', event.target.value)} placeholder="e.g. Include your preferred size or colour in the order note." />

                <label htmlFor="return-policy">Return / refund policy</label>
                <select id="return-policy" value={policyCustom ? 'custom' : form.data.return_policy} onChange={(event) => {
                  if (event.target.value === 'custom') {
                    setPolicyCustom(true);
                    form.setData('return_policy', '');
                  } else {
                    setPolicyCustom(false);
                    form.setData('return_policy', event.target.value);
                  }
                }}>
                  <option value="">Choose a policy (optional)</option>
                  {returnPolicies.map((policy) => <option value={policy} key={policy}>{policy}</option>)}
                  <option value="custom">Custom policy</option>
                </select>
                {policyCustom && <textarea rows={3} maxLength={3000} value={form.data.return_policy} onChange={(event) => form.setData('return_policy', event.target.value)} placeholder="Write your return or refund policy." aria-label="Custom return policy" />}
              </div>}

              {stage === 4 && <div className="shop-wizard-fields">
                <div className="shop-launch-summary">
                  <div className="shop-summary-heading"><span className="eyebrow">LAUNCH SUMMARY</span><b>{completedItems} of 5 sections ready</b></div>
                  <dl>
                    <div><dt>Store URL</dt><dd>/{form.data.slug || 'your-shop'}</dd></div>
                    <div><dt>Business</dt><dd>{businessTypeName} · {form.data.category || 'Category not selected'}</dd></div>
                    <div><dt>Delivery zones</dt><dd>{form.data.offers_delivery ? form.data.delivery_zones.length : 'Not offered'}</dd></div>
                    <div><dt>Buyer contact</dt><dd>{primaryContactLabel}</dd></div>
                    <div><dt>Online checkout</dt><dd>{form.data.accepts_online_payment ? (draftStore?.payoutAccountName || form.data.account_number ? 'Paystack payout account required/verified on launch' : 'Paystack payout details needed') : 'Contact seller'}</dd></div>
                    <div><dt>Verification</dt><dd>{form.data.matric_number ? 'Details provided · pending review' : 'Optional · not started'}</dd></div>
                  </dl>
                </div>

                <label htmlFor="matric-number">Matric/Reg No. <small>(optional for draft)</small></label>
                <input id="matric-number" value={form.data.matric_number} onChange={(event) => form.setData('matric_number', event.target.value)} placeholder="25XX00000/2X0XXXX" />
                <label htmlFor="hall-residence">Hall of residence / off-campus area <small>(optional)</small></label>
                <input id="hall-residence" value={form.data.hall_of_residence} onChange={(event) => form.setData('hall_of_residence', event.target.value)} placeholder="e.g. Peter Hall or Ota" />
                <p className="shop-form-hint">Verification details stay pending until reviewed. They are not shown on your storefront.</p>

                <label className="shop-agreement"><input type="checkbox" checked={form.data.agreement} onChange={(event) => { form.setData('agreement', event.target.checked); setAgreementError(''); }} /><span>I confirm I am a student or authorized campus vendor and my listings comply with campus guidelines.</span></label>
                {(agreementError || form.errors.agreement) && <small className="field-error">{agreementError || form.errors.agreement}</small>}
                {(submitError || errorEntries.length > 0) && (
                  <div className="form-alert" role="alert">
                    {submitError && <div>{submitError}</div>}
                    {errorEntries.map(([field, msg]) => (
                      <div key={field}>{msg}</div>
                    ))}
                  </div>
                )}
              </div>}

              <div className="shop-wizard-actions">
                {stage > 0 && <button type="button" className="button button-outline" onClick={() => goTo(stage - 1, 'backward')}><Icon name="arrow-left" size={14} />Back</button>}
                {stage < 4 ? <button type="button" className="button button-dark" onClick={continueWizard}>Continue <Icon name="arrow-right" size={14} /></button> : <div className="shop-review-actions"><button type="button" className="button button-outline" onClick={() => submitStore('draft')} disabled={form.processing}>{form.processing ? 'Saving…' : 'Save as Draft'}</button><button type="button" className="button button-dark" onClick={() => submitStore('active')} disabled={form.processing}>{form.processing ? 'Launching…' : 'Launch my shop'} <Icon name="arrow-right" size={14} /></button></div>}
              </div>
            </div>
          </section>

          <aside className="shop-preview-panel" aria-label="Live storefront preview">
            <div className="shop-preview-heading"><span className="eyebrow">LIVE STOREFRONT PREVIEW</span><span>Updates as you edit</span></div>
            <div className="shop-live-preview" style={previewStyle}>
              {form.data.announcement_banner && <div className="shop-preview-announcement">{form.data.announcement_banner}</div>}
              <div className={`shop-preview-banner shop-banner-${form.data.banner_style}`} style={{ backgroundImage: `linear-gradient(135deg, rgba(15, 23, 42, .12), rgba(15, 23, 42, .42)), url("${coverPreview || '/images/shop-placeholder.svg'}")` }}>
                <span className="shop-preview-logo"><img src={logoPreview || '/images/campus-store-logo.png'} alt="" /></span>
              </div>
              <div className="shop-preview-content">
                <span className="shop-preview-category">{form.data.category || 'Your category'} · {businessTypeName}</span>
                <h2>{form.data.name || 'Your new shop'}</h2>
                <p className="shop-preview-tagline">{form.data.tagline || 'Your tagline will show beneath the shop name.'}</p>
                <p>{form.data.bio || 'A short introduction to your shop will appear here.'}</p>
                <div className="shop-preview-tags">{form.data.subcategories.map((tag) => <span key={tag}>{tag}</span>)}</div>
                <div className={`shop-preview-catalog shop-preview-catalog-${form.data.layout_style}`}><i /><i /><i /></div>
                <div className="shop-preview-footer"><span>Contact via {primaryContactLabel}</span><b>₦</b></div>
              </div>
            </div>
            <p className="shop-preview-url">Your shop link <b>/{form.data.slug || 'your-shop'}</b></p>
          </aside>
        </div>
      </main>
    </SiteLayout>
  );
}
