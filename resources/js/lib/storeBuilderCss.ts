import type {
  BlockStyleLayer,
  BuilderBreakpoint,
  BuilderNode,
  BuilderPageTree,
  BuilderThemeConfig,
} from './storeBuilderTypes';
import { resolveFontStack } from './storeThemeCatalog';

const BOX_SHADOWS: Record<string, string> = {
  none: 'none',
  soft: '0 6px 20px rgba(15, 23, 42, 0.08)',
  medium: '0 14px 34px rgba(15, 23, 42, 0.14)',
  strong: '0 22px 50px rgba(15, 23, 42, 0.24)',
};

const TEXT_SHADOWS: Record<string, string> = {
  none: 'none',
  soft: '0 2px 8px rgba(15, 23, 42, 0.24)',
  strong: '0 4px 14px rgba(15, 23, 42, 0.56)',
};

const FILTERS: Record<string, string> = {
  none: 'none',
  bright: 'brightness(1.12)',
  muted: 'saturate(0.74)',
  grayscale: 'grayscale(1)',
};

function hexToRgba(hex: string, alphaPercent: number): string {
  const clean = hex.replace('#', '');
  if (clean.length < 6) return `rgba(15, 23, 42, ${alphaPercent / 100})`;
  const r = parseInt(clean.slice(0, 2), 16);
  const g = parseInt(clean.slice(2, 4), 16);
  const b = parseInt(clean.slice(4, 6), 16);
  const a = Math.max(0, Math.min(1, alphaPercent / 100));
  return `rgba(${r}, ${g}, ${b}, ${a.toFixed(2)})`;
}

