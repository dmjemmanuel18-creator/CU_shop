import { Head, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import type { CSSProperties, FormEvent } from 'react';
import Icon from '../../Components/Icon';
import StyleInfoTip from '../../Components/StyleInfoTip';
import AdminLayout, { type ActiveAdminStore, type AdminStore } from '../../Components/AdminLayout';
import { prepareProductImage, PRODUCT_IMAGE_ACCEPT } from '../../lib/imageUpload';
import {
  buildGoogleFontsUrl,
  resolveFontStack,
  type CuratedGoogleFont,
  type FontPairing,
  type StarterColorPreset,
} from '../../lib/storeThemeCatalog';

type Props = {
  activeStore: ActiveAdminStore;
  stores: AdminStore[];
  colorPresets?: StarterColorPreset[];
  googleFonts?: CuratedGoogleFont[];
  fontPairings?: FontPairing[];
  design: {
    accentColor: string;
    colorPreset?: string | null;
    headingFont?: string;
    bodyFont?: string;
    backgroundColor?: string;
    surfaceColor?: string;
    textColor?: string;
    mutedTextColor?: string;
    borderColor?: string;
    logoUrl: string | null;
  };
};

export default function FreeDesign({
  activeStore,
  stores,
  colorPresets = [],
  googleFonts = [],
  fontPairings = [],
  design,
}: Props) {
  const [logoPreview, setLogoPreview] = useState<string | null>(null);

  const form = useForm<{
    accent_color: string;
    color_preset: string;
    heading_font: string;
    body_font: string;
    logo: File | null;
  }>({
    accent_color: design.accentColor || '#059669',
    color_preset: design.colorPreset || 'campus_emerald',
    heading_font: design.headingFont || 'Manrope',
    body_font: design.bodyFont || 'DM Sans',
    logo: null,
  });

  useEffect(() => {
    return () => {
      if (logoPreview) URL.revokeObjectURL(logoPreview);
    };
  }, [logoPreview]);

  const activePreset = colorPresets.find((p) => p.key === form.data.color_preset) ?? null;
  const previewPalette = activePreset ?? {
    background_color: design.backgroundColor || '#F8FAFC',
    surface_color: design.surfaceColor || '#FFFFFF',
    text_color: design.textColor || '#0F172A',
    muted_text_color: design.mutedTextColor || '#64748B',
    border_color: design.borderColor || '#E2E8F0',
  };

  const dynamicFontUrl = buildGoogleFontsUrl([form.data.heading_font, form.data.body_font], googleFonts);
  const headingStack = resolveFontStack(form.data.heading_font, "'Manrope', sans-serif", googleFonts);
  const bodyStack = resolveFontStack(form.data.body_font, "'DM Sans', sans-serif", googleFonts);

  const applyStarterPreset = (preset: StarterColorPreset) => {
    form.setData((prev) => ({
      ...prev,
      color_preset: preset.key,
      accent_color: preset.accent_color,
    }));
  };

  const applyFontPairing = (pairing: FontPairing) => {
    form.setData((prev) => ({
      ...prev,
      heading_font: pairing.headingFont,
      body_font: pairing.bodyFont,
    }));
  };

  const onLogoChange = async (file: File | null, input?: HTMLInputElement | null) => {
    form.clearErrors('logo');
    if (logoPreview) URL.revokeObjectURL(logoPreview);
    if (!file) {
      setLogoPreview(null);
      form.setData('logo', null);
      return;
    }

    const prepared = await prepareProductImage(file, 2 * 1024 * 1024);
    if (!prepared.file) {
      setLogoPreview(null);
      form.setData('logo', null);
      form.setError('logo', prepared.error || 'Could not process this logo image.');
      if (input) input.value = '';
      return;
    }

    setLogoPreview(URL.createObjectURL(prepared.file));
    form.setData('logo', prepared.file);
  };

  const submit = (event: FormEvent) => {
    event.preventDefault();
    form.post(`/seller-admin/stores/${encodeURIComponent(activeStore.slug)}/design`, {
      forceFormData: true,
      preserveScroll: true,
    });
  };

  const previewCssVars = {
    '--shopfront-accent': form.data.accent_color,
    '--shopfront-background': previewPalette.background_color,
    '--shopfront-surface': previewPalette.surface_color,
    '--shopfront-text': previewPalette.text_color,
    '--shopfront-muted': previewPalette.muted_text_color,
    '--shopfront-border': previewPalette.border_color,
    fontFamily: bodyStack,
  } as CSSProperties;

  return (
    <AdminLayout title="Store appearance" active="design" stores={stores} activeStore={activeStore}>
      {dynamicFontUrl && (
        <Head>
          <link rel="stylesheet" href={dynamicFontUrl} />
        </Head>
      )}
      <div className="free-design-studio">
        <form className="free-design-main" onSubmit={submit}>
          <section className="admin-panel free-design-panel">
            <div className="free-design-heading">
              <span className="admin-settings-section-icon"><Icon name="store" size={20} /></span>
              <div>
                <span className="admin-eyebrow">BASIC PLAN APPEARANCE</span>
                <h2>Starter themes, fonts &amp; brand mark</h2>
                <p>Choose a curated color palette, customize your accent highlight, pair Google Fonts for your headings and body copy, and upload your shop logo.</p>
              </div>
            </div>

            {colorPresets.length > 0 && (
              <div className="free-design-section">
                <div className="free-design-section-head">
                  <h3>Color palettes</h3>
                  <span>Click any palette to recolor your shop</span>
                </div>
                <div className="free-design-preset-grid">
                  {colorPresets.map((preset) => {
                    const isSelected = form.data.color_preset === preset.key;
                    return (
                      <button
                        key={preset.key}
                        type="button"
                        className={`free-design-preset-card${isSelected ? ' is-selected' : ''}`}
                        aria-pressed={isSelected}
                        onClick={() => applyStarterPreset(preset)}
                      >
                        <div className="free-design-preset-swatches" aria-hidden="true">
                          <span style={{ background: preset.background_color, borderColor: preset.border_color }} />
                          <span style={{ background: preset.surface_color, borderColor: preset.border_color }} />
                          <span style={{ background: preset.accent_color }} />
                          <span style={{ background: preset.text_color }} />
                        </div>
                        <div className="free-design-preset-meta">
                          <strong>{preset.label}</strong>
                          <small>{preset.description}</small>
                        </div>
                      </button>
                    );
                  })}
                </div>
                {form.errors.color_preset && <small className="admin-field-error">{form.errors.color_preset}</small>}
              </div>
            )}

            <div className="free-design-section">
              <label className="admin-field">
                <span className="shop-editor-label-row">
                  Accent highlight color
                  <StyleInfoTip label="Accent color" text="Primary highlight color used for buttons, links, active states, and badges across your shop." />
                </span>
                <span className="free-design-color-control">
                  <input
                    type="color"
                    value={form.data.accent_color}
                    onChange={(event) => form.setData('accent_color', event.target.value)}
                  />
                  <span>{form.data.accent_color.toUpperCase()}</span>
                  {activePreset && form.data.accent_color.toUpperCase() !== activePreset.accent_color.toUpperCase() && (
                    <button
                      type="button"
                      className="free-design-reset-inline"
                      onClick={() => form.setData('accent_color', activePreset.accent_color)}
                    >
                      Reset to preset accent
                    </button>
                  )}
                </span>
                {form.errors.accent_color && <small className="admin-field-error">{form.errors.accent_color}</small>}
              </label>
            </div>

            {googleFonts.length > 0 && (
              <div className="free-design-section">
                <div className="free-design-section-head">
                  <h3>Google Fonts &amp; typography pairings</h3>
                  <span>Loaded dynamically on your live shop</span>
                </div>

                {fontPairings.length > 0 && (
                  <div className="free-design-pairings-grid">
                    {fontPairings.map((pairing) => {
                      const active = form.data.heading_font === pairing.headingFont && form.data.body_font === pairing.bodyFont;
                      return (
                        <button
                          key={pairing.key}
                          type="button"
                          className={`free-design-pairing-pill${active ? ' is-selected' : ''}`}
                          aria-pressed={active}
                          onClick={() => applyFontPairing(pairing)}
                        >
                          <strong>{pairing.label}</strong>
                          <small>{pairing.headingFont} + {pairing.bodyFont} · {pairing.vibe}</small>
                        </button>
                      );
                    })}
                  </div>
                )}

                <div className="admin-form-grid free-design-font-selects">
                  <label className="admin-field">
                    <span>Heading font</span>
                    <select
                      value={form.data.heading_font}
                      onChange={(event) => form.setData('heading_font', event.target.value)}
                    >
                      {googleFonts.map((font) => (
                        <option key={font.name} value={font.name}>
                          {font.name} ({font.category})
                        </option>
                      ))}
                    </select>
                    {form.errors.heading_font && <small className="admin-field-error">{form.errors.heading_font}</small>}
                  </label>

                  <label className="admin-field">
                    <span>Body copy font</span>
                    <select
                      value={form.data.body_font}
                      onChange={(event) => form.setData('body_font', event.target.value)}
                    >
                      {googleFonts.map((font) => (
                        <option key={font.name} value={font.name}>
                          {font.name} ({font.category})
                        </option>
                      ))}
                    </select>
                    {form.errors.body_font && <small className="admin-field-error">{form.errors.body_font}</small>}
                  </label>
                </div>
              </div>
            )}

            <div className="free-design-section">
              <label className="admin-field">
                <span>Shop logo</span>
                <span className="admin-file-upload">
                  <Icon name="plus" size={17} />
                  <span>{form.data.logo?.name || 'Choose a logo image (PNG, JPG or WebP)'}</span>
                  <input
                    type="file"
                    accept={PRODUCT_IMAGE_ACCEPT}
                    onChange={(event) => void onLogoChange(event.target.files?.[0] ?? null, event.currentTarget)}
                  />
                </span>
                {form.errors.logo && <small className="admin-field-error">{form.errors.logo}</small>}
              </label>
              {(logoPreview || design.logoUrl) && (
                <img
                  className="free-design-logo-preview"
                  src={logoPreview || design.logoUrl || ''}
                  alt="Current shop logo"
                />
              )}
            </div>

            <div className="free-design-pro-upsell">
              <div>
                <strong>Want full drag-and-drop website design?</strong>
                <p>Upgrade to Shop Pro to unlock the Visual Website Builder: custom sections, multi-column grids, tabs &amp; FAQs, reusable Media Library, responsive breakpoints, and revision history.</p>
              </div>
              <a
                className="admin-button admin-button--outline"
                href={`/seller-plan?from=seller-admin&store=${encodeURIComponent(activeStore.slug)}`}
              >
                Explore Shop Pro
              </a>
            </div>

            <div className="free-design-actions">
              <a
                className="admin-button admin-button--outline"
                href={`/${encodeURIComponent(activeStore.slug)}`}
                target="_blank"
                rel="noreferrer"
              >
                View live shop
              </a>
              <button type="submit" className="admin-button admin-button--primary" disabled={form.processing}>
                {form.processing ? 'Saving...' : 'Save appearance'}
              </button>
            </div>
          </section>
        </form>

        <aside className="admin-design-preview-wrap free-design-live-card">
          <div className="admin-preview-label">
            <span className="admin-eyebrow">LIVE THEME PREVIEW</span>
            <span>{activePreset ? activePreset.label : 'Custom'}</span>
          </div>
          <div className="admin-store-preview" style={previewCssVars}>
            <div className="admin-store-preview-banner" />
            <div className="admin-store-preview-content">
              <div className="admin-store-preview-logo">
                {(logoPreview || design.logoUrl) ? (
                  <img src={logoPreview || design.logoUrl || ''} alt="" />
                ) : (
                  <span>{activeStore.name.slice(0, 1).toUpperCase()}</span>
                )}
              </div>
              <h3 style={{ fontFamily: headingStack, fontSize: '19px', letterSpacing: '-0.03em' }}>
                {activeStore.name}
              </h3>
              <p style={{ fontFamily: bodyStack }}>
                Previewing {form.data.heading_font} headings with {form.data.body_font} body copy on your campus storefront.
              </p>
              <div className="free-design-preview-sample-card">
                <div>
                  <strong style={{ fontFamily: headingStack }}>Campus Favourite</strong>
                  <span>₦6,500 · In stock</span>
                </div>
                <span className="free-design-preview-cta">Add to cart</span>
              </div>
            </div>
          </div>
        </aside>
      </div>
    </AdminLayout>
  );
}
