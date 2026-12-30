import { formatDate } from '../../lib/format';
import { useEffect, useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import type { FormEvent, KeyboardEvent } from 'react';
import Icon from '../../Components/Icon';
import { PHONE_INPUT_PROPS, sanitizePhoneInput } from '../../lib/phoneInput';
import { prepareProductImage } from '../../lib/imageUpload';
import AdminLayout, { type ActiveAdminStore, type AdminStore } from '../../Components/AdminLayout';
import {
  DEFAULT_MAX_UPLOAD_BYTES,
  DEFAULT_MAX_UPLOAD_LABEL,
  firstVerificationError,
  formatFileSize,
  validateVerificationFile,
} from '../../lib/verificationUpload';

const MAX_LOGO_BYTES = 2 * 1024 * 1024;
const MAX_BANNER_BYTES = 5 * 1024 * 1024;

type Zone = { name: string; fee: number | string };
type Hours = { open: boolean; start: string; end: string };
type SettingsData = {
  name: string; tagline: string; bio: string; category: string; business_type: string; subcategories: string[];
  announcement_banner: string; banner_style: string;
  logo: File | null; remove_logo: boolean;
  cover_image: File | null; remove_cover_image: boolean;
  landing_card_image: File | null; remove_landing_card_image: boolean;
  whatsapp_number: string; accepts_whatsapp_orders: boolean; telegram_handle: string; snapchat_handle: string; instagram_handle: string; tiktok_handle: string;
  campus_zone: string; offers_pickup: boolean; pickup_location: string; offers_delivery: boolean; delivery_zones: Zone[]; free_delivery_threshold: string; prep_or_delivery_time: string;
  operating_hours: Record<string, Hours>; accepts_online_payment: boolean; bank_code: string; account_number: string; return_policy: string; order_instructions: string;
};
type VerificationInfo = {
  billingTier: 'basic' | 'paid' | 'free';
  eligible?: boolean;
  status: string;
  verified?: boolean;
  note: string | null;
  verifiedAt?: string | null;
  expiresAt?: string | null;
  isExpired?: boolean;
  maxUploadBytes?: number;
  maxUploadLabel?: string;
  latestRequest: {
    id: number;
    method: string;
    status: string;
    studentEmail: string | null;
    documentType: string | null;
    reviewNote: string | null;
    createdAt: string | null;
  } | null;
};
type DeleteStoreInfo = {
  canDelete: boolean;
  isOwner: boolean;
  isDemo: boolean;
  productCount: number;
  activeOrderCount: number;
  openRefundCount: number;
  openDisputeCount: number;
};
type Props = { activeStore: ActiveAdminStore; stores: AdminStore[]; campusZones: string[]; storeCategories: string[]; businessTypes: Record<string, string>; bannerStyles: Record<string, string>; isProPlan?: boolean; prepTimes: string[]; documentTypes: Record<string, string>; studentEmailDomains: string[]; verification: VerificationInfo; deleteStore: DeleteStoreInfo; settings: {
  name: string; tagline?: string | null; bio?: string | null; category?: string; businessType?: string; subcategories?: string[]; announcementBanner?: string | null; bannerStyle?: string; logoUrl?: string | null; coverImageUrl?: string | null; landingCardImageUrl?: string | null;
  whatsappNumber: string | null; acceptsWhatsappOrders: boolean; telegramHandle: string | null; snapchatHandle: string | null; instagramHandle: string | null; tiktokHandle?: string | null;
  campusZone: string | null; offersPickup: boolean; pickupLocation: string | null; offersDelivery: boolean; deliveryZones: Zone[]; freeDeliveryThreshold: number | null; prepOrDeliveryTime: string | null;
  operatingHours: Record<string, Hours>; acceptsOnlinePayment: boolean; onlineCheckoutAvailable: boolean; paystackSubaccountConnected: boolean; bankName: string | null; payoutAccountLastFour: string | null; paystackConfigured: boolean; paystackBanks: { name: string; code: string }[]; platformCommissionPercentage: number; returnPolicy: string | null; orderInstructions: string | null;
} };
const weekdays = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
const defaultHours = Object.fromEntries(weekdays.map((day) => [day.toLowerCase(), { open: false, start: '09:00', end: '17:00' }])) as Record<string, Hours>;

export default function Settings({ activeStore, stores, campusZones, storeCategories = [], businessTypes = {}, bannerStyles = {}, isProPlan = false, prepTimes, documentTypes, studentEmailDomains, verification, deleteStore, settings }: Props) {
  const [verifyMethod, setVerifyMethod] = useState<'student_email' | 'document'>('student_email');
  const [confirmingDelete, setConfirmingDelete] = useState(false);
  const [tagInput, setTagInput] = useState('');
  const [brandImageErrors, setBrandImageErrors] = useState<{ logo?: string; cover_image?: string; landing_card_image?: string }>({});
  const [logoPreview, setLogoPreview] = useState<string | null>(settings.logoUrl ?? null);
  const [coverPreview, setCoverPreview] = useState<string | null>(settings.coverImageUrl ?? null);
  const [landingCardPreview, setLandingCardPreview] = useState<string | null>(settings.landingCardImageUrl ?? null);
  const deleteForm = useForm({ confirm_slug: '' });
  const verificationForm = useForm<{
    method: 'student_email' | 'document';
    student_email: string;
    document_type: string;
    matric_number: string;
    document: File | null;
    selfie: File | null;
    verification?: string;
  }>({
    method: 'student_email',
    student_email: '',
    document_type: Object.keys(documentTypes)[0] ?? 'student_id',
    matric_number: '',
    document: null,
    selfie: null,
  });

  const form = useForm<SettingsData>({
    name: settings.name,
    tagline: settings.tagline ?? '',
    bio: settings.bio ?? '',
    category: settings.category ?? '',
    business_type: settings.businessType ?? 'products',
    subcategories: settings.subcategories ?? [],
    announcement_banner: settings.announcementBanner ?? '',
    banner_style: settings.bannerStyle ?? 'emerald',
    logo: null,
    remove_logo: false,
    cover_image: null,
    remove_cover_image: false,
    landing_card_image: null,
    remove_landing_card_image: false,
    whatsapp_number: settings.whatsappNumber ?? '', accepts_whatsapp_orders: settings.acceptsWhatsappOrders,
    telegram_handle: settings.telegramHandle ?? '', snapchat_handle: settings.snapchatHandle ?? '', instagram_handle: settings.instagramHandle ?? '', tiktok_handle: settings.tiktokHandle ?? '',
    campus_zone: settings.campusZone ?? '', offers_pickup: settings.offersPickup, pickup_location: settings.pickupLocation ?? '', offers_delivery: settings.offersDelivery,
    delivery_zones: settings.deliveryZones?.length ? settings.deliveryZones : (settings.offersDelivery ? [{ name: '', fee: '' }] : []),
    free_delivery_threshold: settings.freeDeliveryThreshold !== null ? String(settings.freeDeliveryThreshold) : '',
    prep_or_delivery_time: settings.prepOrDeliveryTime ?? '',
    operating_hours: { ...defaultHours, ...(settings.operatingHours ?? {}) }, accepts_online_payment: settings.acceptsOnlinePayment,
    bank_code: '', account_number: '',
    return_policy: settings.returnPolicy ?? '', order_instructions: settings.orderInstructions ?? '',
  });
  useEffect(() => {
    if (form.data.remove_logo) {
      setLogoPreview(null);
      return;
    }
    if (!form.data.logo) {
      setLogoPreview(settings.logoUrl ?? null);
      return;
    }
    const url = URL.createObjectURL(form.data.logo);
    setLogoPreview(url);
    return () => URL.revokeObjectURL(url);
  }, [form.data.logo, form.data.remove_logo, settings.logoUrl]);

  useEffect(() => {
    if (form.data.remove_cover_image) {
      setCoverPreview(null);
      return;
    }
    if (!form.data.cover_image) {
      setCoverPreview(settings.coverImageUrl ?? null);
      return;
    }
    const url = URL.createObjectURL(form.data.cover_image);
    setCoverPreview(url);
    return () => URL.revokeObjectURL(url);
  }, [form.data.cover_image, form.data.remove_cover_image, settings.coverImageUrl]);

  useEffect(() => {
    if (form.data.remove_landing_card_image) {
      setLandingCardPreview(null);
      return;
    }
    if (!form.data.landing_card_image) {
      setLandingCardPreview(settings.landingCardImageUrl ?? null);
      return;
    }
    const url = URL.createObjectURL(form.data.landing_card_image);
    setLandingCardPreview(url);
    return () => URL.revokeObjectURL(url);
  }, [form.data.landing_card_image, form.data.remove_landing_card_image, settings.landingCardImageUrl]);

  const handleBrandImagePick = async (
    field: 'logo' | 'cover_image' | 'landing_card_image',
    input: HTMLInputElement,
    maxBytes: number,
  ) => {
    const file = input.files?.[0] ?? null;
    if (!file) return;
    const result = await prepareProductImage(file, maxBytes);
    if (result.error || !result.file) {
      input.value = '';
      setBrandImageErrors((prev) => ({ ...prev, [field]: result.error ?? 'Could not read this image.' }));
      return;
    }
    setBrandImageErrors((prev) => ({ ...prev, [field]: undefined }));
    const removeKey = field === 'logo' ? 'remove_logo' : field === 'cover_image' ? 'remove_cover_image' : 'remove_landing_card_image';
    form.setData((prev) => ({ ...prev, [field]: result.file, [removeKey]: false }));
  };

  const addTag = (event: KeyboardEvent<HTMLInputElement>) => {
    if (event.key !== 'Enter') return;
    event.preventDefault();
    const value = tagInput.trim();
    if (!value || form.data.subcategories.length >= 5 || form.data.subcategories.includes(value)) return;
    form.setData('subcategories', [...form.data.subcategories, value]);
    setTagInput('');
  };

  const maxUploadBytes = verification.maxUploadBytes ?? DEFAULT_MAX_UPLOAD_BYTES;
  const maxUploadLabel = verification.maxUploadLabel ?? DEFAULT_MAX_UPLOAD_LABEL;
  const [clientVerifyError, setClientVerifyError] = useState<string | null>(null);
  const submit = (event: FormEvent) => {
    event.preventDefault();
    const hasFile = Boolean(form.data.logo || form.data.cover_image || form.data.landing_card_image);
    const url = `/seller-admin/stores/${encodeURIComponent(activeStore.slug)}/settings`;
    if (hasFile) {
      form.transform((data) => ({ ...data, _method: 'put' }));
      form.post(url, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
          form.setData((prev) => ({
            ...prev,
            logo: null,
            remove_logo: false,
            cover_image: null,
            remove_cover_image: false,
            landing_card_image: null,
            remove_landing_card_image: false,
          }));
        },
        onFinish: () => form.transform((data) => data),
      });
      return;
    }
    form.put(url, {
      preserveScroll: true,
      onSuccess: () => {
        form.setData((prev) => ({
          ...prev,
          remove_logo: false,
          remove_cover_image: false,
          remove_landing_card_image: false,
        }));
      },
    });
  };
  const handleVerifyFile = (field: 'document' | 'selfie', file: File | null) => {
    setClientVerifyError(null);
    verificationForm.clearErrors(field);
    if (!file) {
      verificationForm.setData(field, null);
      return;
    }
    const err = validateVerificationFile(file, field, maxUploadBytes, maxUploadLabel);
    if (err) {
      verificationForm.setData(field, null);
      verificationForm.setError(field, err);
      setClientVerifyError(err);
      return;
    }
    verificationForm.setData(field, file);
  };
  const submitVerification = (event: FormEvent) => {
    event.preventDefault();
    setClientVerifyError(null);
    if (verifyMethod === 'document') {
      if (!verificationForm.data.document) {
        const msg = 'Upload a valid student ID, course form, admission letter, or school fees receipt.';
        verificationForm.setError('document', msg);
        setClientVerifyError(msg);
        return;
      }
      const docErr = validateVerificationFile(verificationForm.data.document, 'document', maxUploadBytes, maxUploadLabel);
      if (docErr) {
        verificationForm.setError('document', docErr);
        setClientVerifyError(docErr);
        return;
      }
      if (verificationForm.data.selfie) {
        const selfieErr = validateVerificationFile(verificationForm.data.selfie, 'selfie', maxUploadBytes, maxUploadLabel);
        if (selfieErr) {
          verificationForm.setError('selfie', selfieErr);
          setClientVerifyError(selfieErr);
          return;
        }
      }
    }
    verificationForm.transform((data) => ({ ...data, method: verifyMethod }));
    verificationForm.post(`/seller-admin/stores/${encodeURIComponent(activeStore.slug)}/verification-request`, {
      forceFormData: true,
      preserveScroll: true,
      onSuccess: () => {
        setClientVerifyError(null);
        verificationForm.setData((prev) => ({ ...prev, document: null, selfie: null }));
      },
      onError: (errs) => {
        setClientVerifyError(firstVerificationError(errs));
      },
      onFinish: () => verificationForm.transform((data) => data),
    });
  };
  const setHour = (day: string, key: keyof Hours, value: string | boolean) => form.setData('operating_hours', { ...form.data.operating_hours, [day]: { ...form.data.operating_hours[day], [key]: value } });
  const setZone = (index: number, key: keyof Zone, value: string) => form.setData('delivery_zones', form.data.delivery_zones.map((zone, current) => current === index ? { ...zone, [key]: value } : zone));
  const contactCount = [form.data.accepts_whatsapp_orders && form.data.whatsapp_number, form.data.telegram_handle, form.data.snapchat_handle, form.data.instagram_handle, form.data.tiktok_handle].filter(Boolean).length;

  const deleteBlockers = [
    deleteStore.activeOrderCount > 0 ? `${deleteStore.activeOrderCount} active ${deleteStore.activeOrderCount === 1 ? 'order' : 'orders'}` : null,
    deleteStore.openRefundCount > 0 ? `${deleteStore.openRefundCount} pending ${deleteStore.openRefundCount === 1 ? 'refund request' : 'refund requests'}` : null,
    deleteStore.openDisputeCount > 0 ? `${deleteStore.openDisputeCount} open ${deleteStore.openDisputeCount === 1 ? 'dispute' : 'disputes'}` : null,
  ].filter(Boolean) as string[];
  const submitDeleteStore = (event: FormEvent) => {
    event.preventDefault();
    deleteForm.delete(`/seller-admin/stores/${encodeURIComponent(activeStore.slug)}`, {
      preserveScroll: true,
    });
  };

  return <AdminLayout title="Settings" active="settings" stores={stores} activeStore={activeStore}>
    <form className="admin-settings-form" onSubmit={submit}>
      <section className="admin-panel admin-settings-section"><div className="admin-settings-section-icon"><Icon name="store" size={20} /></div><div className="admin-settings-section-body"><span className="admin-eyebrow">SHOP PROFILE</span><h2>Basic information</h2><p>Keep your public shop details accurate and editable anytime without opening the Shop Editor.</p><div className="admin-form-grid">
        <label className="admin-field admin-field--wide">Shop name<input value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} required maxLength={100} />{form.errors.name && <small className="admin-field-error">{form.errors.name}</small>}</label>
        <label className="admin-field admin-field--wide">Short tagline <small>(max 100 characters)</small><input value={form.data.tagline} onChange={(event) => form.setData('tagline', event.target.value)} maxLength={100} placeholder="e.g. Good finds, made for campus life." />{form.errors.tagline && <small className="admin-field-error">{form.errors.tagline}</small>}</label>
        <label className="admin-field admin-field--wide">About your shop <small>(max 500 characters)</small><textarea rows={3} value={form.data.bio} onChange={(event) => form.setData('bio', event.target.value)} maxLength={500} placeholder="Tell students what makes your shop special." />{form.errors.bio && <small className="admin-field-error">{form.errors.bio}</small>}</label>
        {storeCategories.length > 0 && <label className="admin-field">Primary category<select value={form.data.category} onChange={(event) => form.setData('category', event.target.value)} required>{storeCategories.map((category) => <option key={category} value={category}>{category}</option>)}</select>{form.errors.category && <small className="admin-field-error">{form.errors.category}</small>}</label>}
        {Object.keys(businessTypes).length > 0 && <label className="admin-field">Business type<select value={form.data.business_type} onChange={(event) => form.setData('business_type', event.target.value)}>{Object.entries(businessTypes).map(([key, label]) => <option key={key} value={key}>{label}</option>)}</select>{form.errors.business_type && <small className="admin-field-error">{form.errors.business_type}</small>}</label>}
        <label className="admin-field">Campus zone<select value={form.data.campus_zone} onChange={(event) => form.setData('campus_zone', event.target.value)}><option value="">Choose a hall</option>{campusZones.map((zone) => <option key={zone}>{zone}</option>)}</select>{form.errors.campus_zone && <small className="admin-field-error">{form.errors.campus_zone}</small>}</label>
        <label className="admin-field">Preparation / delivery time<select value={form.data.prep_or_delivery_time} onChange={(event) => form.setData('prep_or_delivery_time', event.target.value)}><option value="">Choose an estimate</option>{prepTimes.map((time) => <option key={time}>{time}</option>)}</select>{form.errors.prep_or_delivery_time && <small className="admin-field-error">{form.errors.prep_or_delivery_time}</small>}</label>
        <div className="admin-field admin-field--wide">
          <span>Tags / subcategories <small>(up to 5 - press Enter to add)</small></span>
          <input value={tagInput} onChange={(event) => setTagInput(event.target.value)} onKeyDown={addTag} placeholder="Type a tag and press Enter" disabled={form.data.subcategories.length >= 5} />
          {form.data.subcategories.length > 0 && (
            <div className="shop-tag-list" style={{ marginTop: 8 }}>
              {form.data.subcategories.map((tag) => (
                <button type="button" key={tag} onClick={() => form.setData('subcategories', form.data.subcategories.filter((item) => item !== tag))}>
                  {tag}<span aria-hidden="true">×</span>
                </button>
              ))}
            </div>
          )}
          {form.errors.subcategories && <small className="admin-field-error">{form.errors.subcategories}</small>}
        </div>
        {isProPlan && (
          <>
            <label className="admin-field admin-field--wide">Storefront announcement <small>(optional, max 140 characters)</small><input value={form.data.announcement_banner} onChange={(event) => form.setData('announcement_banner', event.target.value)} maxLength={140} placeholder="e.g. Free delivery to Peter Hall today!" />{form.errors.announcement_banner && <small className="admin-field-error">{form.errors.announcement_banner}</small>}</label>
            {Object.keys(bannerStyles).length > 0 && (
              <label className="admin-field admin-field--wide">Banner fallback style<select value={form.data.banner_style} onChange={(event) => form.setData('banner_style', event.target.value)}>{Object.entries(bannerStyles).map(([key, label]) => <option key={key} value={key}>{label}</option>)}</select>{form.errors.banner_style && <small className="admin-field-error">{form.errors.banner_style}</small>}</label>
            )}
          </>
        )}
      </div>

      <div className="shop-upload-grid" style={{ marginTop: 18 }}>
        <div className="shop-upload-card">
          <label htmlFor="settings-logo-file" style={{ cursor: 'pointer', display: 'grid', justifyItems: 'center', gap: 6, width: '100%' }}>
            <span className="shop-upload-preview shop-upload-logo"><img src={logoPreview || '/images/campus-store-logo.png'} alt="Shop logo preview" /></span>
            <b>Shop logo / avatar</b>
            <small>JPG/PNG/WebP up to 2 MB</small>
            <input id="settings-logo-file" type="file" accept=".jpg,.jpeg,.jfif,.png,.webp,image/jpeg,image/png,image/webp" onChange={(event) => void handleBrandImagePick('logo', event.currentTarget, MAX_LOGO_BYTES)} />
          </label>
          {logoPreview && (
            <button type="button" className="admin-text-link" style={{ marginTop: 6 }} onClick={() => form.setData((prev) => ({ ...prev, logo: null, remove_logo: true }))}>
              Remove logo
            </button>
          )}
          {(brandImageErrors.logo || form.errors.logo) && <small className="admin-field-error">{brandImageErrors.logo || form.errors.logo}</small>}
        </div>

        {isProPlan && (
          <>
            <div className="shop-upload-card shop-upload-card-banner">
              <label htmlFor="settings-cover-file" style={{ cursor: 'pointer', display: 'grid', justifyItems: 'center', gap: 6, width: '100%' }}>
                <span className={`shop-upload-preview shop-upload-banner shop-banner-${form.data.banner_style}`} style={{ backgroundImage: `linear-gradient(135deg, rgba(15, 23, 42, .12), rgba(15, 23, 42, .35)), url("${coverPreview || '/images/shop-placeholder.svg'}")` }} />
                <b>Hero cover banner</b>
                <small>Shown inside your shop above the logo. Up to 5 MB.</small>
                <input id="settings-cover-file" type="file" accept=".jpg,.jpeg,.jfif,.png,.webp,image/jpeg,image/png,image/webp" onChange={(event) => void handleBrandImagePick('cover_image', event.currentTarget, MAX_BANNER_BYTES)} />
              </label>
              {coverPreview && (
                <button type="button" className="admin-text-link" style={{ marginTop: 6 }} onClick={() => form.setData((prev) => ({ ...prev, cover_image: null, remove_cover_image: true }))}>
                  Remove banner
                </button>
              )}
              {(brandImageErrors.cover_image || form.errors.cover_image) && <small className="admin-field-error">{brandImageErrors.cover_image || form.errors.cover_image}</small>}
            </div>

            <div className="shop-upload-card shop-upload-card-deck">
              <label htmlFor="settings-landing-card-file" style={{ cursor: 'pointer', display: 'grid', justifyItems: 'center', gap: 6, width: '100%' }}>
                <span className="shop-upload-preview shop-upload-deck-preview" style={landingCardPreview ? { backgroundImage: `linear-gradient(135deg, rgba(15, 23, 42, .48), rgba(15, 23, 42, .62)), url("${landingCardPreview}")` } : undefined}>
                  <img src={logoPreview || '/images/campus-store-logo.png'} alt="" />
                </span>
                <b>Shop card image</b>
                <small>Optional for Explore, All Shops &amp; Landing. Leave blank to reuse Hero cover banner.</small>
                <input id="settings-landing-card-file" type="file" accept=".jpg,.jpeg,.jfif,.png,.webp,image/jpeg,image/png,image/webp" onChange={(event) => void handleBrandImagePick('landing_card_image', event.currentTarget, MAX_BANNER_BYTES)} />
              </label>
              {landingCardPreview && (
                <button type="button" className="admin-text-link" style={{ marginTop: 6 }} onClick={() => form.setData((prev) => ({ ...prev, landing_card_image: null, remove_landing_card_image: true }))}>
                  Use hero banner
                </button>
              )}
              {(brandImageErrors.landing_card_image || form.errors.landing_card_image) && <small className="admin-field-error">{brandImageErrors.landing_card_image || form.errors.landing_card_image}</small>}
            </div>
          </>
        )}
      </div>
      </div></section>

      <section className="admin-panel admin-settings-section"><div className="admin-settings-section-icon"><Icon name="message" size={20} /></div><div className="admin-settings-section-body"><span className="admin-eyebrow">BUYER CONTACT</span><h2>How buyers reach you</h2><p>At least one contact method must be available for orders.</p><div className="admin-settings-contact-grid"><label className="admin-field">WhatsApp number<input name="whatsapp_number" {...PHONE_INPUT_PROPS} value={form.data.whatsapp_number} onChange={(event) => form.setData('whatsapp_number', sanitizePhoneInput(event.target.value))} placeholder="+234 800 000 0000" maxLength={24} />{form.errors.whatsapp_number && <small className="admin-field-error">{form.errors.whatsapp_number}</small>}</label><label className="admin-toggle-card"><span><strong>Accept WhatsApp orders</strong><small>Show WhatsApp as a contact option.</small></span><input type="checkbox" checked={form.data.accepts_whatsapp_orders} onChange={(event) => form.setData('accepts_whatsapp_orders', event.target.checked)} /></label>
          <label className="admin-field">Telegram username<input value={form.data.telegram_handle} onChange={(event) => form.setData('telegram_handle', event.target.value)} placeholder="@username" />{form.errors.telegram_handle && <small className="admin-field-error">{form.errors.telegram_handle}</small>}</label><label className="admin-field">Instagram username<input value={form.data.instagram_handle} onChange={(event) => form.setData('instagram_handle', event.target.value)} placeholder="@username" />{form.errors.instagram_handle && <small className="admin-field-error">{form.errors.instagram_handle}</small>}</label><label className="admin-field">Snapchat username<input value={form.data.snapchat_handle} onChange={(event) => form.setData('snapchat_handle', event.target.value)} placeholder="username" />{form.errors.snapchat_handle && <small className="admin-field-error">{form.errors.snapchat_handle}</small>}</label><label className="admin-field">TikTok handle<input value={form.data.tiktok_handle} onChange={(event) => form.setData('tiktok_handle', event.target.value)} placeholder="@username" />{form.errors.tiktok_handle && <small className="admin-field-error">{form.errors.tiktok_handle}</small>}</label></div><span className={`admin-contact-count${contactCount ? '' : ' is-error'}`}>{contactCount} contact method{contactCount === 1 ? '' : 's'} available</span></div></section>

      <section className="admin-panel admin-settings-section"><div className="admin-settings-section-icon"><Icon name="map-pin" size={20} /></div><div className="admin-settings-section-body"><span className="admin-eyebrow">FULFILLMENT</span><h2>Pickup and delivery</h2><p>Let buyers know where and how they can collect orders.</p><div className="admin-form-grid"><label className="admin-toggle-card admin-field--wide"><span><strong>Offer campus pickup</strong><small>Buyers can collect orders at a selected hall.</small></span><input type="checkbox" checked={form.data.offers_pickup} onChange={(event) => form.setData('offers_pickup', event.target.checked)} /></label>{form.data.offers_pickup && <label className="admin-field admin-field--wide">Pickup spot<select value={form.data.pickup_location} onChange={(event) => form.setData('pickup_location', event.target.value)}><option value="">Choose a hall</option>{campusZones.map((zone) => <option key={zone}>{zone}</option>)}</select>{form.errors.pickup_location && <small className="admin-field-error">{form.errors.pickup_location}</small>}</label>}
          <label className="admin-toggle-card admin-field--wide"><span><strong>Offer campus delivery</strong><small>Set one or more delivery areas and fees.</small></span><input type="checkbox" checked={form.data.offers_delivery} onChange={(event) => form.setData('offers_delivery', event.target.checked)} /></label>{form.data.offers_delivery && <div className="admin-field admin-field--wide"><div className="admin-delivery-zones">{form.data.delivery_zones.map((zone, index) => <div className="admin-zone-row" key={index}><input aria-label="Delivery area" value={zone.name} onChange={(event) => setZone(index, 'name', event.target.value)} placeholder="Area or hall name" /><input aria-label="Delivery fee in naira" type="number" min="0" step="50" value={zone.fee} onChange={(event) => setZone(index, 'fee', event.target.value)} placeholder="Fee (₦)" />{form.data.delivery_zones.length > 1 && <button type="button" className="admin-icon-button" aria-label="Remove delivery area" onClick={() => form.setData('delivery_zones', form.data.delivery_zones.filter((_, current) => current !== index))}>×</button>}</div>)}<button type="button" className="admin-text-link" onClick={() => form.setData('delivery_zones', [...form.data.delivery_zones, { name: '', fee: '' }])}><Icon name="plus" size={15} />Add delivery area</button></div>{form.errors.delivery_zones && <small className="admin-field-error">{form.errors.delivery_zones}</small>}
          <label className="admin-field" style={{ marginTop: 12 }}>Free delivery threshold (₦, optional)<input type="number" min="0" step="100" value={form.data.free_delivery_threshold} onChange={(event) => form.setData('free_delivery_threshold', event.target.value)} placeholder="Waive delivery fee at or above this subtotal" />{form.errors.free_delivery_threshold && <small className="admin-field-error">{form.errors.free_delivery_threshold}</small>}</label></div>}</div></div></section>

      <section className="admin-panel admin-settings-section"><div className="admin-settings-section-icon"><Icon name="chart" size={20} /></div><div className="admin-settings-section-body"><span className="admin-eyebrow">AVAILABILITY</span><h2>Operating hours</h2><p>Set the hours when buyers should expect a response.</p><div className="admin-hours-list">{weekdays.map((day) => { const key = day.toLowerCase(); const hours = form.data.operating_hours[key]; return <div className={`admin-hours-row${hours?.open ? '' : ' is-closed'}`} key={key}><label><input type="checkbox" checked={hours?.open ?? false} onChange={(event) => setHour(key, 'open', event.target.checked)} /><strong>{day}</strong></label>{hours?.open ? <span className="admin-hours-time"><input type="time" value={hours.start} onChange={(event) => setHour(key, 'start', event.target.value)} /><span>to</span><input type="time" value={hours.end} onChange={(event) => setHour(key, 'end', event.target.value)} /></span> : <span className="admin-hours-closed">Closed</span>}</div>; })}</div></div></section>

      <section className="admin-panel admin-settings-section"><div className="admin-settings-section-icon"><Icon name="wallet" size={20} /></div><div className="admin-settings-section-body"><span className="admin-eyebrow">PAYMENTS</span><h2>Online checkout</h2><p>Connect or update your payout account and accept secure card, bank and transfer payments through Paystack.</p>
        <div className="admin-payout-summary"><span className={`admin-payout-indicator${settings.paystackSubaccountConnected ? ' is-connected' : ''}`}><Icon name={settings.paystackSubaccountConnected ? 'check' : 'lock'} size={17} /></span><span><strong>{settings.paystackSubaccountConnected ? 'Paystack payout account connected' : 'No Paystack payout account connected'}</strong><small>{settings.paystackSubaccountConnected ? `${settings.bankName || 'Bank account'} ending ${settings.payoutAccountLastFour || '••••'}` : settings.paystackConfigured ? 'Add a Nigerian bank account below to connect payouts.' : 'Paystack is not configured by Campus Store yet. Contact the site administrator.'}</small></span></div>
        {settings.paystackConfigured && <div className="admin-form-grid admin-paystack-setup"><label className="admin-field">Payout bank<select value={form.data.bank_code} onChange={(event) => form.setData('bank_code', event.target.value)} disabled={!settings.paystackBanks.length}><option value="">{settings.paystackSubaccountConnected ? 'Keep current payout account' : 'Choose a bank'}</option>{settings.paystackBanks.map((bank) => <option value={bank.code} key={bank.code}>{bank.name}</option>)}</select>{form.errors.bank_code && <small className="admin-field-error">{form.errors.bank_code}</small>}</label><label className="admin-field">10-digit account number<input type="text" inputMode="numeric" autoComplete="off" maxLength={10} value={form.data.account_number} onChange={(event) => form.setData('account_number', event.target.value.replace(/\D/g, '').slice(0, 10))} placeholder={settings.paystackSubaccountConnected ? 'Only needed to change payout account' : 'Enter account number'} />{form.errors.account_number && <small className="admin-field-error">{form.errors.account_number}</small>}</label><small className="admin-paystack-note">Enter both details, then click Save settings. Paystack verifies the account before connecting it. The {settings.platformCommissionPercentage}% commission is split equally between the buyer’s checkout total and the seller’s proceeds; processing charges are deducted separately. Paystack payouts are not instant - settled funds reach your bank on a T+1 business day schedule (excluding weekends and public holidays).{settings.paystackBanks.length === 0 ? ' The bank list is unavailable right now; refresh to try again.' : ''}</small></div>}
        <label className={`admin-toggle-card admin-paystack-toggle${!settings.onlineCheckoutAvailable && !form.data.accepts_online_payment && !(settings.paystackConfigured && form.data.bank_code && form.data.account_number.length === 10) ? ' is-disabled' : ''}`}><span><strong>Accept online payments</strong><small>{settings.onlineCheckoutAvailable || (settings.paystackConfigured && form.data.bank_code && form.data.account_number.length === 10) ? 'Buyers can check out through Paystack after you save.' : 'Connect a seller payout account to enable live checkout.'}</small></span><input type="checkbox" checked={form.data.accepts_online_payment} disabled={!settings.onlineCheckoutAvailable && !form.data.accepts_online_payment && !(settings.paystackConfigured && form.data.bank_code && form.data.account_number.length === 10)} onChange={(event) => form.setData('accepts_online_payment', event.target.checked)} /></label>{form.errors.accepts_online_payment && <small className="admin-field-error">{form.errors.accepts_online_payment}</small>}</div></section>

      <section className="admin-panel admin-settings-section"><div className="admin-settings-section-icon"><Icon name="shield-check" size={20} /></div><div className="admin-settings-section-body"><span className="admin-eyebrow">ORDER POLICIES</span><h2>Buyer instructions</h2><p>Explain any useful conditions before a buyer places an order.</p><div className="admin-form-grid"><label className="admin-field admin-field--wide">Order instructions<textarea rows={3} maxLength={1000} value={form.data.order_instructions} onChange={(event) => form.setData('order_instructions', event.target.value)} placeholder="Optional notes about ordering, pickup or delivery." />{form.errors.order_instructions && <small className="admin-field-error">{form.errors.order_instructions}</small>}</label><label className="admin-field admin-field--wide">Return policy<textarea rows={3} maxLength={3000} value={form.data.return_policy} onChange={(event) => form.setData('return_policy', event.target.value)} placeholder="Share your shop's return or exchange policy." />{form.errors.return_policy && <small className="admin-field-error">{form.errors.return_policy}</small>}</label></div></div></section>
      <div className="admin-settings-savebar"><span>Changes are saved to <strong>{activeStore.name}</strong>.</span><button className="admin-button admin-button--primary" disabled={form.processing}>{form.processing ? 'Saving…' : 'Save settings'}</button></div>
    </form>

    <section className="admin-panel admin-settings-section" style={{ marginTop: 18 }}>
      <div className="admin-settings-section-icon"><Icon name="shield-check" size={20} /></div>
      <div className="admin-settings-section-body">
        <span className="admin-eyebrow">CAMPUS TRUST BADGE</span>
        <h2>Shop verification</h2>
        <p>
          Current status: <strong style={{ textTransform: 'capitalize' }}>{verification.status}</strong>
          {verification.note ? ` - ${verification.note}` : ''}
        </p>

        {(verification.isExpired || verification.status === 'expired') && (
          <div className="seller-listing-notice is-full" role="alert" style={{ marginTop: 12 }}>
            <span>
              <strong>Verification expired</strong>
              <small>
                Your 1-year verification for {activeStore.name} expired
                {verification.expiresAt
                  ? ` on ${formatDate(verification.expiresAt)}`
                  : ''}
                . Submit a new student email or document verification below to restore your Verified badge.
              </small>
            </span>
          </div>
        )}

        {verification.verified && verification.expiresAt && !verification.isExpired && (
          <p style={{ marginTop: 8, fontSize: 12.5, color: '#55665d' }}>
            Verified until{' '}
            <strong>{formatDate(verification.expiresAt)}</strong>
            {' '}· Verification lasts 1 year and will need to be renewed once it expires.
          </p>
        )}

        {!(verification.eligible ?? verification.billingTier === 'paid') ? (
          <div className="seller-listing-notice is-full" style={{ marginTop: 12 }}>
            <span>
              <strong>Pro plan required for seller verification</strong>
              <small>Upgrade {activeStore.name} to the Pro plan, then verify via your @{studentEmailDomains[0] ?? 'stu.cu.edu.ng'} student email or upload a student ID for admin approval.</small>
            </span>
            <button
              type="button"
              className="admin-button admin-button--primary"
              onClick={() => router.get(`/seller-plan?from=seller-admin&store=${encodeURIComponent(activeStore.slug)}`)}
            >
              Upgrade to Pro
            </button>
          </div>
        ) : (
          <div style={{ marginTop: 12 }}>
            {verification.latestRequest && (
              <p style={{ marginBottom: 12, fontSize: 13 }}>
                Latest request ({verification.latestRequest.method.replace('_', ' ')}):{' '}
                <strong>{verification.latestRequest.status}</strong>
                {verification.latestRequest.reviewNote ? ` - ${verification.latestRequest.reviewNote}` : ''}
              </p>
            )}

            <div className="admin-filter-tabs" style={{ marginBottom: 14 }}>
              <button
                type="button"
                className={verifyMethod === 'student_email' ? 'is-active' : ''}
                onClick={() => setVerifyMethod('student_email')}
              >
                Student email link
              </button>
              <button
                type="button"
                className={verifyMethod === 'document' ? 'is-active' : ''}
                onClick={() => setVerifyMethod('document')}
              >
                Upload student document
              </button>
            </div>

            <form onSubmit={submitVerification} className="admin-form-grid">
              {verifyMethod === 'student_email' ? (
                <label className="admin-field admin-field--wide">
                  Covenant University student email ({studentEmailDomains.map((d) => `@${d}`).join(', ')})
                  <input
                    type="email"
                    value={verificationForm.data.student_email}
                    onChange={(e) => verificationForm.setData('student_email', e.target.value)}
                    placeholder={`yourname@${studentEmailDomains[0] ?? 'stu.cu.edu.ng'}`}
                    required
                  />
                  {verificationForm.errors.student_email && <small className="admin-field-error">{verificationForm.errors.student_email}</small>}
                </label>
              ) : (
                <>
                  <label className="admin-field">
                    Document type
                    <select
                      value={verificationForm.data.document_type}
                      onChange={(e) => verificationForm.setData('document_type', e.target.value)}
                    >
                      {Object.entries(documentTypes).map(([key, label]) => (
                        <option key={key} value={key}>{label}</option>
                      ))}
                    </select>
                  </label>
                  <label className="admin-field">
                    Matric/Reg No. (optional)
                    <input
                      value={verificationForm.data.matric_number}
                      onChange={(e) => verificationForm.setData('matric_number', e.target.value)}
                      placeholder="25XX00000/2X0XXXX"
                    />
                  </label>
                  <label className="admin-field admin-field--wide">
                    Student document (JPG, JPEG, JFIF, PNG, WebP, or PDF, max {maxUploadLabel})
                    <input
                      type="file"
                      accept=".jpg,.jpeg,.jfif,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf"
                      onChange={(e) => {
                        const file = e.target.files?.[0] ?? null;
                        handleVerifyFile('document', file);
                        if (file && validateVerificationFile(file, 'document', maxUploadBytes, maxUploadLabel)) {
                          e.target.value = '';
                        }
                      }}
                      required
                    />
                    {verificationForm.data.document && (
                      <small className="direct-admin-submeta">Selected: {verificationForm.data.document.name} ({formatFileSize(verificationForm.data.document.size)})</small>
                    )}
                    {verificationForm.errors.document && <small className="admin-field-error" role="alert">{verificationForm.errors.document}</small>}
                  </label>
                  <label className="admin-field admin-field--wide">
                    Selfie holding document (optional, JPG, PNG, or WebP, max {maxUploadLabel})
                    <input
                      type="file"
                      accept=".jpg,.jpeg,.jfif,.png,.webp,image/jpeg,image/png,image/webp"
                      onChange={(e) => {
                        const file = e.target.files?.[0] ?? null;
                        handleVerifyFile('selfie', file);
                        if (file && validateVerificationFile(file, 'selfie', maxUploadBytes, maxUploadLabel)) {
                          e.target.value = '';
                        }
                      }}
                    />
                    {verificationForm.data.selfie && (
                      <small className="direct-admin-submeta">Selected: {verificationForm.data.selfie.name} ({formatFileSize(verificationForm.data.selfie.size)})</small>
                    )}
                    {verificationForm.errors.selfie && <small className="admin-field-error" role="alert">{verificationForm.errors.selfie}</small>}
                  </label>
                </>
              )}
              {(clientVerifyError || firstVerificationError(verificationForm.errors)) && (
                <div className="admin-flash is-error admin-field--wide" role="alert">
                  {clientVerifyError || firstVerificationError(verificationForm.errors)}
                </div>
              )}
              <div className="admin-form-actions admin-field--wide">
                <button type="submit" className="admin-button admin-button--primary" disabled={verificationForm.processing}>
                  {verificationForm.processing
                    ? 'Submitting…'
                    : verifyMethod === 'student_email'
                      ? 'Send verification link'
                      : 'Submit for admin verification'}
                </button>
              </div>
            </form>
          </div>
        )}
      </div>
    </section>

    <section className="admin-panel admin-settings-section" style={{ marginTop: 18, borderColor: '#fecaca' }}>
      <div className="admin-settings-section-icon" style={{ background: '#fef2f2', color: '#b91c1c' }}>
        <Icon name="trash" size={20} />
      </div>
      <div className="admin-settings-section-body">
        <span className="admin-eyebrow" style={{ color: '#b91c1c' }}>DANGER ZONE</span>
        <h2>Delete this shop</h2>
        <p>
          Permanently remove the <strong>{activeStore.name}</strong> storefront, pages, design, and coupons.{' '}
          <strong>
            {deleteStore.productCount > 0
              ? `Your ${deleteStore.productCount} ${deleteStore.productCount === 1 ? 'listing will NOT be deleted' : 'listings will NOT be deleted'}`
              : 'Any listings will NOT be deleted'}
          </strong>{' '}
          - they stay live as standalone items under Direct Selling (with product reviews and order history kept intact) and automatically move back if you open a new shop later.
        </p>

        {!deleteStore.canDelete ? (
          <p style={{ marginTop: 10, fontSize: 12.5, color: '#64748b' }}>
            {deleteStore.isDemo
              ? 'Demo shops can only be deleted by a platform administrator.'
              : 'Only the shop owner can delete this shop.'}
          </p>
        ) : deleteBlockers.length > 0 ? (
          <div className="admin-flash is-error" role="alert" style={{ marginTop: 12 }}>
            Resolve {deleteBlockers.join(', ')} before deleting this shop.
          </div>
        ) : !confirmingDelete ? (
          <div className="admin-form-actions" style={{ marginTop: 14 }}>
            <button
              type="button"
              className="admin-button"
              style={{ background: '#fff', border: '1px solid #fca5a5', color: '#b91c1c' }}
              onClick={() => {
                deleteForm.clearErrors();
                deleteForm.setData('confirm_slug', '');
                setConfirmingDelete(true);
              }}
            >
              Delete shop
            </button>
          </div>
        ) : (
          <form onSubmit={submitDeleteStore} className="admin-form-grid" style={{ marginTop: 14 }}>
            <label className="admin-field admin-field--wide">
              Type <strong>{activeStore.slug}</strong> to confirm deleting this shop
              <input
                value={deleteForm.data.confirm_slug}
                onChange={(event) => deleteForm.setData('confirm_slug', event.target.value)}
                placeholder={activeStore.slug}
                autoComplete="off"
                required
              />
              {deleteForm.errors.confirm_slug && (
                <small className="admin-field-error" role="alert">{deleteForm.errors.confirm_slug}</small>
              )}
            </label>
            <div className="admin-form-actions admin-field--wide" style={{ gap: 10 }}>
              <button
                type="submit"
                className="admin-button"
                style={{ background: '#b91c1c', border: '1px solid #b91c1c', color: '#fff' }}
                disabled={deleteForm.processing || deleteForm.data.confirm_slug.trim().toLowerCase() !== activeStore.slug.toLowerCase()}
              >
                {deleteForm.processing ? 'Deleting…' : 'Permanently delete shop'}
              </button>
              <button
                type="button"
                className="admin-button"
                onClick={() => {
                  setConfirmingDelete(false);
                  deleteForm.reset();
                  deleteForm.clearErrors();
                }}
                disabled={deleteForm.processing}
              >
                Cancel
              </button>
            </div>
          </form>
        )}
      </div>
    </section>
  </AdminLayout>;
}
