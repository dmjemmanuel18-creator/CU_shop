import { useState } from 'react';
import type { FormEvent } from 'react';
import { router, useForm } from '@inertiajs/react';
import { PRODUCT_IMAGE_ACCEPT } from '../../lib/imageUpload';
import AccessibleDialog from '../../Components/AccessibleDialog';
import PlatformAdminLayout, { type AdminBadges } from '../../Components/PlatformAdminLayout';
import PaginationControls from '../../Components/PaginationControls';
import type { PaginatedData } from '../../types';

type ArtworkRow = {
  id: number;
  category: string;
  imagePath: string;
  imageUrl: string;
};

type Props = {
  badges: AdminBadges;
  artworks: PaginatedData<ArtworkRow>;
  search: string;
  defaultCategories: string[];
};

export default function Categories({ badges, artworks, search, defaultCategories }: Props) {
  const [query, setQuery] = useState(search);
  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<ArtworkRow | null>(null);

  const form = useForm({
    category: defaultCategories[0] ?? '',
    image_path: '',
    image: null as File | null,
  });

  function openCreate() {
    setEditing(null);
    form.clearErrors();
    form.setData({ category: '', image_path: '', image: null });
    setModalOpen(true);
  }

  function openEdit(art: ArtworkRow) {
    setEditing(art);
    form.clearErrors();
    form.setData({ category: art.category, image_path: art.imagePath, image: null });
    setModalOpen(true);
  }

  function submitForm(e: FormEvent) {
    e.preventDefault();
    const url = editing ? `/admin/categories/${editing.id}` : '/admin/categories';
    const options = {
      forceFormData: true,
      preserveScroll: true,
      onSuccess: () => { setModalOpen(false); setEditing(null); form.reset(); },
      onFinish: () => form.transform((d) => d),
    };
    if (editing) {
      form.transform((d) => ({ ...d, _method: 'put' }));
      form.post(url, options);
    } else {
      form.post(url, options);
    }
  }

  return (
    <PlatformAdminLayout title="Categories & artwork" active="categories" badges={badges}>
      <section className="admin-panel">
        <div className="admin-section-heading">
          <div><span className="admin-eyebrow">MARKETPLACE CATEGORIES</span><h2>Category artwork ({artworks.total})</h2></div>
          <button type="button" className="admin-button admin-button--primary" onClick={openCreate}>+ Add category artwork</button>
        </div>

        <div className="admin-list-toolbar" style={{ marginBottom: 14 }}>
          <form
            className="admin-search-field"
            onSubmit={(e) => {
              e.preventDefault();
              router.get('/admin/categories', { q: query || undefined }, { preserveState: true, preserveScroll: true });
            }}
          >
            <input value={query} onChange={(e) => setQuery(e.target.value)} placeholder="Search category or image path" />
          </form>
        </div>

        <div className="admin-table-wrap">
          <table className="admin-table">
            <caption className="sr-only">Marketplace category artworks</caption>
            <thead>
              <tr><th scope="col">Category</th><th scope="col">Artwork path</th><th scope="col" className="is-right">Actions</th></tr>
            </thead>
            <tbody>
              {artworks.data.map((art) => (
                <tr key={art.id}>
                  <td><strong>{art.category}</strong></td>
                  <td><small>{art.imagePath}</small></td>
                  <td className="is-right">
                    <div className="platform-inline-actions" style={{ justifyContent: 'flex-end' }}>
                      <button type="button" className="admin-button admin-button--outline" aria-label={`Edit category ${art.category}`} onClick={() => openEdit(art)}>Edit</button>
                      <button type="button" className="admin-button admin-button--outline" aria-label={`Delete category ${art.category}`} onClick={() => { if (window.confirm(`Delete category artwork "${art.category}"?`)) router.delete(`/admin/categories/${art.id}`, { preserveScroll: true }); }}>Delete</button>
                    </div>
                  </td>
                </tr>
              ))}
              {artworks.data.length === 0 && (
                <tr><td colSpan={3} className="text-center py-6 text-slate-500">No categories match your search.</td></tr>
              )}
            </tbody>
          </table>
        </div>
        <PaginationControls pagination={artworks} label="categories" />
      </section>

      <AccessibleDialog open={modalOpen} onClose={() => setModalOpen(false)} ariaLabel={editing ? 'Edit category artwork' : 'Add category artwork'}>
            <div className="admin-dialog-heading">
              <div><span className="admin-eyebrow">CATEGORY CRUD</span><h2>{editing ? `Edit ${editing.category}` : 'Add category artwork'}</h2></div>
              <button type="button" className="admin-dialog-close" onClick={() => setModalOpen(false)} aria-label="Close">×</button>
            </div>
            <form onSubmit={submitForm} className="admin-form-grid">
              <label className="admin-field admin-field--wide">Category name<input value={form.data.category} onChange={(e) => form.setData('category', e.target.value)} required placeholder="e.g. Tech & Gadgets" />{form.errors.category && <small className="admin-field-error">{form.errors.category}</small>}</label>
              <label className="admin-field admin-field--wide">Upload image<input type="file" accept={PRODUCT_IMAGE_ACCEPT} onChange={(e) => form.setData('image', e.target.files?.[0] ?? null)} /></label>
              <label className="admin-field admin-field--wide">Or image path / URL<input value={form.data.image_path} onChange={(e) => form.setData('image_path', e.target.value)} placeholder="/images/categories/tech.jpg" />{form.errors.image_path && <small className="admin-field-error">{form.errors.image_path}</small>}</label>
              <div className="admin-form-actions admin-field--wide">
                <button type="button" className="admin-button admin-button--outline" onClick={() => setModalOpen(false)}>Cancel</button>
                <button type="submit" className="admin-button admin-button--primary" disabled={form.processing}>Save artwork</button>
              </div>
            </form>
      </AccessibleDialog>
    </PlatformAdminLayout>
  );
}
