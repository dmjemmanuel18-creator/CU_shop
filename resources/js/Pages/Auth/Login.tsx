import { Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Icon from '../../Components/Icon';
import PasswordInput from '../../Components/PasswordInput';
import SiteLayout, { Brand } from '../../Components/SiteLayout';
import type { SharedProps } from '../../types';

export default function Login({ checkoutRedirect = false }: { checkoutRedirect?: boolean }) {
  const { errors: pageErrors } = usePage<SharedProps>().props;
  const form = useForm({ email: '', password: '', remember: false });
  const rawEmailErr = form.errors.email ?? pageErrors?.email;
  const rawPasswordErr = form.errors.password ?? pageErrors?.password;
  const emailError = Array.isArray(rawEmailErr) ? rawEmailErr[0] : rawEmailErr;
  const passwordError = Array.isArray(rawPasswordErr) ? rawPasswordErr[0] : rawPasswordErr;

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    form.post('/login', {
      preserveState: true,
      preserveScroll: true,
    });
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
              {checkoutRedirect && <div className="form-alert" role="status">Please log in or create an account to continue your checkout. Your cart items are saved.</div>}
              {(emailError || passwordError) && <div className="form-alert" role="alert">{emailError || passwordError}</div>}
              <form onSubmit={submit} className="auth-form">
                <label htmlFor="email">Email address</label>
                <input id="email" name="email" type="email" value={form.data.email} aria-invalid={Boolean(emailError)} aria-describedby={emailError ? 'login-email-error' : undefined} onChange={(event) => { if (form.errors.email) form.clearErrors('email'); form.setData('email', event.target.value); }} placeholder="you@covenantuniversity.edu.ng" autoComplete="email" required autoFocus />
                {emailError && <span id="login-email-error" className="field-error" role="alert">{emailError}</span>}
                <div className="label-row"><label htmlFor="password">Password</label><Link href="/forgot-password" className="text-link">Forgot password?</Link></div>
                <PasswordInput id="password" name="password" value={form.data.password} aria-invalid={Boolean(passwordError)} aria-describedby={passwordError ? 'login-password-error' : undefined} onChange={(event) => { if (form.errors.password) form.clearErrors('password'); form.setData('password', event.target.value); }} placeholder="Enter your password" autoComplete="current-password" required />
                {passwordError && <span id="login-password-error" className="field-error" role="alert">{passwordError}</span>}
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
