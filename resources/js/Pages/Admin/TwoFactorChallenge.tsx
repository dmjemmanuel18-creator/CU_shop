import { useForm, router } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Icon from '../../Components/Icon';
import SiteLayout from '../../Components/SiteLayout';

type Props = {
  email: string;
};

export default function TwoFactorChallenge({ email }: Props) {
  const form = useForm({ code: '' });

  function submit(event: FormEvent) {
    event.preventDefault();
    form.post('/admin/2fa');
  }

  return (
    <SiteLayout title="Admin 2FA Verification · Campus Store" headerVariant="auth">
      <main className="auth-shell">
        <section className="auth-card">
          <div className="auth-brand">
            <img src="/images/campus-store-logo.png" alt="" />
            <div>
              <strong>Administrator verification</strong>
              <small>{email}</small>
            </div>
          </div>

          <p className="auth-subtitle">
            Enter the 6-digit code from your authenticator app or one of your recovery codes (`XXXX-XXXX`).
          </p>

          <form onSubmit={submit} className="auth-form">
            <label className="auth-field">
              Verification or recovery code
              <input
                value={form.data.code}
                onChange={(e) => form.setData('code', e.target.value)}
                placeholder="123456 or ABCD-EFGH"
                autoFocus
                required
              />
              {form.errors.code && <small className="auth-error">{form.errors.code}</small>}
            </label>

            <button type="submit" className="button button-dark" disabled={form.processing}>
              <Icon name="lock" size={16} />
              {form.processing ? 'Verifying…' : 'Continue to Platform Admin'}
            </button>
          </form>

          <div className="auth-links">
            <button type="button" className="button button-outline" onClick={() => router.post('/logout')}>
              Sign out
            </button>
          </div>
        </section>
      </main>
    </SiteLayout>
  );
}
