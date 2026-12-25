import { useMemo, useState } from 'react';
import type { FormEvent } from 'react';
import { Link, useForm, usePage } from '@inertiajs/react';
import Icon from '../../Components/Icon';
import SiteLayout from '../../Components/SiteLayout';
import { HELP_MODULES } from '../../lib/helpTopics';
import { PHONE_INPUT_PROPS, sanitizePhoneInput } from '../../lib/phoneInput';
import type { SharedProps } from '../../types';

type OptionItem = { key: string; label: string };

type TicketSummary = {
  id: number;
  referenceCode: string;
  category: string;
  categoryLabel: string;
  subject: string;
  message: string;
  orderNumber: string | null;
  status: string;
  adminReply: string | null;
  repliedAt: string | null;
  createdAt: string | null;
};

type Props = {
  supportEmail: string;
  categories: OptionItem[];
  contactChannels: OptionItem[];
  recentTickets: TicketSummary[];
};

function formatDate(iso: string | null) {
  if (!iso) return '';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return '';
  return d.toLocaleString('en-NG', {
    month: 'short',
    day: 'numeric',
    year: 'numeric',
    hour: 'numeric',
    minute: '2-digit',
  });
}

function ticketStatusLabel(status: string) {
  if (status === 'in_progress') return 'In progress';
  if (status === 'resolved') return 'Resolved';
  if (status === 'closed') return 'Closed';
  return 'Received';
}

const CONTACT_PLACEHOLDERS: Record<string, string> = {
  whatsapp: '+234 800 000 0000',
  telegram: '@username',
  snapchat: 'snapchat_username',
  instagram: '@instagram_handle',
  email: 'We will reply straight to your email above',
};

