import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Icon from '../../Components/Icon';
import PasswordInput from '../../Components/PasswordInput';
import SiteLayout, { Brand } from '../../Components/SiteLayout';

interface Props {
  token: string;
  email: string;
}

export default function ResetPassword({ token, email }: Props) {
  const form = useForm({
    token,
    email,
    password: '',
    password_confirmation: '',
  });

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    form.post('/reset-password');
  }

  return (
    <SiteLayout title="Reset password" headerVariant="auth">
      <section className="auth-page">
        <div className="auth-shell">
          <div className="auth-story auth-story-login">
            <Brand compact className="auth-brand" />
            <div className="auth-story-content">
              <span className="eyebrow eyebrow-light">CHOOSE A NEW PASSWORD</span>
              <h1>Get back into<br />Campus Store.</h1>
              <p>Pick a strong password with at least 8 characters.</p>
            </div>
            <span className="auth-story-orbit orbit-a" aria-hidden="true" /><span className="auth-story-orbit orbit-b" aria-hidden="true" />
          </div>
          <div className="auth-form-side">
            <div className="auth-form-wrap">
              <span className="eyebrow">RESET PASSWORD</span>
              <h2>Set a new password</h2>
              {form.hasErrors && <div className="form-alert" role="alert">{form.errors.email || form.errors.password || 'Check your reset details and try again.'}</div>}
              <form onSubmit={submit} className="auth-form">
                <label htmlFor="email">Email address</label>
                <input id="email" type="email" value={form.data.email} aria-invalid={Boolean(form.errors.email)} aria-describedby={form.errors.email ? 'reset-email-error' : undefined} onChange={(event) => form.setData('email', event.target.value)} required />
                {form.errors.email && <span id="reset-email-error" className="field-error" role="alert">{form.errors.email}</span>}
                <label htmlFor="password">New password</label>
                <PasswordInput id="password" value={form.data.password} aria-invalid={Boolean(form.errors.password)} aria-describedby={form.errors.password ? 'reset-password-error' : undefined} onChange={(event) => form.setData('password', event.target.value)} minLength={8} required autoFocus />
                {form.errors.password && <span id="reset-password-error" className="field-error" role="alert">{form.errors.password}</span>}
                <label htmlFor="password_confirmation">Confirm new password</label>
                <PasswordInput id="password_confirmation" value={form.data.password_confirmation} aria-invalid={Boolean(form.errors.password_confirmation)} aria-describedby={form.errors.password_confirmation ? 'reset-password-confirm-error' : undefined} onChange={(event) => form.setData('password_confirmation', event.target.value)} minLength={8} required />
                {form.errors.password_confirmation && <span id="reset-password-confirm-error" className="field-error" role="alert">{form.errors.password_confirmation}</span>}
                <button className="button button-dark auth-submit" type="submit" disabled={form.processing}>{form.processing ? 'Resetting…' : 'Reset password'} <Icon name="arrow-right" size={15} /></button>
              </form>
              <p className="auth-switch"><Link href="/login">Back to log in</Link></p>
            </div>
          </div>
        </div>
      </section>
    </SiteLayout>
  );
}
