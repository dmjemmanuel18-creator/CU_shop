import { useState } from 'react';
import type { FormEvent } from 'react';
import { router, useForm } from '@inertiajs/react';
import AccessibleDialog from '../../Components/AccessibleDialog';
import PlatformAdminLayout, { type AdminBadges } from '../../Components/PlatformAdminLayout';
import PaginationControls from '../../Components/PaginationControls';
import type { PaginatedData } from '../../types';

type BookingRow = {
  id: number;
  storeId: number;
  productId: number;
  storeName: string;
  productName: string;
  buyerName: string;
  buyerPhone: string;
  buyerEmail: string | null;
  scheduledDate: string | null;
  timeSlot: string;
  locationNote: string | null;
  customRequirements: string | null;
  status: string;
  sellerNote: string | null;
};

type Props = {
  badges: AdminBadges;
  search: string;
  statusFilter: string;
  serviceProducts: { id: number; storeId: number; name: string; storeName: string }[];
  bookings: PaginatedData<BookingRow>;
};

export default function Bookings({ badges, bookings, search, statusFilter, serviceProducts }: Props) {
  const [query, setQuery] = useState(search);
  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<BookingRow | null>(null);

  const form = useForm({
    product_id: serviceProducts[0]?.id ? String(serviceProducts[0].id) : '',
    buyer_name: '',
    buyer_phone: '',
    buyer_email: '',
    scheduled_date: '',
    time_slot: '10:00 AM',
    location_note: '',
    custom_requirements: '',
    status: 'requested',
    seller_note: '',
  });

  function filter(status: string, nextQuery = query) {
    router.get('/admin/bookings', { status, q: nextQuery || undefined }, { preserveState: true, replace: true });
  }

  function openCreate() {
    setEditing(null);
    form.clearErrors();
    form.setData({
      product_id: serviceProducts[0]?.id ? String(serviceProducts[0].id) : '',
      buyer_name: '',
      buyer_phone: '',
      buyer_email: '',
      scheduled_date: '',
      time_slot: '10:00 AM',
      location_note: '',
      custom_requirements: '',
      status: 'confirmed',
      seller_note: '',
    });
    setModalOpen(true);
  }

  function openEdit(b: BookingRow) {
    setEditing(b);
    form.clearErrors();
    form.setData({
      product_id: String(b.productId),
      buyer_name: b.buyerName,
      buyer_phone: b.buyerPhone,
      buyer_email: b.buyerEmail ?? '',
      scheduled_date: b.scheduledDate ?? '',
      time_slot: b.timeSlot,
      location_note: b.locationNote ?? '',
      custom_requirements: b.customRequirements ?? '',
      status: b.status,
      seller_note: b.sellerNote ?? '',
    });
    setModalOpen(true);
  }

  function submitForm(e: FormEvent) {
    e.preventDefault();
    if (editing) {
      form.put(`/admin/bookings/${editing.id}`, {
        preserveScroll: true,
        onSuccess: () => { setModalOpen(false); setEditing(null); },
      });
    } else {
      form.post('/admin/bookings', {
        preserveScroll: true,
        onSuccess: () => setModalOpen(false),
      });
    }
  }

  return (
    <PlatformAdminLayout title="Service bookings" active="bookings" badges={badges}>
      <section className="admin-panel">
        <div className="admin-list-toolbar">
          <div className="admin-filter-tabs">
            {['all', 'requested', 'confirmed', 'completed', 'cancelled'].map((s) => (
              <button key={s} type="button" className={statusFilter === s ? 'is-active' : ''} onClick={() => filter(s)}>{s}</button>
            ))}
          </div>
          <div className="platform-inline-actions">
            <form className="admin-search-field" onSubmit={(e) => { e.preventDefault(); filter(statusFilter, query); }}>
              <input value={query} onChange={(e) => setQuery(e.target.value)} placeholder="Search buyer, service, or shop" />
            </form>
            <button type="button" className="admin-button admin-button--primary" onClick={openCreate}>+ Create booking</button>
          </div>
        </div>

        <div className="admin-table-wrap">
          <table className="admin-table">
            <caption className="sr-only">Campus service bookings</caption>
            <thead>
              <tr><th scope="col">Service / Shop</th><th scope="col">Buyer</th><th scope="col">Slot</th><th scope="col">Status</th><th scope="col" className="is-right">Actions</th></tr>
            </thead>
            <tbody>
              {bookings.data.map((b) => (
                <tr key={b.id}>
                  <td><strong>{b.productName}</strong><small>{b.storeName}</small></td>
                  <td><strong>{b.buyerName}</strong><small>{b.buyerPhone}</small></td>
                  <td><strong>{b.scheduledDate} · {b.timeSlot}</strong><small>{b.locationNote || '—'}</small></td>
                  <td><span className="admin-tag">{b.status}</span></td>
                  <td className="is-right">
                    <div className="platform-inline-actions" style={{ justifyContent: 'flex-end' }}>
                      <button type="button" className="admin-button admin-button--outline" aria-label={`Edit booking #${b.id} for ${b.productName}`} onClick={() => openEdit(b)}>Edit</button>
                      <button type="button" className="admin-button admin-button--outline" aria-label={`Delete booking #${b.id} for ${b.productName}`} onClick={() => { if (window.confirm(`Delete booking #${b.id}?`)) router.delete(`/admin/bookings/${b.id}`, { preserveScroll: true }); }}>Delete</button>
                    </div>
                  </td>
                </tr>
              ))}
              {bookings.data.length === 0 && (
                <tr>
                  <td colSpan={5} className="text-center py-8 text-slate-500">
                    {search || statusFilter !== 'all'
                      ? 'No service bookings match the current filter.'
                      : 'No service bookings have been placed yet. Click "+ Create booking" to add one.'}
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>

        <PaginationControls pagination={bookings} label="bookings" />
      </section>

      <AccessibleDialog open={modalOpen} onClose={() => setModalOpen(false)} ariaLabel={editing ? 'Edit booking' : 'Create booking'}>
            <div className="admin-dialog-heading">
              <div><span className="admin-eyebrow">BOOKING CRUD</span><h2>{editing ? `Edit booking #${editing.id}` : 'Create service booking'}</h2></div>
              <button type="button" className="admin-dialog-close" onClick={() => setModalOpen(false)} aria-label="Close">×</button>
            </div>
            <form onSubmit={submitForm} className="admin-form-grid">
              {!editing && (
                <label className="admin-field admin-field--wide">Service / Product<select value={form.data.product_id} onChange={(e) => form.setData('product_id', e.target.value)} required>{serviceProducts.map((p) => <option key={p.id} value={p.id}>{p.name} ({p.storeName})</option>)}</select></label>
              )}
              <label className="admin-field">Buyer name<input value={form.data.buyer_name} onChange={(e) => form.setData('buyer_name', e.target.value)} required /></label>
              <label className="admin-field">Buyer phone<input value={form.data.buyer_phone} onChange={(e) => form.setData('buyer_phone', e.target.value)} required /></label>
              <label className="admin-field">Date<input type="date" value={form.data.scheduled_date} onChange={(e) => form.setData('scheduled_date', e.target.value)} required /></label>
              <label className="admin-field">Time slot<input value={form.data.time_slot} onChange={(e) => form.setData('time_slot', e.target.value)} required /></label>
              <label className="admin-field">Location note<input value={form.data.location_note} onChange={(e) => form.setData('location_note', e.target.value)} /></label>
              <label className="admin-field">Status<select value={form.data.status} onChange={(e) => form.setData('status', e.target.value)}>{['requested', 'confirmed', 'completed', 'cancelled'].map((s) => <option key={s} value={s}>{s}</option>)}</select></label>
              <label className="admin-field admin-field--wide">Seller note<textarea rows={2} value={form.data.seller_note} onChange={(e) => form.setData('seller_note', e.target.value)} /></label>
              <div className="admin-form-actions admin-field--wide">
                <button type="button" className="admin-button admin-button--outline" onClick={() => setModalOpen(false)}>Cancel</button>
                <button type="submit" className="admin-button admin-button--primary" disabled={form.processing}>Save booking</button>
              </div>
            </form>
      </AccessibleDialog>
    </PlatformAdminLayout>
  );
}
