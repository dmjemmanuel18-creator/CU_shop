import { router } from '@inertiajs/react';
import { useState } from 'react';
import Icon from '../../Components/Icon';
import SiteLayout, { Brand } from '../../Components/SiteLayout';

type SellingChoice = 'with_shop' | 'without_shop';

type Props = {
  directFreeListingLimit?: number;
  directFreeCommissionPercentage?: number;
  directPlusCommissionPercentage?: number;
  directPlusPrice?: number;
};

export default function SellingOptions({
  directFreeListingLimit = 10,
  directFreeCommissionPercentage = 20,
  directPlusCommissionPercentage = 15,
  directPlusPrice = 3000,
}: Props) {
  const [processing, setProcessing] = useState<SellingChoice | null>(null);

  function choose(choice: SellingChoice) {
    setProcessing(choice);
    router.post('/selling-options', { choice }, { onFinish: () => setProcessing(null) });
  }

  return (
    <SiteLayout title="Start selling on campus" headerVariant="auth">
      <section className="auth-page">
        <div className="auth-shell auth-shell-register">
          <div className="auth-story auth-story-register">
            <Brand compact className="auth-brand" />
            <div className="auth-story-content">
              <span className="eyebrow eyebrow-light">SELL ON CAMPUS STORE</span>
              <h1>Your idea has<br />a place here.</h1>
              <p>Choose how you want to start. You can open a shop now or set up your seller profile first.</p>
              <div className="register-perks">
                <div><span>01</span><p><b>Your account is ready</b><small>No need to sign up again.</small></p></div>
                <div><span>02</span><p><b>Made for campus sellers</b><small>Reach the CU community in one place.</small></p></div>
              </div>
            </div>
            <span className="auth-story-orbit orbit-a" aria-hidden="true" /><span className="auth-story-orbit orbit-b" aria-hidden="true" />
            <span className="auth-side-caption">COVENANT UNIVERSITY · OTA, OGUN STATE</span>
          </div>

          <div className="auth-form-side auth-form-side-register">
            <div className="auth-form-wrap signup-stage-content signup-stage-content-forward">
              <span className="eyebrow">YOUR SELLER SETUP</span>
              <h2>Would you like to open a shop?</h2>
              <p className="auth-subtitle">Choose whether to build a storefront now or later.</p>
              <div className="signup-choice-list" aria-label="Choose how to start selling">
                <button className="signup-choice-card" type="button" onClick={() => choose('with_shop')} disabled={processing !== null}>
                  <span className="signup-choice-icon"><Icon name="store" size={19} /></span>
                  <span><b>{processing === 'with_shop' ? 'Opening shop setup…' : 'With a shop'}</b><small>Basic (₦2,500/mo) or Pro (₦5,000/mo · storefront editor, QR posters, flash sales &amp; pre-orders).</small></span>
                  <Icon name="arrow-right" size={16} />
                </button>
                <button className="signup-choice-card" type="button" onClick={() => choose('without_shop')} disabled={processing !== null}>
                  <span className="signup-choice-icon"><Icon name="user" size={19} /></span>
                  <span><b>{processing === 'without_shop' ? 'Opening direct listings…' : 'Without a shop'}</b><small>Direct Free (up to {directFreeListingLimit} items, {directFreeCommissionPercentage}% split) or Direct Plus (₦{directPlusPrice.toLocaleString('en-NG')}/mo · unlimited, {directPlusCommissionPercentage}% split, QR posters, pre-orders &amp; verification).</small></span>
                  <Icon name="arrow-right" size={16} />
                </button>
              </div>
            </div>
          </div>
        </div>
      </section>
    </SiteLayout>
  );
}
