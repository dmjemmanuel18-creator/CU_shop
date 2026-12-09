import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Icon from '../../Components/Icon';
import SiteLayout from '../../Components/SiteLayout';

export default function Register() {
  const form = useForm({ name: '', email: '', student_id: '', phone: '', password: '', password_confirmation: '' });

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    form.post('/register');
  }

  return (
    <SiteLayout title="Create an account">
      <section className="auth-page">
        <div className="auth-shell auth-shell-register">
          <div className="auth-story auth-story-register">
            <Link className="auth-back-link" href="/"><Icon name="arrow-left" size={14} />Back to CU Shop</Link>
            <div className="auth-story-content">
              <span className="eyebrow eyebrow-light">A LITTLE MORE CAMPUS, ONLINE</span>
              <h1>Find your people.<br />Make your thing.</h1>
              <p>Join the marketplace made for Covenant University. Shop student finds or set up a home for your own idea.</p>
              <div className="register-perks">
                <div><span>01</span><p><b>One campus marketplace</b><small>Stores and one-of-a-kind finds, together.</small></p></div>
                <div><span>02</span><p><b>Made for student sellers</b><small>Your own link, ready to share.</small></p></div>
                <div><span>03</span><p><b>Easy to find on campus</b><small>Connect with people right here at CU.</small></p></div>
              </div>
            </div>
            <span className="auth-story-orbit orbit-a" aria-hidden="true" /><span className="auth-story-orbit orbit-b" aria-hidden="true" />
            <span className="auth-side-caption">COVENANT UNIVERSITY · OTA, OGUN STATE</span>
          </div>
          <div className="auth-form-side">
            <div className="auth-form-wrap">
              <span className="eyebrow">YOUR CAMPUS, YOUR CALL</span>
              <h2>Create your account</h2>
              <p className="auth-subtitle">A few details and you’re part of CU Shop.</p>
              {form.hasErrors && <div className="form-alert" role="alert">Please review the fields marked below.</div>}
              <form onSubmit={submit} className="auth-form">
                <label htmlFor="name">Full name</label>
                <input id="name" name="name" type="text" value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} placeholder="Your name" autoComplete="name" required autoFocus />
                {form.errors.name && <span className="field-error">{form.errors.name}</span>}
                <label htmlFor="email">Email address</label>
                <input id="email" name="email" type="email" value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} placeholder="you@covenantuniversity.edu.ng" autoComplete="email" required />
                {form.errors.email && <span className="field-error">{form.errors.email}</span>}
                <div className="auth-field-pair">
                  <div><label htmlFor="student_id">Student ID <span>(optional)</span></label><input id="student_id" name="student_id" type="text" value={form.data.student_id} onChange={(event) => form.setData('student_id', event.target.value)} placeholder="e.g. CU/2026/1234" autoComplete="off" />{form.errors.student_id && <span className="field-error">{form.errors.student_id}</span>}</div>
                  <div><label htmlFor="phone">Phone <span>(optional)</span></label><input id="phone" name="phone" type="tel" value={form.data.phone} onChange={(event) => form.setData('phone', event.target.value)} placeholder="0800 000 0000" autoComplete="tel" />{form.errors.phone && <span className="field-error">{form.errors.phone}</span>}</div>
                </div>
                <label htmlFor="password">Create a password</label>
                <input id="password" name="password" type="password" value={form.data.password} onChange={(event) => form.setData('password', event.target.value)} placeholder="At least 8 characters" autoComplete="new-password" required />
                {form.errors.password && <span className="field-error">{form.errors.password}</span>}
                <label htmlFor="password_confirmation">Confirm password</label>
                <input id="password_confirmation" name="password_confirmation" type="password" value={form.data.password_confirmation} onChange={(event) => form.setData('password_confirmation', event.target.value)} placeholder="Enter it again" autoComplete="new-password" required />
                <button className="button button-dark auth-submit" type="submit" disabled={form.processing}>{form.processing ? 'Creating account…' : 'Create account'} <Icon name="user-plus" size={16} /></button>
                <p className="terms-note">By continuing, you agree to keep CU Shop a friendly place for the campus community.</p>
              </form>
              <p className="auth-switch">Already have an account? <Link href="/login">Log in</Link></p>
              <div className="auth-currency"><span>₦</span> Local campus finds, priced in Nigerian naira.</div>
            </div>
          </div>
        </div>
      </section>
    </SiteLayout>
  );
}