export default function SupportIndex({ supportEmail, categories, contactChannels, recentTickets }: Props) {
  const { auth } = usePage<SharedProps>().props;
  const user = auth.user;

  const [activeModuleId, setActiveModuleId] = useState<string>(HELP_MODULES[0].id);
  const [audienceFilter, setAudienceFilter] = useState<'All' | 'Everyone' | 'Buyers' | 'Sellers'>('All');
  const [searchQuery, setSearchQuery] = useState('');
  const [openFaqKeys, setOpenFaqKeys] = useState<string[]>([]);

  const form = useForm({
    name: user?.name ?? '',
    email: user?.email ?? '',
    contact_channel: (user?.contactDefaults?.preferredChannel ?? 'whatsapp') as string,
    contact_handle: user?.contactDefaults?.preferredHandle ?? '',
    category: categories[0]?.key ?? 'orders',
    order_number: '',
    subject: '',
    message: '',
  });

  const filteredModules = useMemo(() => {
    const q = searchQuery.trim().toLowerCase();
    return HELP_MODULES.filter((mod) => {
      if (audienceFilter !== 'All' && mod.audience !== audienceFilter) {
        return false;
      }
      if (!q) return true;
      const haystack = [
        mod.title,
        mod.shortTitle,
        mod.summary,
        ...mod.steps.flatMap((s) => [s.title, s.detail]),
        ...mod.faqs.flatMap((f) => [f.q, f.a]),
      ].join(' ').toLowerCase();
      return haystack.includes(q);
    });
  }, [audienceFilter, searchQuery]);

  const activeModule = useMemo(() => {
    return filteredModules.find((m) => m.id === activeModuleId) ?? filteredModules[0] ?? null;
  }, [filteredModules, activeModuleId]);

  function toggleFaq(key: string) {
    setOpenFaqKeys((prev) => (prev.includes(key) ? prev.filter((item) => item !== key) : [...prev, key]));
  }

  function submitSupport(event: FormEvent) {
    event.preventDefault();
    form.post('/support', {
      preserveScroll: true,
      onSuccess: () => form.reset('order_number', 'subject', 'message'),
    });
  }

  return (
    <SiteLayout
      title="Help Center & Support"
      headerVariant="profile"
      description="Plain-English guides for every section of Campus Store, plus direct messaging to our student support team."
    >
      <section className="support-page">
        <div className="support-shell">
          {/* Hero */}
          <header className="support-hero">
            <div className="support-hero-copy">
              <span className="support-hero-pill">
                <Icon name="sparkles" size={12} /> Campus Store Help &amp; Support
              </span>
              <h1>How can we help you today?</h1>
              <p>
                Browse simple, everyday-English guides for every part of Campus Store - or send a message straight to our support team whenever you need a hand.
              </p>

              <div className="support-search-row">
                <div className="support-search-box">
                  <Icon name="search" size={17} />
                  <input
                    type="search"
                    value={searchQuery}
                    onChange={(e) => setSearchQuery(e.target.value)}
                    placeholder="Search guides (e.g. pickup code, promo code, QR code, refund, selling...)"
                    aria-label="Search Campus Store help guides"
                  />
                  {searchQuery && (
                    <button
                      type="button"
                      className="support-search-clear"
                      onClick={() => setSearchQuery('')}
                      aria-label="Clear search"
                    >
                      <Icon name="close" size={14} />
                    </button>
                  )}
                </div>
                <a className="support-jump-btn" href="#contact-support">
                  <Icon name="message" size={15} /> Message support
                </a>
              </div>
            </div>
          </header>

          {/* Interactive Plain-English Help Center */}
          <section className="support-help-section" id="help-center" aria-label="Campus Store Help Guides">
            <div className="support-section-head">
              <div>
                <span className="eyebrow">EVERY SECTION EXPLAINED SIMPLY</span>
                <h2>Interactive Help Menu</h2>
                <p>Pick any section of the site below to see how it works step by step - no confusing technical terms.</p>
              </div>
              <div className="support-audience-tabs" role="tablist" aria-label="Filter guides by who they are for">
                {(['All', 'Everyone', 'Buyers', 'Sellers'] as const).map((tab) => (
                  <button
                    key={tab}
                    type="button"
                    role="tab"
                    aria-selected={audienceFilter === tab}
                    className={audienceFilter === tab ? 'is-active' : ''}
                    onClick={() => setAudienceFilter(tab)}
                  >
                    {tab}
                  </button>
                ))}
              </div>
            </div>

            {filteredModules.length === 0 ? (
              <div className="support-empty-search">
                <Icon name="search" size={26} />
                <h3>No guide matched “{searchQuery}”</h3>
                <p>Try a simpler word (like “order”, “shop”, “trial”, or “refund”), or send us a message below and we’ll answer personally.</p>
                <div className="support-empty-actions">
                  <button type="button" className="button button-outline button-small" onClick={() => { setSearchQuery(''); setAudienceFilter('All'); }}>
                    Show all {HELP_MODULES.length} guides
                  </button>
                  <a className="button button-dark button-small" href="#contact-support">
                    Message support
                  </a>
                </div>
              </div>
            ) : (
              <div className="support-help-grid">
                {/* Module Menu */}
                <aside className="support-help-menu" aria-label="Site modules help menu">
                  <div className="support-help-menu-title">
                    All sections ({filteredModules.length})
                  </div>
                  <div className="support-help-menu-list">
                    {filteredModules.map((mod) => {
                      const isCurrent = activeModule?.id === mod.id;
                      return (
                        <button
                          key={mod.id}
                          type="button"
                          className={`support-menu-item${isCurrent ? ' is-active' : ''}`}
                          onClick={() => setActiveModuleId(mod.id)}
                          aria-current={isCurrent ? 'true' : undefined}
                        >
                          <span className="support-menu-icon" aria-hidden="true">
                            <Icon name={mod.icon} size={16} />
                          </span>
                          <span className="support-menu-text">
                            <strong>{mod.shortTitle}</strong>
                            <small>{mod.audience}</small>
                          </span>
                          <Icon name="arrow-right" size={14} className="support-menu-arrow" />
                        </button>
                      );
                    })}
                  </div>
                </aside>

                {/* Selected Module Guide */}
                {activeModule && (
                  <article className="support-guide-card">
                    <div className="support-guide-head">
                      <div className="support-guide-title-wrap">
                        <span className="support-guide-icon" aria-hidden="true">
                          <Icon name={activeModule.icon} size={22} />
                        </span>
                        <div>
                          <span className="support-guide-audience">For {activeModule.audience}</span>
                          <h3>{activeModule.title}</h3>
                        </div>
                      </div>
                      {activeModule.quickLink && (
                        <Link className="button button-outline button-small" href={activeModule.quickLink.href}>
                          {activeModule.quickLink.label} <Icon name="arrow-up-right" size={14} />
                        </Link>
                      )}
                    </div>

                    <p className="support-guide-summary">{activeModule.summary}</p>

                    <div className="support-steps-block">
                      <h4>How it works</h4>
                      <ol className="support-steps-list">
                        {activeModule.steps.map((step, index) => (
                          <li key={step.title}>
                            <span className="support-step-num" aria-hidden="true">{index + 1}</span>
                            <div>
                              <strong>{step.title}</strong>
                              <p>{step.detail}</p>
                            </div>
                          </li>
                        ))}
                      </ol>
                    </div>

                    {activeModule.faqs.length > 0 && (
                      <div className="support-faq-block">
                        <h4>Common questions</h4>
                        <div className="support-faq-list">
                          {activeModule.faqs.map((faq, idx) => {
                            const faqKey = `${activeModule.id}-${idx}`;
                            const isOpen = openFaqKeys.includes(faqKey);
                            return (
                              <div key={faqKey} className={`support-faq-item${isOpen ? ' is-open' : ''}`}>
                                <button
                                  type="button"
                                  className="support-faq-trigger"
                                  aria-expanded={isOpen}
                                  onClick={() => toggleFaq(faqKey)}
                                >
                                  <span>{faq.q}</span>
                                  <span className="support-faq-plus" aria-hidden="true">{isOpen ? '−' : '+'}</span>
                                </button>
                                {isOpen && <p className="support-faq-answer">{faq.a}</p>}
                              </div>
                            );
                          })}
                        </div>
                      </div>
                    )}

                    <div className="support-guide-cta-strip">
                      <span>Still stuck with {activeModule.shortTitle.toLowerCase()}?</span>
                      <a
                        href="#contact-support"
                        className="text-link"
                        onClick={() => {
                          form.setData('subject', `Help with ${activeModule.shortTitle}`);
                        }}
                      >
                        Ask our support team →
                      </a>
                    </div>
                  </article>
                )}
              </div>
            )}
          </section>

          {/* Message Support Section */}
          <section className="support-contact-section" id="contact-support" aria-label="Contact Campus Store Support">
            <div className="support-contact-grid">
              <div className="support-contact-info">
                <span className="eyebrow">STILL NEED HELP?</span>
                <h2>Send us a message</h2>
                <p>
                  Didn’t find what you needed in the guides? Drop us a message here - our support team reads every request and replies through your email or preferred social handle.
                </p>

                <div className="support-info-cards">
                  <div className="support-info-card">
                    <span className="support-info-icon"><Icon name="message" size={18} /></span>
                    <div>
                      <strong>Direct support email</strong>
                      <a href={`mailto:${supportEmail}`}>{supportEmail}</a>
                    </div>
                  </div>
                  <div className="support-info-card">
                    <span className="support-info-icon"><Icon name="clock" size={18} /></span>
                    <div>
                      <strong>Fast campus response</strong>
                      <span>Most questions are answered within a few hours during the day.</span>
                    </div>
                  </div>
                  <div className="support-info-card">
                    <span className="support-info-icon"><Icon name="shield-check" size={18} /></span>
                    <div>
                      <strong>Order issue?</strong>
                      <span>Include your order number so we can look it up right away.</span>
                    </div>
                  </div>
                </div>
              </div>

              <div className="support-form-card">
                <form onSubmit={submitSupport} className="support-form-grid">
                  <label className="support-field">
                    Your name
                    <input
                      required
                      value={form.data.name}
                      onChange={(e) => form.setData('name', e.target.value)}
                      placeholder="Full name"
                      maxLength={120}
                    />
                    {form.errors.name && <small className="support-field-error">{form.errors.name}</small>}
                  </label>

                  <label className="support-field">
                    Email address
                    <input
                      type="email"
                      required
                      value={form.data.email}
                      onChange={(e) => form.setData('email', e.target.value)}
                      placeholder="you@example.com"
                      maxLength={160}
                    />
                    {form.errors.email && <small className="support-field-error">{form.errors.email}</small>}
                  </label>

                  <label className="support-field">
                    How should we reach you?
                    <select
                      value={form.data.contact_channel}
                      onChange={(e) => {
                        const nextChannel = e.target.value;
                        form.setData((prev) => ({
                          ...prev,
                          contact_channel: nextChannel,
                          contact_handle: nextChannel === 'whatsapp' ? sanitizePhoneInput(prev.contact_handle) : prev.contact_handle,
                        }));
                      }}
                    >
                      {contactChannels.map((ch) => (
                        <option key={ch.key} value={ch.key}>{ch.label}</option>
                      ))}
                    </select>
                  </label>

                  <label className="support-field">
                    {form.data.contact_channel === 'email' ? 'Extra contact note (optional)' : 'Your handle or number (optional)'}
                    <input
                      name={form.data.contact_channel === 'whatsapp' ? 'whatsapp_number' : 'contact_handle'}
                      {...(form.data.contact_channel === 'whatsapp' ? PHONE_INPUT_PROPS : { type: 'text', autoComplete: 'off' })}
                      value={form.data.contact_handle}
                      onChange={(e) => form.setData(
                        'contact_handle',
                        form.data.contact_channel === 'whatsapp' ? sanitizePhoneInput(e.target.value) : e.target.value,
                      )}
                      placeholder={CONTACT_PLACEHOLDERS[form.data.contact_channel] ?? 'Handle or phone number'}
                      maxLength={form.data.contact_channel === 'whatsapp' ? 24 : 120}
                    />
                  </label>

                  <label className="support-field">
                    What is this about?
                    <select
                      value={form.data.category}
                      onChange={(e) => form.setData('category', e.target.value)}
                    >
                      {categories.map((cat) => (
                        <option key={cat.key} value={cat.key}>{cat.label}</option>
                      ))}
                    </select>
                  </label>

                  <label className="support-field">
                    Order number <span>(optional)</span>
                    <input
                      value={form.data.order_number}
                      onChange={(e) => form.setData('order_number', e.target.value.toUpperCase())}
                      placeholder="e.g. CS-2026-0012"
                      maxLength={40}
                    />
                  </label>

                  <label className="support-field support-field--wide">
                    Subject
                    <input
                      required
                      value={form.data.subject}
                      onChange={(e) => form.setData('subject', e.target.value)}
                      placeholder="Short summary of what you need help with"
                      maxLength={160}
                    />
                    {form.errors.subject && <small className="support-field-error">{form.errors.subject}</small>}
                  </label>

                  <label className="support-field support-field--wide">
                    How can we help?
                    <textarea
                      required
                      rows={4}
                      value={form.data.message}
                      onChange={(e) => form.setData('message', e.target.value)}
                      placeholder="Explain what happened or what you’d like help with in your own words..."
                      maxLength={3000}
                    />
                    {form.errors.message && <small className="support-field-error">{form.errors.message}</small>}
                  </label>

                  <div className="support-form-actions support-field--wide">
                    <button type="submit" className="button button-dark" disabled={form.processing}>
                      {form.processing ? 'Sending message…' : 'Send message to support'}
                      <Icon name="arrow-right" size={15} />
                    </button>
                  </div>
                </form>
              </div>
            </div>
          </section>

          {/* Logged-in User's Recent Support Requests */}
          {user && recentTickets.length > 0 && (
            <section className="support-tickets-section" id="my-requests">
              <div className="support-section-head">
                <div>
                  <span className="eyebrow">YOUR SUPPORT HISTORY</span>
                  <h2>Your recent messages ({recentTickets.length})</h2>
                </div>
              </div>
              <div className="support-ticket-list">
                {recentTickets.map((ticket) => (
                  <article key={ticket.id} className="support-ticket-card">
                    <div className="support-ticket-top">
                      <div>
                        <code className="support-ticket-ref">{ticket.referenceCode}</code>
                        <span className="support-ticket-cat">{ticket.categoryLabel}</span>
                        {ticket.orderNumber && <span className="support-ticket-cat">Order {ticket.orderNumber}</span>}
                      </div>
                      <span className={`sub-status-pill${ticket.status === 'resolved' || ticket.status === 'closed' ? '' : ticket.status === 'in_progress' ? ' is-trial' : ' is-grace'}`}>
                        {ticketStatusLabel(ticket.status)}
                      </span>
                    </div>
                    <h3>{ticket.subject}</h3>
                    <p className="support-ticket-body">{ticket.message}</p>
                    <small className="support-ticket-date">Sent {formatDate(ticket.createdAt)}</small>
                    {ticket.adminReply && (
                      <div className="support-ticket-reply">
                        <strong>Campus Store Support replied{ticket.repliedAt ? ` · ${formatDate(ticket.repliedAt)}` : ''}:</strong>
                        <p>{ticket.adminReply}</p>
                      </div>
                    )}
                  </article>
                ))}
              </div>
            </section>
          )}
        </div>
      </section>
    </SiteLayout>
  );
}
