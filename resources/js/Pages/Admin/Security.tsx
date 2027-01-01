import { formatDate } from '../../lib/format';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { router } from '@inertiajs/react';
import PlatformAdminLayout, { type AdminBadges } from '../../Components/PlatformAdminLayout';

type Props = {
  badges: AdminBadges;
  twoFactorEnabled: boolean;
  confirmedAt: string | null;
  pendingSecret: string | null;
  pendingUri: string | null;
  recoveryCodes: string[];
  remainingRecoveryCodes: number;
};

export default function Security({
  badges,
  twoFactorEnabled,
  confirmedAt,
  pendingSecret,
  pendingUri,
  recoveryCodes,
  remainingRecoveryCodes,
}: Props) {
  const [confirmCode, setConfirmCode] = useState('');
  const [regenPassword, setRegenPassword] = useState('');
  const [disablePassword, setDisablePassword] = useState('');
  const [disableReason, setDisableReason] = useState('');

  function handleConfirm(event: FormEvent) {
    event.preventDefault();
    router.post('/admin/security/2fa/confirm', { code: confirmCode }, { preserveScroll: true });
  }

  function handleRegenerate(event: FormEvent) {
    event.preventDefault();
    router.post('/admin/security/2fa/recovery-codes', { password: regenPassword }, {
      preserveScroll: true,
      onSuccess: () => setRegenPassword(''),
    });
  }

  function handleDisable(event: FormEvent) {
    event.preventDefault();
    router.post('/admin/security/2fa/disable', {
      password: disablePassword,
      reason: disableReason,
    }, { preserveScroll: true });
  }

  return (
    <PlatformAdminLayout title="Security & 2FA" active="security" badges={badges}>
      <section className="admin-panel">
        <div className="admin-section-heading">
          <div>
            <span className="admin-eyebrow">OPT-IN ADMINISTRATOR PROTECTION</span>
            <h2>Two-factor authentication (TOTP)</h2>
            <p>
              {twoFactorEnabled
                ? `Enabled${confirmedAt ? ` since ${formatDate(confirmedAt)}` : ''}. ${remainingRecoveryCodes} single-use recovery code(s) available.`
                : 'Protect this administrator account with any authenticator app (Google Authenticator, 1Password, Authy).'}
            </p>
          </div>
          <span className={`admin-tag ${twoFactorEnabled ? 'admin-tag--live' : 'admin-tag--pending'}`}>
            {twoFactorEnabled ? '2FA Active' : 'Not enabled'}
          </span>
        </div>

        {!twoFactorEnabled && !pendingSecret && (
          <button
            type="button"
            className="admin-button admin-button--primary"
            onClick={() => router.post('/admin/security/2fa/start')}
          >
            Set up two-factor authentication
          </button>
        )}

        {!twoFactorEnabled && pendingSecret && (
          <div className="platform-security-setup">
            <p>Add this key to your authenticator app, then enter the 6-digit code it generates:</p>
            <div className="platform-secret-box">
              <strong>Manual secret key</strong>
              <code>{pendingSecret}</code>
              {pendingUri && (
                <>
                  <strong>Authenticator URI</strong>
                  <code>{pendingUri}</code>
                </>
              )}
            </div>
            <form onSubmit={handleConfirm} className="admin-form-grid" style={{ marginTop: 14 }}>
              <label className="admin-field">
                6-digit verification code
                <input
                  value={confirmCode}
                  onChange={(e) => setConfirmCode(e.target.value)}
                  inputMode="numeric"
                  placeholder="123456"
                  required
                />
              </label>
              <div className="admin-form-actions">
                <button type="submit" className="admin-button admin-button--primary">Enable 2FA</button>
              </div>
            </form>
          </div>
        )}

        {recoveryCodes.length > 0 && (
          <div className="platform-secret-box" style={{ marginTop: 18 }}>
            <strong>Save your recovery codes now</strong>
            <p style={{ margin: '6px 0' }}>Each code works once if you lose access to your authenticator app.</p>
            <div className="platform-recovery-grid">
              {recoveryCodes.map((code) => (
                <code key={code}>{code}</code>
              ))}
            </div>
          </div>
        )}

        {twoFactorEnabled && (
          <div style={{ display: 'grid', gap: 18, marginTop: 16 }}>
            <form onSubmit={handleRegenerate} className="admin-form-grid">
              <label className="admin-field">
                Current password (to regenerate recovery codes)
                <input
                  type="password"
                  value={regenPassword}
                  onChange={(e) => setRegenPassword(e.target.value)}
                  required
                />
              </label>
              <div className="admin-form-actions">
                <button type="submit" className="admin-button admin-button--outline">Regenerate recovery codes</button>
              </div>
            </form>

            <form onSubmit={handleDisable} className="admin-form-grid">
              <label className="admin-field">
                Current password
                <input
                  type="password"
                  value={disablePassword}
                  onChange={(e) => setDisablePassword(e.target.value)}
                  required
                />
              </label>
              <label className="admin-field">
                Audit reason for disabling 2FA
                <input
                  value={disableReason}
                  onChange={(e) => setDisableReason(e.target.value)}
                  placeholder="e.g. Moving to new authenticator device"
                  minLength={3}
                  required
                />
              </label>
              <div className="admin-form-actions">
                <button type="submit" className="admin-button admin-button--outline">Disable 2FA</button>
              </div>
            </form>
          </div>
        )}
      </section>
    </PlatformAdminLayout>
  );
}
