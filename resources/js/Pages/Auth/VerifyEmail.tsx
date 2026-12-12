import { Link, router, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Icon from '../../Components/Icon';
import SiteLayout, { Brand } from '../../Components/SiteLayout';
import type { SharedProps } from '../../types';

type Props = {
  email?: string | null;
  canSignOut?: boolean;
};

export default function VerifyEmail({ email, canSignOut = false }: Props) {
  const { flash, errors: pageErrors } = usePage<SharedProps>().props;
  const form = useForm({ email: email ?? '' });
  const rawEmailErr = form.errors.email ?? pageErrors?.email;
  const emailError = Array.isArray(rawEmailErr) ? rawEmailErr[0] : rawEmailErr;

  function resend(event: FormEvent) {
    event.preventDefault();
    form.post('/email/verification-notification', {
      preserveState: true,
      preserveScroll: true,
    });
  }

  return (
    <SiteLayout title="Activate your account" headerVariant="auth">
      <section className="auth-page">
        <div className="auth-shell">
          <div className="auth-story auth-story-login">
            <Brand compact className="auth-brand" />
            <div className="auth-story-content">
              <span className="eyebrow eyebrow-light">ONE QUICK STEP</span>
              <h1>Check your inbox.<br />Activate your access.</h1>
              <p>Click the activation link we sent to your email address to activate your Campus Store account and continue.</p>
              <div className="auth-note-card">
                <span className="auth-note-icon"><Icon name="shield-check" size={17} /></span>
                <div><b>Link valid for 60 minutes.</b><span>Once verified, your account signs in automatically.</span></div>
              </div>
            </div>
            <span className="auth-story-orbit orbit-a" aria-hidden="true" /><span className="auth-story-orbit orbit-b" aria-hidden="true" />
            <span className="auth-side-caption">COVENANT UNIVERSITY · OTA</span>
          </div>

          <div className="auth-form-side">
            <div className="auth-form-wrap">
              <span className="eyebrow">EMAIL ACTIVATION REQUIRED</span>
              <h2>Activate your account</h2>
              <p className="auth-subtitle">
                We sent an activation link to <strong>{email || 'your email address'}</strong>. Open your inbox and click the link before signing in.
              </p>

              {flash.status && <div className="form-alert" role="status">{flash.status}</div>}
              {emailError && <div className="form-alert" role="alert">{emailError}</div>}

              <form onSubmit={resend} className="auth-form">
                {!email && (
                  <>
                    <label htmlFor="verify_email">Email address</label>
                    <input
                      id="verify_email"
                      name="email"
                      type="email"
                      value={form.data.email}
                      onChange={(event) => form.setData('email', event.target.value)}
                      placeholder="you@covenantuniversity.edu.ng"
                      required
                    />
                  </>
                )}
                <button type="submit" className="button button-dark auth-submit" disabled={form.processing}>
                  <Icon name="message" size={16} />
                  {form.processing ? 'Sending link…' : 'Resend activation link'}
                </button>
              </form>

              <div className="auth-links" style={{ marginTop: 18, display: 'flex', gap: 12, flexWrap: 'wrap', alignItems: 'center' }}>
                {canSignOut ? (
                  <button type="button" className="button button-outline" onClick={() => router.post('/logout')}>
                    Sign out
                  </button>
                ) : (
                  <Link className="text-link" href="/login">Back to log in →</Link>
                )}
              </div>
              <div className="auth-currency"><span>₦</span> Check your spam or junk folder if you do not see the email within a minute.</div>
            </div>
          </div>
        </div>
      </section>
    </SiteLayout>
  );
}
