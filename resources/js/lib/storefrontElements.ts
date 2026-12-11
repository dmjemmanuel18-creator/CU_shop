import type { CSSProperties } from 'react';

export type ElementAppearance = {
  color: string | null;
  backgroundColor: string | null;
  borderColor: string | null;
  fontSize: number | null;
  borderRadius: number | null;
  paddingX: number | null;
  paddingY: number | null;
  opacity: number | null;
  position: 'flow' | 'free' | null;
  x: number | null;
  y: number | null;
  zIndex: number | null;
  width: number | null;
  height: number | null;
  minWidth: number | null;
  maxWidth: number | null;
  minHeight: number | null;
  maxHeight: number | null;
  fontFamily: string | null;
  fontWeight: number | null;
  lineHeight: number | null;
  letterSpacing: number | null;
  wordSpacing: number | null;
  textAlign: string | null;
  textTransform: string | null;
  textDecoration: string | null;
  textShadow: string | null;
  borderWidth: number | null;
  borderStyle: string | null;
  boxShadow: string | null;
  marginX: number | null;
  marginY: number | null;
  gap: number | null;
  rotation: number | null;
  overflow: string | null;
  objectFit: string | null;
  display: string | null;
  boxSizing: string | null;
  flexDirection: string | null;
  justifyContent: string | null;
  alignItems: string | null;
  verticalAlign: string | null;
  whiteSpace: string | null;
  wordBreak: string | null;
  textOverflow: string | null;
  filter: string | null;
};

const boxShadows: Record<string, string> = {
  none: 'none',
  soft: '0 4px 16px #10203018',
  medium: '0 10px 28px #10203024',
  strong: '0 18px 42px #10203035',
};

const textShadows: Record<string, string> = {
  none: 'none',
  soft: '0 2px 8px #10203030',
  strong: '0 3px 12px #10203070',
};

const filters: Record<string, string> = {
  none: 'none',
  bright: 'brightness(1.12)',
  muted: 'saturate(.72)',
  grayscale: 'grayscale(1)',
};

export function elementCss(style?: Partial<ElementAppearance> | null): CSSProperties | undefined {
  if (!style) return undefined;
  return {
    color: style.color || undefined,
    backgroundColor: style.backgroundColor || undefined,
    borderColor: style.borderColor || undefined,
    fontSize: style.fontSize ? `${style.fontSize}px` : undefined,
    borderRadius: style.borderRadius !== null && style.borderRadius !== undefined ? `${style.borderRadius}px` : undefined,
    paddingInline: style.paddingX !== null && style.paddingX !== undefined ? `${style.paddingX}px` : undefined,
    paddingBlock: style.paddingY !== null && style.paddingY !== undefined ? `${style.paddingY}px` : undefined,
    opacity: style.opacity !== null && style.opacity !== undefined ? style.opacity / 100 : undefined,
    position: style.position === 'free' ? 'absolute' : undefined,
    left: style.position === 'free' ? `${style.x ?? 50}%` : undefined,
    top: style.position === 'free' ? `${style.y ?? 50}%` : undefined,
    zIndex: style.position === 'free' ? (style.zIndex ?? 20) : undefined,
    transform: style.position === 'free'
      ? `translate(-50%, -50%) rotate(${style.rotation ?? 0}deg)`
      : style.rotation ? `rotate(${style.rotation}deg)` : undefined,
    width: style.width !== null && style.width !== undefined ? `${style.width}px` : undefined,
    height: style.height !== null && style.height !== undefined ? `${style.height}px` : undefined,
    minWidth: style.minWidth !== null && style.minWidth !== undefined ? `${style.minWidth}px` : undefined,
    maxWidth: style.maxWidth !== null && style.maxWidth !== undefined ? `${style.maxWidth}px` : undefined,
    minHeight: style.minHeight !== null && style.minHeight !== undefined ? `${style.minHeight}px` : undefined,
    maxHeight: style.maxHeight !== null && style.maxHeight !== undefined ? `${style.maxHeight}px` : undefined,
    fontFamily: style.fontFamily || undefined,
    fontWeight: style.fontWeight ?? undefined,
    lineHeight: style.lineHeight ?? undefined,
    letterSpacing: style.letterSpacing !== null && style.letterSpacing !== undefined ? `${style.letterSpacing}px` : undefined,
    wordSpacing: style.wordSpacing !== null && style.wordSpacing !== undefined ? `${style.wordSpacing}px` : undefined,
    textAlign: style.textAlign || undefined,
    textTransform: style.textTransform || undefined,
    textDecoration: style.textDecoration || undefined,
    textShadow: style.textShadow ? textShadows[style.textShadow] : undefined,
    borderWidth: style.borderWidth !== null && style.borderWidth !== undefined ? `${style.borderWidth}px` : undefined,
    borderStyle: style.borderStyle || undefined,
    boxShadow: style.boxShadow ? boxShadows[style.boxShadow] : undefined,
    marginInline: style.marginX !== null && style.marginX !== undefined ? `${style.marginX}px` : undefined,
    marginBlock: style.marginY !== null && style.marginY !== undefined ? `${style.marginY}px` : undefined,
    gap: style.gap !== null && style.gap !== undefined ? `${style.gap}px` : undefined,
    overflow: style.overflow || undefined,
    objectFit: style.objectFit || undefined,
    display: style.display || undefined,
    boxSizing: style.boxSizing || undefined,
    flexDirection: style.flexDirection || undefined,
    justifyContent: style.justifyContent || undefined,
    alignItems: style.alignItems || undefined,
    verticalAlign: style.verticalAlign || undefined,
    whiteSpace: style.whiteSpace || undefined,
    wordBreak: style.wordBreak || undefined,
    textOverflow: style.textOverflow || undefined,
    filter: style.filter ? filters[style.filter] : undefined,
  } as CSSProperties;
}
