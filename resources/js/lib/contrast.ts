export type ContrastLevel = 'AAA' | 'AA' | 'AA Large' | 'Low';

export interface ContrastEvaluation {
  ratio: number;
  formatted: string;
  level: ContrastLevel;
  passesAA: boolean;
}

export function parseHexColor(input: string): [number, number, number] | null {
  const cleaned = input.trim().replace(/^#/, '');
  if (/^[0-9a-f]{3}$/i.test(cleaned)) {
    const r = parseInt(cleaned[0] + cleaned[0], 16);
    const g = parseInt(cleaned[1] + cleaned[1], 16);
    const b = parseInt(cleaned[2] + cleaned[2], 16);
    return [r, g, b];
  }
  if (/^[0-9a-f]{6}$/i.test(cleaned)) {
    const r = parseInt(cleaned.slice(0, 2), 16);
    const g = parseInt(cleaned.slice(2, 4), 16);
    const b = parseInt(cleaned.slice(4, 6), 16);
    return [r, g, b];
  }
  return null;
}

function linearizeChannel(channel255: number): number {
  const srgb = channel255 / 255;
  return srgb <= 0.04045 ? srgb / 12.92 : ((srgb + 0.055) / 1.055) ** 2.4;
}

export function relativeLuminance(rgb: [number, number, number]): number {
  const [r, g, b] = rgb;
  return 0.2126 * linearizeChannel(r) + 0.7152 * linearizeChannel(g) + 0.0722 * linearizeChannel(b);
}

export function contrastRatio(foregroundHex: string, backgroundHex: string): number | null {
  const fg = parseHexColor(foregroundHex);
  const bg = parseHexColor(backgroundHex);
  if (!fg || !bg) return null;

  const l1 = relativeLuminance(fg);
  const l2 = relativeLuminance(bg);
  const lighter = Math.max(l1, l2);
  const darker = Math.min(l1, l2);
  return (lighter + 0.05) / (darker + 0.05);
}

export function evaluateContrast(foregroundHex: string, backgroundHex: string): ContrastEvaluation | null {
  const ratio = contrastRatio(foregroundHex, backgroundHex);
  if (ratio === null) return null;

  const level: ContrastLevel =
    ratio >= 7
      ? 'AAA'
      : ratio >= 4.5
        ? 'AA'
        : ratio >= 3
          ? 'AA Large'
          : 'Low';

  return {
    ratio,
    formatted: `${ratio.toFixed(1)}:1`,
    level,
    passesAA: ratio >= 4.5,
  };
}

export function suggestAccessibleTextColor(backgroundHex: string): string {
  const darkRatio = contrastRatio('#0f172a', backgroundHex) ?? 0;
  const lightRatio = contrastRatio('#ffffff', backgroundHex) ?? 0;
  return darkRatio >= lightRatio ? '#0f172a' : '#ffffff';
}
