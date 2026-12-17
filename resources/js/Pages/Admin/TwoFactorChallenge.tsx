import { useForm, router } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Icon from '../../Components/Icon';
import SiteLayout, { Brand } from '../../Components/SiteLayout';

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
    <SiteLayout title="Admin 2FA Verification" headerVariant="auth">
      <section className="auth-page">
        <div className="auth-shell">
          <div className="auth-story auth-story-login">
            <Brand compact className="auth-brand" />
            <div className="auth-story-content">
              <span className="eyebrow eyebrow-light">PLATFORM SECURITY</span>
              <h1>Confirm it’s<br />really you.</h1>
              <p>Two-factor authentication protects Platform Admin access for {email}.</p>
              <div className="auth-note-card">
                <span className="auth-note-icon"><Icon name="lock" size={17} /></span>
                <div>
                  <b>Authenticator or recovery code</b>
                  <span>Enter your 6-digit TOTP code or a single-use recovery code (XXXX-XXXX).</span>
                </div>
              </div>
            </div>
            <span className="auth-story-orbit orbit-a" aria-hidden="true" />
            <span className="auth-story-orbit orbit-b" aria-hidden="true" />
            <span className="auth-side-caption">COVENANT UNIVERSITY · PLATFORM ADMIN</span>
          </div>

          <div className="auth-form-side">
            <div className="auth-form-wrap">
              <span className="eyebrow">TWO-FACTOR VERIFICATION</span>
              <h2>Verify your sign-in</h2>
              <p className="auth-subtitle">Signed in as <strong>{email}</strong>. Enter your 6-digit authenticator code or a recovery code to continue.</p>
              {form.errors.code && <div className="form-alert" role="alert">{form.errors.code}</div>}
              <form onSubmit={submit} className="auth-form">
                <label htmlFor="twofa-code">Verification or recovery code</label>
                <input
                  id="twofa-code"
                  name="code"
                  type="text"
                  value={form.data.code}
                  aria-invalid={Boolean(form.errors.code)}
                  aria-describedby={form.errors.code ? 'twofa-code-error' : undefined}
                  onChange={(e) => {
                    if (form.errors.code) form.clearErrors('code');
                    form.setData('code', e.target.value);
                  }}
                  placeholder="123456 or ABCD-EFGH"
                  autoComplete="one-time-code"
                  required
                  autoFocus
                />
                {form.errors.code && <span id="twofa-code-error" className="field-error" role="alert">{form.errors.code}</span>}

                <button type="submit" className="button button-dark auth-submit" disabled={form.processing}>
                  <Icon name="lock" size={16} />
                  {form.processing ? 'Verifying…' : 'Continue to Platform Admin'}
                </button>
              </form>

              <p className="auth-switch">
                Wrong account?{' '}
                <button
                  type="button"
                  className="text-link"
                  style={{ background: 'none', border: 0, padding: 0, font: 'inherit', cursor: 'pointer' }}
                  onClick={() => router.post('/logout')}
                >
                  Sign out
                </button>
              </p>
            </div>
          </div>
        </div>
      </section>
    </SiteLayout>
  );
}
