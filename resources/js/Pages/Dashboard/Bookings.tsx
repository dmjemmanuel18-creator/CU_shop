import { Link, router } from '@inertiajs/react';
import AdminLayout, { type ActiveAdminStore, type AdminStore } from '../../Components/AdminLayout';

type BookingRow = {
  id: number;
  productName: string;
  durationMinutes: number | null;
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
  activeStore: ActiveAdminStore;
  stores: AdminStore[];
  statusFilter: string;
  bookings: {
    data: BookingRow[];
    links: { url: string | null; label: string; active: boolean }[];
    last_page: number;
  };
};

export default function Bookings({ activeStore, stores, bookings, statusFilter }: Props) {
  const slug = encodeURIComponent(activeStore.slug);

  function updateStatus(bookingId: number, status: string) {
    const sellerNote = window.prompt(`Optional note to buyer (${status}):`, '') ?? undefined;
    router.patch(`/seller-admin/stores/${slug}/bookings/${bookingId}`, {
      status,
      seller_note: sellerNote || undefined,
    });
  }

  return (
    <AdminLayout title="Service bookings" active="bookings" stores={stores} activeStore={activeStore}>
      <section className="admin-panel">
        <div className="admin-list-toolbar">
          <div className="admin-filter-tabs">
            {['all', 'requested', 'confirmed', 'rescheduled', 'completed', 'cancelled'].map((s) => (
              <button
                key={s}
                type="button"
                className={statusFilter === s ? 'is-active' : ''}
                onClick={() => router.get('/seller-admin/bookings', { store: activeStore.slug, status: s }, { preserveState: true, replace: true })}
              >
                {s}
              </button>
            ))}
          </div>
        </div>

        {bookings.data.length === 0 ? (
          <div className="admin-empty-state">
            <h3>No service bookings yet</h3>
            <p>Mark a listing as a Bookable Service in Products so buyers can reserve date and time slots.</p>
          </div>
        ) : (
          <div className="admin-table-wrap">
            <table className="admin-table">
              <caption className="sr-only">Store service bookings</caption>
              <thead>
                <tr>
                  <th scope="col">Service</th>
                  <th scope="col">Buyer</th>
                  <th scope="col">Schedule</th>
                  <th scope="col">Details</th>
                  <th scope="col">Status</th>
                  <th scope="col" className="is-right">Update</th>
                </tr>
              </thead>
              <tbody>
                {bookings.data.map((booking) => (
                  <tr key={booking.id}>
                    <td>
                      <strong>{booking.productName}</strong>
                      <small>{booking.durationMinutes ? `${booking.durationMinutes} mins` : 'Service'}</small>
                    </td>
                    <td>
                      <strong>{booking.buyerName}</strong>
                      <small>{booking.buyerPhone}</small>
                    </td>
                    <td>
                      <strong>{booking.scheduledDate ?? '-'}</strong>
                      <small>{booking.timeSlot}</small>
                    </td>
                    <td>
                      <small>{booking.locationNote || '-'}</small>
                      {booking.customRequirements && <small style={{ display: 'block' }}>{booking.customRequirements}</small>}
                    </td>
                    <td><span className={`admin-tag admin-tag--${booking.status}`}>{booking.status}</span></td>
                    <td className="is-right">
                      <div className="platform-inline-actions" style={{ justifyContent: 'flex-end' }}>
                        {booking.status === 'requested' && (
                          <button type="button" className="admin-button admin-button--primary" aria-label={`Confirm booking #${booking.id} for ${booking.buyerName}`} onClick={() => updateStatus(booking.id, 'confirmed')}>Confirm</button>
                        )}
                        {['requested', 'confirmed', 'rescheduled'].includes(booking.status) && (
                          <button type="button" className="admin-button admin-button--outline" aria-label={`Complete booking #${booking.id} for ${booking.buyerName}`} onClick={() => updateStatus(booking.id, 'completed')}>Complete</button>
                        )}
                        {['requested', 'confirmed'].includes(booking.status) && (
                          <button type="button" className="admin-button admin-button--outline" aria-label={`Cancel booking #${booking.id} for ${booking.buyerName}`} onClick={() => updateStatus(booking.id, 'cancelled')}>Cancel</button>
                        )}
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}

        {bookings.last_page > 1 && (
          <nav className="admin-pagination" aria-label="Booking pages">
            {bookings.links.map((link, idx) => (
              <Link key={idx} href={link.url ?? '#'} aria-current={link.active ? 'page' : undefined} className={`${link.active ? 'is-active' : ''}${link.url ? '' : ' is-disabled'}`}>
                {link.label.replace('&laquo;', '‹').replace('&raquo;', '›')}
              </Link>
            ))}
          </nav>
        )}
      </section>
    </AdminLayout>
  );
}
