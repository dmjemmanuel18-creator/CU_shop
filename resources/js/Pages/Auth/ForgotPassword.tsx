import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Icon from '../../Components/Icon';
import SiteLayout, { Brand } from '../../Components/SiteLayout';

export default function ForgotPassword() {
  const form = useForm({ email: '' });

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    form.post('/forgot-password');
  }

  return (
    <SiteLayout title="Forgot password" headerVariant="auth">
      <section className="auth-page">
        <div className="auth-shell">
          <div className="auth-story auth-story-login">
            <Brand compact className="auth-brand" />
            <div className="auth-story-content">
              <span className="eyebrow eyebrow-light">ACCOUNT RECOVERY</span>
              <h1>Reset your<br />password safely.</h1>
              <p>Enter the email linked to your Campus Store account and we will send a password reset link.</p>
            </div>
            <span className="auth-story-orbit orbit-a" aria-hidden="true" /><span className="auth-story-orbit orbit-b" aria-hidden="true" />
          </div>
          <div className="auth-form-side">
            <div className="auth-form-wrap">
              <span className="eyebrow">FORGOT PASSWORD</span>
              <h2>Get a reset link</h2>
              <p className="auth-subtitle">Reset links expire after 60 minutes.</p>
              {form.errors.email && <div id="forgot-email-error" className="form-alert" role="alert">{form.errors.email}</div>}
              <form onSubmit={submit} className="auth-form">
                <label htmlFor="email">Email address</label>
                <input id="email" name="email" type="email" value={form.data.email} aria-invalid={Boolean(form.errors.email)} aria-describedby={form.errors.email ? 'forgot-email-error' : undefined} onChange={(event) => form.setData('email', event.target.value)} placeholder="you@covenantuniversity.edu.ng" autoComplete="email" required autoFocus />
                <button className="button button-dark auth-submit" type="submit" disabled={form.processing}>{form.processing ? 'Sending link…' : 'Send reset link'} <Icon name="arrow-right" size={15} /></button>
              </form>
              <p className="auth-switch">Remembered your password? <Link href="/login">Back to log in</Link></p>
            </div>
          </div>
        </div>
      </section>
    </SiteLayout>
  );
}
