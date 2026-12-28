export interface StarterColorPreset {
  key: string;
  label: string;
  description: string;
  accent_color: string;
  background_color: string;
  surface_color: string;
  text_color: string;
  muted_text_color: string;
  border_color: string;
}

export interface CuratedGoogleFont {
  name: string;
  category: string;
  stack: string;
  googleParam: string | null;
}

export interface FontPairing {
  key: string;
  label: string;
  vibe: string;
  headingFont: string;
  bodyFont: string;
}

export const DEFAULT_GOOGLE_FONTS: CuratedGoogleFont[] = [
  { name: 'Manrope', category: 'Sans-serif', stack: "'Manrope', sans-serif", googleParam: null },
  { name: 'DM Sans', category: 'Sans-serif', stack: "'DM Sans', sans-serif", googleParam: null },
  { name: 'Inter', category: 'Sans-serif', stack: "'Inter', sans-serif", googleParam: 'Inter:wght@400;500;600;700;800' },
  { name: 'Plus Jakarta Sans', category: 'Sans-serif', stack: "'Plus Jakarta Sans', sans-serif", googleParam: 'Plus+Jakarta+Sans:wght@400;500;600;700;800' },
  { name: 'Outfit', category: 'Display Sans', stack: "'Outfit', sans-serif", googleParam: 'Outfit:wght@400;500;600;700;800' },
  { name: 'Space Grotesk', category: 'Tech Display', stack: "'Space Grotesk', sans-serif", googleParam: 'Space+Grotesk:wght@400;500;600;700' },
  { name: 'Syne', category: 'Editorial Display', stack: "'Syne', sans-serif", googleParam: 'Syne:wght@500;600;700;800' },
  { name: 'Sora', category: 'Modern Sans', stack: "'Sora', sans-serif", googleParam: 'Sora:wght@400;500;600;700;800' },
  { name: 'Poppins', category: 'Geometric Sans', stack: "'Poppins', sans-serif", googleParam: 'Poppins:wght@400;500;600;700;800' },
  { name: 'Montserrat', category: 'Geometric Sans', stack: "'Montserrat', sans-serif", googleParam: 'Montserrat:wght@400;500;600;700;800' },
  { name: 'Rubik', category: 'Friendly Sans', stack: "'Rubik', sans-serif", googleParam: 'Rubik:wght@400;500;600;700;800' },
  { name: 'Playfair Display', category: 'Editorial Serif', stack: "'Playfair Display', Georgia, serif", googleParam: 'Playfair+Display:wght@500;600;700;800' },
  { name: 'Fraunces', category: 'Warm Serif', stack: "'Fraunces', Georgia, serif", googleParam: 'Fraunces:opsz,wght@9..144,500;9..144,600;9..144,700;9..144,800' },
  { name: 'Cormorant Garamond', category: 'Luxury Serif', stack: "'Cormorant Garamond', Georgia, serif", googleParam: 'Cormorant+Garamond:wght@500;600;700' },
  { name: 'Lora', category: 'Readable Serif', stack: "'Lora', Georgia, serif", googleParam: 'Lora:wght@400;500;600;700' },
  { name: 'Libre Baskerville', category: 'Classic Serif', stack: "'Libre Baskerville', Georgia, serif", googleParam: 'Libre+Baskerville:wght@400;700' },
];

export function resolveFontStack(
  fontName: string | null | undefined,
  fallback = "'DM Sans', sans-serif",
  catalog: CuratedGoogleFont[] = DEFAULT_GOOGLE_FONTS,
): string {
  if (!fontName) return fallback;
  const exact = catalog.find((item) => item.name === fontName || item.stack === fontName);
  return exact ? exact.stack : fallback;
}

export function buildGoogleFontsUrl(
  candidates: (string | null | undefined)[],
  catalog: CuratedGoogleFont[] = DEFAULT_GOOGLE_FONTS,
): string | null {
  const params = new Set<string>();
  for (const raw of candidates) {
    if (!raw || !raw.trim()) continue;
    const trimmed = raw.trim();
    for (const font of catalog) {
      if (font.name === trimmed || font.stack === trimmed || trimmed.includes(font.name)) {
        if (font.googleParam) params.add(font.googleParam);
      }
    }
  }
  if (params.size === 0) return null;
  const query = [...params].map((family) => `family=${family}`).join('&');
  return `https://fonts.googleapis.com/css2?${query}&display=swap`;
}