function compileStyleLayerDeclarations(layer?: BlockStyleLayer | null): string[] {
  if (!layer) return [];
  const decls: string[] = [];

  if (layer.hidden === true) {
    decls.push('display: none !important;');
    return decls;
  }

  if (layer.color) decls.push(`color: ${layer.color};`);
  if (layer.textColor) {
    decls.push(`--shopfront-text: ${layer.textColor};`);
    if (!layer.color) decls.push(`color: ${layer.textColor};`);
  }
  if (layer.surfaceColor) decls.push(`--shopfront-surface: ${layer.surfaceColor};`);
  if (layer.accentColor) decls.push(`--shopfront-accent: ${layer.accentColor};`);
  if (layer.borderColor) {
    decls.push(`--shopfront-border: ${layer.borderColor};`);
    decls.push(`border-color: ${layer.borderColor};`);
  }

  if (layer.backgroundColor) {
    decls.push(`--shopfront-background: ${layer.backgroundColor};`);
    decls.push(`background-color: ${layer.backgroundColor};`);
  }

  const bgLayers: string[] = [];
  if (layer.backgroundImageUrl) {
    const overlayOpacity = layer.backgroundOverlayOpacity ?? 45;
    if (overlayOpacity > 0) {
      const overlayHex = layer.backgroundOverlayColor || '#0F172A';
      const rgba = hexToRgba(overlayHex, overlayOpacity);
      bgLayers.push(`linear-gradient(${rgba}, ${rgba})`);
    }
    const safeUrl = layer.backgroundImageUrl.replace(/["'()\\]/g, '');
    bgLayers.push(`url("${safeUrl}")`);
    const fx = layer.backgroundFocalX ?? 50;
    const fy = layer.backgroundFocalY ?? 50;
    decls.push(`background-position: ${fx}% ${fy}%;`);
    decls.push('background-size: cover;');
    decls.push('background-repeat: no-repeat;');
  } else if (layer.backgroundGradient) {
    bgLayers.push(layer.backgroundGradient);
  }

  if (bgLayers.length > 0) {
    decls.push(`background-image: ${bgLayers.join(', ')};`);
  }

  if (layer.fontFamily) {
    const stack = resolveFontStack(layer.fontFamily, layer.fontFamily);
    decls.push(`font-family: ${stack};`);
  }
  if (layer.fontSize !== null && layer.fontSize !== undefined) decls.push(`font-size: ${layer.fontSize}px;`);
  if (layer.fontWeight !== null && layer.fontWeight !== undefined) decls.push(`font-weight: ${layer.fontWeight};`);
  if (layer.lineHeight !== null && layer.lineHeight !== undefined) decls.push(`line-height: ${layer.lineHeight};`);
  if (layer.letterSpacing !== null && layer.letterSpacing !== undefined) decls.push(`letter-spacing: ${layer.letterSpacing}px;`);
  if (layer.wordSpacing !== null && layer.wordSpacing !== undefined) decls.push(`word-spacing: ${layer.wordSpacing}px;`);
  if (layer.textAlign) decls.push(`text-align: ${layer.textAlign};`);
  if (layer.textTransform) decls.push(`text-transform: ${layer.textTransform};`);
  if (layer.textDecoration) decls.push(`text-decoration: ${layer.textDecoration};`);
  if (layer.textShadow && TEXT_SHADOWS[layer.textShadow]) decls.push(`text-shadow: ${TEXT_SHADOWS[layer.textShadow]};`);

  if (layer.borderRadius !== null && layer.borderRadius !== undefined) decls.push(`border-radius: ${layer.borderRadius}px;`);
  if (layer.borderWidth !== null && layer.borderWidth !== undefined) decls.push(`border-width: ${layer.borderWidth}px;`);
  if (layer.borderStyle) decls.push(`border-style: ${layer.borderStyle};`);
  if (layer.boxShadow && BOX_SHADOWS[layer.boxShadow]) decls.push(`box-shadow: ${BOX_SHADOWS[layer.boxShadow]};`);

  if (layer.paddingX !== null && layer.paddingX !== undefined) decls.push(`padding-inline: ${layer.paddingX}px;`);
  if (layer.paddingY !== null && layer.paddingY !== undefined) decls.push(`padding-block: ${layer.paddingY}px;`);
  if (layer.paddingTop !== null && layer.paddingTop !== undefined) decls.push(`padding-top: ${layer.paddingTop}px;`);
  if (layer.paddingRight !== null && layer.paddingRight !== undefined) decls.push(`padding-right: ${layer.paddingRight}px;`);
  if (layer.paddingBottom !== null && layer.paddingBottom !== undefined) decls.push(`padding-bottom: ${layer.paddingBottom}px;`);
  if (layer.paddingLeft !== null && layer.paddingLeft !== undefined) decls.push(`padding-left: ${layer.paddingLeft}px;`);

  if (layer.marginX !== null && layer.marginX !== undefined) decls.push(`margin-inline: ${layer.marginX}px;`);
  if (layer.marginY !== null && layer.marginY !== undefined) decls.push(`margin-block: ${layer.marginY}px;`);
  if (layer.marginTop !== null && layer.marginTop !== undefined) decls.push(`margin-top: ${layer.marginTop}px;`);
  if (layer.marginBottom !== null && layer.marginBottom !== undefined) decls.push(`margin-bottom: ${layer.marginBottom}px;`);

  if (layer.gap !== null && layer.gap !== undefined) decls.push(`gap: ${layer.gap}px;`);
  if (layer.columnGap !== null && layer.columnGap !== undefined) decls.push(`column-gap: ${layer.columnGap}px;`);
  if (layer.rowGap !== null && layer.rowGap !== undefined) decls.push(`row-gap: ${layer.rowGap}px;`);

  if (layer.width !== null && layer.width !== undefined) decls.push(`width: ${layer.width}px;`);
  if (layer.height !== null && layer.height !== undefined) decls.push(`height: ${layer.height}px;`);
  if (layer.minWidth !== null && layer.minWidth !== undefined) decls.push(`min-width: ${layer.minWidth}px;`);
  if (layer.maxWidth !== null && layer.maxWidth !== undefined) decls.push(`max-width: min(100%, ${layer.maxWidth}px);`);
  if (layer.minHeight !== null && layer.minHeight !== undefined) decls.push(`min-height: ${layer.minHeight}px;`);
  if (layer.maxHeight !== null && layer.maxHeight !== undefined) decls.push(`max-height: ${layer.maxHeight}px;`);

  if (layer.opacity !== null && layer.opacity !== undefined) decls.push(`opacity: ${(layer.opacity / 100).toFixed(2)};`);
  if (layer.filter && FILTERS[layer.filter]) decls.push(`filter: ${FILTERS[layer.filter]};`);
  if (layer.overflow) decls.push(`overflow: ${layer.overflow};`);
  if (layer.objectFit) decls.push(`object-fit: ${layer.objectFit};`);
  if (layer.display) decls.push(`display: ${layer.display};`);
  if (layer.boxSizing) decls.push(`box-sizing: ${layer.boxSizing};`);
  if (layer.flexDirection) decls.push(`flex-direction: ${layer.flexDirection};`);
  if (layer.justifyContent) decls.push(`justify-content: ${layer.justifyContent};`);
  if (layer.alignItems) decls.push(`align-items: ${layer.alignItems};`);

  if (layer.position === 'free') {
    decls.push('position: absolute !important;');
    decls.push(`left: ${layer.x ?? 50}%;`);
    decls.push(`top: ${layer.y ?? 50}%;`);
    decls.push(`z-index: ${layer.zIndex ?? 25};`);
    decls.push(`transform: translate(-50%, -50%) rotate(${layer.rotation ?? 0}deg);`);
  } else if (layer.rotation) {
    decls.push(`transform: rotate(${layer.rotation}deg);`);
  }

  return decls;
}

function compileHoverDeclarations(layer?: BlockStyleLayer | null): string[] {
  if (!layer) return [];
  const decls = compileStyleLayerDeclarations(layer);
  if (layer.hoverBackgroundColor) decls.push(`background-color: ${layer.hoverBackgroundColor};`);
  if (layer.hoverTextColor) decls.push(`color: ${layer.hoverTextColor};`);
  if (layer.hoverLift === 'subtle') decls.push('transform: translateY(-2px);');
  if (layer.hoverLift === 'lift') decls.push('transform: translateY(-5px);');
  return decls;
}

function mergeLayersForPreview(
  layers: { base?: BlockStyleLayer; tablet?: BlockStyleLayer; mobile?: BlockStyleLayer } | undefined,
  breakpoint: BuilderBreakpoint,
): BlockStyleLayer {
  if (!layers) return {};
  if (breakpoint === 'desktop') return { ...(layers.base ?? {}) };
  if (breakpoint === 'tablet') return { ...(layers.base ?? {}), ...(layers.tablet ?? {}) };
  return { ...(layers.base ?? {}), ...(layers.tablet ?? {}), ...(layers.mobile ?? {}) };
}

export function compileBuilderScopedCss(
  tree: BuilderPageTree | null | undefined,
  theme?: Partial<BuilderThemeConfig> | null,
  editorPreview = false,
  previewBreakpoint: BuilderBreakpoint = 'desktop',
): string {
  if (!tree?.nodes?.length && !theme) return '';

  const baseRules: string[] = [];
  const hoverRules: string[] = [];
  const tabletRules: string[] = [];
  const mobileRules: string[] = [];
  const desktopOnlyHide: string[] = [];

  if (theme) {
    const themeVars: string[] = [];
    if (theme.headingFont) {
      themeVars.push(`--display: ${resolveFontStack(theme.headingFont, "'Manrope', sans-serif")};`);
    }
    if (theme.bodyFont) {
      themeVars.push(`--sans: ${resolveFontStack(theme.bodyFont, "'DM Sans', sans-serif")};`);
      themeVars.push(`font-family: ${resolveFontStack(theme.bodyFont, "'DM Sans', sans-serif")};`);
    }
    if (theme.buttonRadius) {
      const btnRad = theme.buttonRadius === 'sharp' ? '8px' : theme.buttonRadius === 'rounded' ? '14px' : '999px';
      themeVars.push(`--shopfront-btn-radius: ${btnRad};`);
    }
    if (theme.containerWidth) {
      const maxW = theme.containerWidth === 'narrow' ? '1040px' : theme.containerWidth === 'wide' ? '1380px' : '1200px';
      themeVars.push(`--shopfront-shell-max: ${maxW};`);
    }
    if (themeVars.length) {
      baseRules.push(`.shopfront-page, .site-header--storefront, .shopfront-site-footer { ${themeVars.join(' ')} }`);
    }
    if (theme.buttonRadius) {
      baseRules.push(`.shopfront-page .button, .shopfront-page .shopfront-product-cta, .shopfront-page .builder-v2-btn { border-radius: var(--shopfront-btn-radius, 999px); }`);
    }
    if (theme.cardStyle === 'flat') {
      baseRules.push(`.shopfront-page .shopfront-product-card, .shopfront-page .builder-v2-card { box-shadow: none; border-color: transparent; }`);
    } else if (theme.cardStyle === 'bordered') {
      baseRules.push(`.shopfront-page .shopfront-product-card, .shopfront-page .builder-v2-card { box-shadow: none; border-width: 1px; border-style: solid; }`);
    } else if (theme.cardStyle === 'glass') {
      baseRules.push(`.shopfront-page .shopfront-product-card, .shopfront-page .builder-v2-card { backdrop-filter: blur(12px); background: color-mix(in srgb, var(--shopfront-surface, #fff) 82%, transparent); }`);
    }
  }

  const walk = (nodes: BuilderNode[]) => {
    for (const node of nodes) {
      const sel = `[data-blk="${node.id}"]`;

      if (editorPreview) {
        // In editorPreview, resolve styles & visibility deterministically for the selected toolbar breakpoint
        // so narrower desktop iframes (e.g. ~800px on a laptop) never misfire tablet media queries or fail to hide!
        if (!node.visibility[previewBreakpoint]) {
          baseRules.push(`${sel} { display: none !important; }`);
        } else {
          const merged = mergeLayersForPreview(node.style, previewBreakpoint);
          const decls = compileStyleLayerDeclarations(merged);
          if (decls.length) baseRules.push(`${sel} { ${decls.join(' ')} }`);
        }

        const baseHoverDecls = [
          ...compileHoverDeclarations(node.style?.hover),
          ...compileHoverDeclarations(
            node.style?.base?.hoverBackgroundColor || node.style?.base?.hoverTextColor || node.style?.base?.hoverLift
              ? {
                  hoverBackgroundColor: node.style.base.hoverBackgroundColor,
                  hoverTextColor: node.style.base.hoverTextColor,
                  hoverLift: node.style.base.hoverLift,
                }
              : null,
          ),
        ];
        if (baseHoverDecls.length) hoverRules.push(`${sel}:hover { ${baseHoverDecls.join(' ')} }`);

        if (node.partStyles) {
          for (const [partKey, layers] of Object.entries(node.partStyles)) {
            const partSel = `${sel} [data-part="${partKey}"]`;
            const mergedPart = mergeLayersForPreview(layers, previewBreakpoint);
            const pDecls = compileStyleLayerDeclarations(mergedPart);
            if (pDecls.length) baseRules.push(`${partSel} { ${pDecls.join(' ')} }`);
            const pHover = compileHoverDeclarations(layers.hover);
            if (pHover.length) hoverRules.push(`${partSel}:hover { ${pHover.join(' ')} }`);
          }
        }
      } else {
        const baseDecls = compileStyleLayerDeclarations(node.style?.base);
        if (baseDecls.length) baseRules.push(`${sel} { ${baseDecls.join(' ')} }`);

        const baseHoverDecls = [
          ...compileHoverDeclarations(node.style?.hover),
          ...compileHoverDeclarations(
            node.style?.base?.hoverBackgroundColor || node.style?.base?.hoverTextColor || node.style?.base?.hoverLift
              ? {
                  hoverBackgroundColor: node.style.base.hoverBackgroundColor,
                  hoverTextColor: node.style.base.hoverTextColor,
                  hoverLift: node.style.base.hoverLift,
                }
              : null,
          ),
        ];
        if (baseHoverDecls.length) hoverRules.push(`${sel}:hover { ${baseHoverDecls.join(' ')} }`);

        const tabDecls = compileStyleLayerDeclarations(node.style?.tablet);
        if (tabDecls.length) tabletRules.push(`${sel} { ${tabDecls.join(' ')} }`);

        const mobDecls = compileStyleLayerDeclarations(node.style?.mobile);
        if (mobDecls.length) mobileRules.push(`${sel} { ${mobDecls.join(' ')} }`);

        if (node.partStyles) {
          for (const [partKey, layers] of Object.entries(node.partStyles)) {
            const partSel = `${sel} [data-part="${partKey}"]`;
            const pBase = compileStyleLayerDeclarations(layers.base);
            if (pBase.length) baseRules.push(`${partSel} { ${pBase.join(' ')} }`);
            const pHover = compileHoverDeclarations(layers.hover);
            if (pHover.length) hoverRules.push(`${partSel}:hover { ${pHover.join(' ')} }`);
            const pTab = compileStyleLayerDeclarations(layers.tablet);
            if (pTab.length) tabletRules.push(`${partSel} { ${pTab.join(' ')} }`);
            const pMob = compileStyleLayerDeclarations(layers.mobile);
            if (pMob.length) mobileRules.push(`${partSel} { ${pMob.join(' ')} }`);
          }
        }

        if (!node.visibility.desktop) {
          desktopOnlyHide.push(`${sel} { display: none !important; }`);
        }
        if (!node.visibility.tablet) {
          tabletRules.push(`@media (min-width: 641px) { ${sel} { display: none !important; } }`);
        }
        if (!node.visibility.mobile) {
          mobileRules.push(`${sel} { display: none !important; }`);
        }
      }

      if (node.children?.length) walk(node.children);
    }
  };

  if (tree?.nodes?.length) {
    walk(tree.nodes);
  }

  const chunks: string[] = [...baseRules, ...hoverRules];
  if (!editorPreview) {
    if (desktopOnlyHide.length) {
      chunks.push(`@media (min-width: 1025px) {\n  ${desktopOnlyHide.join('\n  ')}\n}`);
    }
    if (tabletRules.length) {
      chunks.push(`@media (max-width: 1024px) {\n  ${tabletRules.join('\n  ')}\n}`);
    }
    if (mobileRules.length) {
      chunks.push(`@media (max-width: 640px) {\n  ${mobileRules.join('\n  ')}\n}`);
    }
  }

  return chunks.join('\n').replace(/<\/style/gi, '<\\/style');
}

export function collectFontsFromBuilder(
  tree: BuilderPageTree | null | undefined,
  theme?: Partial<BuilderThemeConfig> | null,
): string[] {
  const fonts = new Set<string>();
  if (theme?.headingFont) fonts.add(theme.headingFont);
  if (theme?.bodyFont) fonts.add(theme.bodyFont);

  const walk = (nodes: BuilderNode[]) => {
    for (const node of nodes) {
      for (const layer of [node.style?.base, node.style?.tablet, node.style?.mobile]) {
        if (layer?.fontFamily) fonts.add(layer.fontFamily);
      }
      if (node.partStyles) {
        for (const layers of Object.values(node.partStyles)) {
          for (const layer of [layers.base, layers.tablet, layers.mobile]) {
            if (layer?.fontFamily) fonts.add(layer.fontFamily);
          }
        }
      }
      if (node.children?.length) walk(node.children);
    }
  };

  if (tree?.nodes?.length) walk(tree.nodes);
  return [...fonts];
}
