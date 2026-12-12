import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import Icon from '../../Components/Icon';
import SiteLayout, { Brand } from '../../Components/SiteLayout';

type SignupStage = 'role' | 'shop-preference' | 'details' | 'billing';
type Props = { campusZones: string[] };

export default function Register({ campusZones }: Props) {
  const [stage, setStage] = useState<SignupStage>('role');
  const [direction, setDirection] = useState<'forward' | 'backward'>('forward');
  const form = useForm({
    role: '' as '' | 'customer' | 'vendor',
    open_shop: null as boolean | null,
    name: '',
    email: '',
    student_id: '',
    phone: '',
    billing_hostel: '',
    billing_room: '',
    password: '',
    password_confirmation: '',
  });

  function transitionTo(nextStage: SignupStage, nextDirection: 'forward' | 'backward' = 'forward') {
    setDirection(nextDirection);
    setStage(nextStage);
  }

  function chooseRole(role: 'customer' | 'vendor') {
    form.setData('role', role);
    form.setData('open_shop', null);
    transitionTo(role === 'vendor' ? 'shop-preference' : 'details');
  }

  function chooseShopPreference(openShop: boolean) {
    form.setData('open_shop', openShop);
    transitionTo('details');
  }

  function continueToBilling(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    transitionTo('billing');
  }

  function submitRegistration(skipBilling = false) {
    form.transform((data) => skipBilling ? {
      ...data,
      billing_hostel: '', billing_room: '',
    } : data);
    form.post('/register', {
      onError: (errors) => {
        const hasBillingError = Object.keys(errors).some((key) => key.startsWith('billing_'));
        transitionTo(hasBillingError ? 'billing' : 'details', 'backward');
      },
    });
  }

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    submitRegistration();
  }

  const isSeller = form.data.role === 'vendor';

  return (
    <SiteLayout title="Create an account" headerVariant="auth">
      <section className="auth-page">
        <div className="auth-shell auth-shell-register">
          <div className="auth-story auth-story-register">
            <Brand compact className="auth-brand" />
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

          <div className="auth-form-side auth-form-side-register">
            <div className={`auth-form-wrap signup-stage-content signup-stage-content-${direction}`} key={stage}>
              {stage === 'role' && <>
                <span className="eyebrow">YOUR CAMPUS, YOUR CALL</span>
                <h2>How will you use Campus Store?</h2>
                <p className="auth-subtitle">Choose an account type to get started.</p>
                {form.errors.role && <div className="form-alert" role="alert">{form.errors.role}</div>}
                <div className="signup-choice-list" aria-label="Choose your account type">
                  <button className="signup-choice-card" type="button" onClick={() => chooseRole('customer')}>
                    <span className="signup-choice-icon"><Icon name="shopping-bag" size={19} /></span>
                    <span><b>Buyer</b><small>Browse and buy campus finds.</small></span>
                    <Icon name="arrow-right" size={16} />
                  </button>
                  <button className="signup-choice-card" type="button" onClick={() => chooseRole('vendor')}>
                    <span className="signup-choice-icon"><Icon name="store" size={19} /></span>
                    <span><b>Seller</b><small>Share your products on campus.</small></span>
                    <Icon name="arrow-right" size={16} />
                  </button>
                </div>
              </>}

              {stage === 'shop-preference' && <>
                <button className="signup-back-button" type="button" onClick={() => transitionTo('role', 'backward')}><Icon name="arrow-left" size={14} />Back</button>
                <span className="eyebrow">SELL ON CAMPUS STORE</span>
                <h2>Would you like to open a shop?</h2>
                <p className="auth-subtitle">Choose whether to set up a storefront after your seller account is created.</p>
                {form.errors.open_shop && <div className="form-alert" role="alert">{form.errors.open_shop}</div>}
                <div className="signup-choice-list" aria-label="Choose whether to open a shop">
                  <button className="signup-choice-card" type="button" onClick={() => chooseShopPreference(true)}>
                    <span className="signup-choice-icon"><Icon name="store" size={19} /></span>
                    <span><b>With a shop</b><small>Set up your storefront as part of signup.</small></span>
                    <Icon name="arrow-right" size={16} />
                  </button>
                  <button className="signup-choice-card" type="button" onClick={() => chooseShopPreference(false)}>
                    <span className="signup-choice-icon"><Icon name="user" size={19} /></span>
                    <span><b>Without a shop</b><small>Create a seller account and add a shop later.</small></span>
                    <Icon name="arrow-right" size={16} />
                  </button>
                </div>
              </>}

              {stage === 'details' && <>
                <button className="signup-back-button" type="button" onClick={() => transitionTo(isSeller ? 'shop-preference' : 'role', 'backward')}><Icon name="arrow-left" size={14} />Back</button>
                <span className="eyebrow">{isSeller ? 'JOIN AS A SELLER' : 'JOIN AS A BUYER'}</span>
                <h2>{isSeller ? 'Create your seller account' : 'Create your buyer account'}</h2>
                <p className="auth-subtitle">Add your details to become part of Campus Store.</p>
                {form.hasErrors && <div className="form-alert" role="alert">Please review the fields marked below.</div>}

                <form onSubmit={continueToBilling} className="auth-form">
                  <input type="hidden" name="role" value={form.data.role} />
                  {isSeller && <input type="hidden" name="open_shop" value={String(form.data.open_shop)} />}
                  <label htmlFor="name">Full name</label>
                  <input id="name" name="name" type="text" value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} placeholder="Your name" autoComplete="name" required autoFocus />
                  {form.errors.name && <span className="field-error">{form.errors.name}</span>}
                  <label htmlFor="email">Email address</label>
                  <input id="email" name="email" type="email" value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} placeholder="you@covenantuniversity.edu.ng" autoComplete="email" required />
                  {form.errors.email && <span className="field-error">{form.errors.email}</span>}
                  <div className="auth-field-pair">
                    <div><label htmlFor="student_id">Matric/Reg No. <span>(optional)</span></label><input id="student_id" name="student_id" type="text" value={form.data.student_id} onChange={(event) => form.setData('student_id', event.target.value)} placeholder="e.g. CU/2026/1234" autoComplete="off" />{form.errors.student_id && <span className="field-error">{form.errors.student_id}</span>}</div>
                    <div><label htmlFor="phone">Phone <span>(optional)</span></label><input id="phone" name="phone" type="tel" value={form.data.phone} onChange={(event) => form.setData('phone', event.target.value)} placeholder="0800 000 0000" autoComplete="tel" />{form.errors.phone && <span className="field-error">{form.errors.phone}</span>}</div>
                  </div>
                  <label htmlFor="password">Create a password</label>
                  <input id="password" name="password" type="password" value={form.data.password} onChange={(event) => form.setData('password', event.target.value)} placeholder="At least 8 characters" autoComplete="new-password" required />
                  {form.errors.password && <span className="field-error">{form.errors.password}</span>}
                  <label htmlFor="password_confirmation">Confirm password</label>
                  <input id="password_confirmation" name="password_confirmation" type="password" value={form.data.password_confirmation} onChange={(event) => form.setData('password_confirmation', event.target.value)} placeholder="Enter it again" autoComplete="new-password" required />
                  {form.errors.password_confirmation && <span className="field-error">{form.errors.password_confirmation}</span>}
                  <button className="button button-dark auth-submit" type="submit">Continue to billing details <Icon name="arrow-right" size={16} /></button>
                  <p className="terms-note">
                    By continuing, you agree to the <Link href="/terms">Terms of Service</Link>, <Link href="/privacy">Privacy Policy</Link>, and <Link href="/refund-policy">Refund Policy</Link>.
                  </p>
                </form>

                <p className="auth-switch">Already have an account? <Link href="/login">Log in</Link></p>
                <div className="auth-currency"><span>₦</span> Local campus finds, priced in Nigerian naira.</div>
              </>}

              {stage === 'billing' && <>
                <div className="signup-billing-top"><button className="signup-billing-back" type="button" onClick={() => transitionTo('details', 'backward')}><Icon name="arrow-left" size={14} />Back</button><button type="button" onClick={() => submitRegistration(true)} disabled={form.processing}>Skip for now <Icon name="arrow-right" size={14} /></button></div>
                <span className="eyebrow">BILLING DETAILS · OPTIONAL</span>
                <h2>Add billing information</h2>
                <p className="auth-subtitle">Use these details for billing records. You can update them anytime in your profile.</p>
                <div className="signup-billing-account"><span><Icon name="user" size={17} /></span><div><b>{form.data.name}</b><small>{form.data.email}{form.data.phone ? ` · ${form.data.phone}` : ''}</small></div></div>
                {form.hasErrors && <div className="form-alert" role="alert">{form.errors.billing_hostel || form.errors.billing_room || 'Please review the fields marked below.'}</div>}
                <form onSubmit={submit} className="auth-form signup-billing-form">
                  <label htmlFor="billing_hostel">Hostel / hall</label>
                  <select id="billing_hostel" name="billing_hostel" value={form.data.billing_hostel} onChange={(event) => form.setData('billing_hostel', event.target.value)}>
                    <option value="">Choose your hostel</option>
                    {campusZones.map((zone) => <option key={zone} value={zone}>{zone}</option>)}
                  </select>
                  {form.errors.billing_hostel && <span className="field-error">{form.errors.billing_hostel}</span>}
                  <label htmlFor="billing_room">Room number <span>(optional)</span></label>
                  <input id="billing_room" name="billing_room" type="text" value={form.data.billing_room} onChange={(event) => form.setData('billing_room', event.target.value)} placeholder="e.g. A204" maxLength={40} />
                  {form.errors.billing_room && <span className="field-error">{form.errors.billing_room}</span>}
                  <button className="button button-dark auth-submit" type="submit" disabled={form.processing}>{form.processing ? 'Creating account…' : 'Create account'} <Icon name="user-plus" size={16} /></button>
                </form>
                <div className="auth-currency"><span>₦</span> You can add or edit billing details from your profile later.</div>
              </>}
            </div>
          </div>
        </div>
      </section>
    </SiteLayout>
  );
}
