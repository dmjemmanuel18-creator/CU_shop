import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Icon from '../../Components/Icon';
import SiteLayout, { Brand } from '../../Components/SiteLayout';

export default function Login() {
  const form = useForm({ email: '', password: '', remember: false });

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    form.post('/login');
  }

  return (
    <SiteLayout title="Log in" headerVariant="auth">
      <section className="auth-page">
        <div className="auth-shell">
          <div className="auth-story auth-story-login">
            <Brand compact className="auth-brand" />
            <div className="auth-story-content">
              <span className="eyebrow eyebrow-light">YOUR CAMPUS MARKETPLACE</span>
              <h1>Pick up where<br />campus left off.</h1>
              <p>Sign in to find your next favourite shop, keep track of orders, or get back to your storefront.</p>
              <div className="auth-note-card"><span className="auth-note-icon"><Icon name="shopping-bag" size={17} /></span><div><b>Everything close to home.</b><span>Student-run shops and finds across Covenant University.</span></div></div>
            </div>
            <span className="auth-story-orbit orbit-a" aria-hidden="true" /><span className="auth-story-orbit orbit-b" aria-hidden="true" />
            <span className="auth-side-caption">COVENANT UNIVERSITY · OTA</span>
          </div>
          <div className="auth-form-side">
            <div className="auth-form-wrap">
              <span className="eyebrow">WELCOME BACK</span>
              <h2>Log in to your account</h2>
              <p className="auth-subtitle">Good to have you back. Your campus finds are waiting.</p>
              {form.hasErrors && <div className="form-alert" role="alert">{form.errors.email || form.errors.password || 'Please check the details and try again.'}</div>}
              <form onSubmit={submit} className="auth-form">
                <label htmlFor="email">Email address</label>
                <input id="email" name="email" type="email" value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} placeholder="you@covenantuniversity.edu.ng" autoComplete="email" required autoFocus />
                {form.errors.email && <span className="field-error">{form.errors.email}</span>}
                <div className="label-row"><label htmlFor="password">Password</label><Link href="/forgot-password" className="text-link">Forgot password?</Link></div>
                <input id="password" name="password" type="password" value={form.data.password} onChange={(event) => form.setData('password', event.target.value)} placeholder="Enter your password" autoComplete="current-password" required />
                {form.errors.password && <span className="field-error">{form.errors.password}</span>}
                <label className="remember-row"><input type="checkbox" checked={form.data.remember} onChange={(event) => form.setData('remember', event.target.checked)} /><span>Keep me logged in</span></label>
                <button className="button button-dark auth-submit" type="submit" disabled={form.processing}>{form.processing ? 'Logging in…' : 'Log in'} <Icon name="arrow-right" size={15} /></button>
              </form>
              <p className="auth-switch">New to Campus Store? <Link href="/register">Create an account</Link></p>
              <div className="auth-currency"><span>₦</span> Prices shown across Campus Store are in Nigerian naira.</div>
            </div>
          </div>
        </div>
      </section>
    </SiteLayout>
  );
}
