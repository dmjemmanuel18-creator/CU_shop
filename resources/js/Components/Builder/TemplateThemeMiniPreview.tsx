import type { PageThemeCategory, StoreStarterTemplate } from '../../lib/storeStarterTemplates';

interface TemplateThemeMiniPreviewProps {
  template: StoreStarterTemplate;
  pageCategory?: PageThemeCategory;
  compact?: boolean;
}

export default function TemplateThemeMiniPreview({
  template,
  pageCategory = 'home',
  compact = false,
}: TemplateThemeMiniPreviewProps) {
  const btnRadius = template.buttonRadius === 'sharp' ? 3 : template.buttonRadius === 'rounded' ? 6 : 999;
  const cardRadius = template.buttonRadius === 'sharp' ? 4 : 8;
  const cardShadow = template.cardStyle === 'elevated'
    ? '0 3px 8px rgba(15, 23, 42, .08)'
    : 'none';

  return (
    <div
      className={`builder-mini-mockup${compact ? ' is-compact' : ''}`}
      style={{
        background: template.backgroundColor,
        color: template.textColor,
        borderColor: template.borderColor,
      }}
      aria-hidden="true"
    >
      {/* Mini Header */}
      <div
        className={`builder-mini-header is-${template.headerVariant}`}
        style={{
          background: template.surfaceColor,
          borderColor: template.borderColor,
        }}
      >
        <span className="builder-mini-logo" style={{ background: template.accentColor }} />
        <div className="builder-mini-nav-links">
          {template.pages.slice(0, 4).map((pg, idx) => (
            <i
              key={pg.slug}
              style={{
                background: idx === 0 ? template.accentColor : template.mutedTextColor,
                opacity: idx === 0 ? 1 : 0.42,
              }}
            />
          ))}
        </div>
        <span
          className="builder-mini-cta"
          style={{ background: template.accentColor, borderRadius: btnRadius }}
        />
      </div>

      {/* Page-Specific Visual Body */}
      <div className="builder-mini-body">
        {pageCategory === 'home' && (
          <>
            <div
              className="builder-mini-hero"
              style={{
                background:
                  template.bannerStyle === 'night'
                    ? `linear-gradient(135deg, ${template.surfaceColor}, ${template.backgroundColor})`
                    : `linear-gradient(135deg, ${template.accentColor}1f, ${template.surfaceColor})`,
                borderColor: template.borderColor,
                borderRadius: cardRadius,
              }}
            >
              <div className="builder-mini-hero-lines">
                <i className="is-pill" style={{ background: template.accentColor, borderRadius: btnRadius }} />
                <b style={{ background: template.textColor }} />
                <span style={{ background: template.mutedTextColor }} />
              </div>
              <div
                className="builder-mini-hero-thumb"
                style={{
                  background: `${template.accentColor}30`,
                  borderColor: `${template.accentColor}55`,
                  borderRadius: cardRadius,
                }}
              />
            </div>
            <div className="builder-mini-cards-3">
              {[0, 1, 2].map((i) => (
                <div
                  key={i}
                  className="builder-mini-card"
                  style={{
                    background: template.surfaceColor,
                    borderColor: template.borderColor,
                    borderRadius: cardRadius,
                    boxShadow: cardShadow,
                  }}
                >
                  <div className="builder-mini-card-img" style={{ background: `${template.accentColor}${i === 0 ? '2e' : '1a'}` }} />
                  <b style={{ background: template.textColor }} />
                  <span style={{ background: template.accentColor }} />
                </div>
              ))}
            </div>
          </>
        )}

        {pageCategory === 'about' && (
          <>
            <div
              className="builder-mini-story-banner"
              style={{
                background: template.surfaceColor,
                borderColor: template.borderColor,
                borderRadius: cardRadius,
              }}
            >
              <i className="is-pill" style={{ background: template.accentColor, borderRadius: btnRadius }} />
              <b style={{ background: template.textColor }} />
              <span style={{ background: template.mutedTextColor }} />
            </div>
            <div className="builder-mini-cols-2">
              {[0, 1].map((i) => (
                <div
                  key={i}
                  className="builder-mini-col-box"
                  style={{
                    background: template.surfaceColor,
                    borderColor: template.borderColor,
                    borderRadius: cardRadius,
                    boxShadow: cardShadow,
                  }}
                >
                  <b style={{ background: template.textColor }} />
                  <span style={{ background: template.mutedTextColor }} />
                  <span className="is-short" style={{ background: template.mutedTextColor }} />
                </div>
              ))}
            </div>
          </>
        )}

        {pageCategory === 'menu' && (
          <div className="builder-mini-menu-rows">
            {[0, 1, 2, 3].map((i) => (
              <div
                key={i}
                className="builder-mini-menu-item"
                style={{
                  background: template.surfaceColor,
                  borderColor: template.borderColor,
                  borderRadius: cardRadius,
                }}
              >
                <span className="builder-mini-menu-sq" style={{ background: `${template.accentColor}26` }} />
                <div className="builder-mini-menu-lines">
                  <b style={{ background: template.textColor }} />
                  <span style={{ background: template.mutedTextColor }} />
                </div>
                <i style={{ background: template.accentColor, borderRadius: btnRadius }} />
              </div>
            ))}
          </div>
        )}

        {pageCategory === 'lookbook' && (
          <div className="builder-mini-masonry">
            <div
              className="builder-mini-photo is-tall"
              style={{ background: `${template.accentColor}2d`, borderColor: template.borderColor, borderRadius: cardRadius }}
            />
            <div className="builder-mini-masonry-stack">
              <div
                className="builder-mini-photo"
                style={{ background: template.surfaceColor, borderColor: template.borderColor, borderRadius: cardRadius }}
              />
              <div
                className="builder-mini-photo"
                style={{ background: `${template.accentColor}1c`, borderColor: template.borderColor, borderRadius: cardRadius }}
              />
            </div>
          </div>
        )}

        {pageCategory === 'deals' && (
          <>
            <div
              className="builder-mini-countdown"
              style={{
                background: `${template.accentColor}1a`,
                borderColor: `${template.accentColor}50`,
                borderRadius: cardRadius,
              }}
            >
              <b style={{ background: template.textColor }} />
              <div className="builder-mini-timer-boxes">
                {[0, 1, 2, 3].map((i) => (
                  <span key={i} style={{ background: template.surfaceColor, borderColor: template.borderColor }} />
                ))}
              </div>
            </div>
            <div className="builder-mini-cards-2">
              {[0, 1].map((i) => (
                <div
                  key={i}
                  className="builder-mini-coupon-row"
                  style={{
                    background: template.surfaceColor,
                    borderColor: template.accentColor,
                    borderRadius: cardRadius,
                  }}
                >
                  <b style={{ background: template.textColor }} />
                  <span style={{ background: template.accentColor, borderRadius: btnRadius }} />
                </div>
              ))}
            </div>
          </>
        )}

        {pageCategory === 'faq' && (
          <div className="builder-mini-faq-list">
            {[0, 1, 2].map((i) => (
              <div
                key={i}
                className={`builder-mini-faq-row${i === 0 ? ' is-open' : ''}`}
                style={{
                  background: template.surfaceColor,
                  borderColor: i === 0 ? template.accentColor : template.borderColor,
                  borderRadius: cardRadius,
                }}
              >
                <div className="builder-mini-faq-top">
                  <b style={{ background: template.textColor }} />
                  <i style={{ background: template.accentColor }} />
                </div>
                {i === 0 && <span style={{ background: template.mutedTextColor }} />}
              </div>
            ))}
          </div>
        )}
      </div>
    </div>
  );
}
