import { router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Icon from '../../Components/Icon';
import SiteLayout from '../../Components/SiteLayout';

type Props = {
  email?: string | null;
};

export default function VerifyEmail({ email }: Props) {
  const { post, processing } = useForm({});

  function resend(event: FormEvent) {
    event.preventDefault();
    post('/email/verification-notification');
  }

  return (
    <SiteLayout title="Verify your email · Campus Store" headerVariant="auth">
      <main className="auth-shell">
        <section className="auth-card">
          <div className="auth-brand">
            <img src="/images/campus-store-logo.png" alt="" />
            <div>
              <strong>Verify your email</strong>
              <small>Campus Store account confirmation</small>
            </div>
          </div>

          <p className="auth-subtitle">
            We sent a verification link to <strong>{email || 'your email address'}</strong>. Click that link to confirm your account.
          </p>

          <form onSubmit={resend} className="auth-form">
            <button type="submit" className="button button-dark" disabled={processing}>
              <Icon name="message" size={16} />
              {processing ? 'Sending link…' : 'Resend verification email'}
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
