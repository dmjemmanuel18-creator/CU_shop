import { evaluateContrast, suggestAccessibleTextColor } from '../lib/contrast';

export interface ContrastPair {
  label: string;
  fg: string;
  bg: string;
  onFix?: (suggestedHex: string) => void;
}

export default function ContrastGuardrail({
  pairs,
  heading = 'Readability check',
}: {
  pairs: ContrastPair[];
  heading?: string;
}) {
  const evaluated = pairs
    .map((pair) => ({
      ...pair,
      result: evaluateContrast(pair.fg, pair.bg),
    }))
    .filter((entry): entry is ContrastPair & { result: NonNullable<ReturnType<typeof evaluateContrast>> } => entry.result !== null);

  if (evaluated.length === 0) return null;

  const failingCount = evaluated.filter((entry) => !entry.result.passesAA).length;

  return (
    <div className={`shop-editor-contrast-box${failingCount > 0 ? ' has-warning' : ''}`}>
      <div className="shop-editor-contrast-head">
        <span>{heading}</span>
        <span className={`shop-editor-contrast-summary${failingCount > 0 ? ' is-warn' : ' is-pass'}`}>
          {failingCount > 0 ? `${failingCount} low contrast` : 'WCAG AA pass'}
        </span>
      </div>

      <div className="shop-editor-contrast-list">
        {evaluated.map((entry) => {
          const badgeClass = entry.result.passesAA
            ? 'is-pass'
            : entry.result.level === 'AA Large'
              ? 'is-warn'
              : 'is-fail';

          return (
            <div className="shop-editor-contrast-row" key={entry.label}>
              <span className="shop-editor-contrast-label">
                <i
                  className="shop-editor-contrast-swatch"
                  style={{ background: entry.bg, color: entry.fg }}
                  aria-hidden="true"
                >
                  Aa
                </i>
                <span>{entry.label}</span>
              </span>
              <span className="shop-editor-contrast-meta">
                <span className={`shop-editor-contrast-badge ${badgeClass}`}>
                  {entry.result.level} · {entry.result.formatted}
                </span>
                {!entry.result.passesAA && entry.onFix && (
                  <button
                    type="button"
                    className="shop-editor-contrast-fix"
                    aria-label={`Auto-fix contrast for ${entry.label}`}
                    onClick={() => entry.onFix?.(suggestAccessibleTextColor(entry.bg))}
                  >
                    Fix
                  </button>
                )}
              </span>
            </div>
          );
        })}
      </div>

      {failingCount > 0 && (
        <p className="shop-editor-contrast-alert" role="status" aria-live="polite">
          Pairs below 4.5:1 can be hard to read on campus phones. Adjust the colors or click Fix.
        </p>
      )}
    </div>
  );
}
