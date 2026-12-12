import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Icon from '../../Components/Icon';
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
                <input id="email" type="email" value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} required />
                <label htmlFor="password">New password</label>
                <input id="password" type="password" value={form.data.password} onChange={(event) => form.setData('password', event.target.value)} minLength={8} required autoFocus />
                <label htmlFor="password_confirmation">Confirm new password</label>
                <input id="password_confirmation" type="password" value={form.data.password_confirmation} onChange={(event) => form.setData('password_confirmation', event.target.value)} minLength={8} required />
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
