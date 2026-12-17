import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Icon from '../../Components/Icon';
import StyleInfoTip from '../../Components/StyleInfoTip';
import AdminLayout, { type ActiveAdminStore, type AdminStore } from '../../Components/AdminLayout';

type Props = {
  activeStore: ActiveAdminStore;
  stores: AdminStore[];
  design: { accentColor: string; logoUrl: string | null };
};

export default function FreeDesign({ activeStore, stores, design }: Props) {
  const form = useForm<{ accent_color: string; logo: File | null }>({
    accent_color: design.accentColor,
    logo: null,
  });

  const submit = (event: FormEvent) => {
    event.preventDefault();
    form.post(`/seller-admin/stores/${encodeURIComponent(activeStore.slug)}/design`, {
      forceFormData: true,
    });
  };

  return <AdminLayout title="Store appearance" active="design" stores={stores} activeStore={activeStore}>
    <div className="free-design-page">
      <section className="admin-panel free-design-panel">
        <div className="free-design-heading"><span className="admin-settings-section-icon"><Icon name="store" size={20} /></span><div><span className="admin-eyebrow">BASIC PLAN</span><h2>Make your shop recognizable</h2><p>Basic shops use the clean campus storefront. Choose an accent color and upload your shop logo.</p></div></div>
        <form className="free-design-form" onSubmit={submit}>
          <label className="admin-field"><span className="shop-editor-label-row">Accent color <StyleInfoTip label="Accent color" text="Primary highlight color used for buttons, links, active states, and badges across your shop." /></span><span className="free-design-color-control"><input type="color" value={form.data.accent_color} onChange={(event) => form.setData('accent_color', event.target.value)} /><span>{form.data.accent_color.toUpperCase()}</span></span>{form.errors.accent_color && <small className="admin-field-error">{form.errors.accent_color}</small>}</label>
          <label className="admin-field">Shop logo<span className="admin-file-upload"><Icon name="plus" size={17} /><span>{form.data.logo?.name || 'Choose a logo image'}</span><input type="file" accept="image/png,image/jpeg,image/webp" onChange={(event) => form.setData('logo', event.target.files?.[0] ?? null)} /></span>{form.errors.logo && <small className="admin-field-error">{form.errors.logo}</small>}</label>
          {design.logoUrl && !form.data.logo && <img className="free-design-logo-preview" src={design.logoUrl} alt="Current shop logo" />}
          <div className="free-design-actions"><a className="admin-button admin-button--outline" href={`/seller-plan?from=seller-admin&store=${encodeURIComponent(activeStore.slug)}`}>Explore Pro editor</a><button type="submit" className="admin-button admin-button--primary" disabled={form.processing}>{form.processing ? 'Saving…' : 'Save appearance'}</button></div>
        </form>
      </section>
    </div>
  </AdminLayout>;
}
