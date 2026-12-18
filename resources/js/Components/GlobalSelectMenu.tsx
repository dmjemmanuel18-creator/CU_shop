import { useCallback, useEffect, useLayoutEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';

type SelectItem =
  | { kind: 'group'; key: string; label: string }
  | {
      kind: 'option';
      key: string;
      index: number;
      value: string;
      label: string;
      disabled: boolean;
      selected: boolean;
    };

type MenuPosition = {
  top: number;
  left: number;
  width: number;
  maxHeight: number;
  placement: 'bottom' | 'top';
  align: 'left' | 'right';
};

type MenuState = {
  select: HTMLSelectElement;
  items: SelectItem[];
  multiple: boolean;
  activeIndex: number;
  position: MenuPosition;
  portalTarget: Element;
  openKey: number;
};

const VIEWPORT_MARGIN = 12;
const MENU_OFFSET = 8;
const MAX_MENU_HEIGHT = 320;
const MIN_MENU_WIDTH = 180;

function readSelectItems(select: HTMLSelectElement): SelectItem[] {
  const items: SelectItem[] = [];
  let optionIndex = 0;

  for (const child of Array.from(select.children)) {
    if (child.tagName === 'OPTGROUP') {
      const group = child as HTMLOptGroupElement;
      if (group.label) {
        items.push({
          kind: 'group',
          key: `g-${optionIndex}-${group.label}`,
          label: group.label,
        });
      }
      for (const sub of Array.from(group.children)) {
        if (sub.tagName === 'OPTION') {
          const opt = sub as HTMLOptionElement;
          items.push({
            kind: 'option',
            key: `o-${optionIndex}`,
            index: optionIndex,
            value: opt.value,
            label: opt.textContent?.trim() || opt.label || opt.value,
            disabled: Boolean(group.disabled || opt.disabled),
            selected: opt.selected,
          });
          optionIndex += 1;
        }
      }
    } else if (child.tagName === 'OPTION') {
      const opt = child as HTMLOptionElement;
      items.push({
        kind: 'option',
        key: `o-${optionIndex}`,
        index: optionIndex,
        value: opt.value,
        label: opt.textContent?.trim() || opt.label || opt.value,
        disabled: Boolean(opt.disabled),
        selected: opt.selected,
      });
      optionIndex += 1;
    }
  }

  return items;
}

function getOptionElements(select: HTMLSelectElement): HTMLOptionElement[] {
  return Array.from(select.options);
}

function computePosition(select: HTMLSelectElement, menuEl?: HTMLElement | null): MenuPosition {
  const rect = select.getBoundingClientRect();
  const vw = window.innerWidth;
  const vh = window.innerHeight;

  const estimatedWidth = menuEl
    ? Math.max(rect.width, Math.min(menuEl.offsetWidth || MIN_MENU_WIDTH, vw - VIEWPORT_MARGIN * 2))
    : Math.max(rect.width, MIN_MENU_WIDTH);
  const width = Math.min(Math.max(rect.width, estimatedWidth), vw - VIEWPORT_MARGIN * 2);

  const spaceBelow = Math.max(0, vh - rect.bottom - MENU_OFFSET - VIEWPORT_MARGIN);
  const spaceAbove = Math.max(0, rect.top - MENU_OFFSET - VIEWPORT_MARGIN);
  const estimatedHeight = menuEl ? Math.min(menuEl.scrollHeight + 12, MAX_MENU_HEIGHT) : MAX_MENU_HEIGHT;

  const openAbove = spaceBelow < Math.min(estimatedHeight, 220) && spaceAbove > spaceBelow;
  const placement: 'bottom' | 'top' = openAbove ? 'top' : 'bottom';
  const availableSpace = openAbove ? spaceAbove : spaceBelow;
  const maxHeight = Math.max(120, Math.min(MAX_MENU_HEIGHT, availableSpace));

  let left = rect.left;
  let align: 'left' | 'right' = 'left';

  if (rect.left + width > vw - VIEWPORT_MARGIN) {
    left = Math.max(VIEWPORT_MARGIN, rect.right - width);
    align = 'right';
  }
  if (left < VIEWPORT_MARGIN) {
    left = VIEWPORT_MARGIN;
  }

  const top = placement === 'bottom'
    ? rect.bottom + MENU_OFFSET
    : rect.top - MENU_OFFSET;

  return { top, left, width, maxHeight, placement, align };
}

function findNextEnabledIndex(items: SelectItem[], start: number, direction: 1 | -1): number {
  const options = items.filter((item): item is Extract<SelectItem, { kind: 'option' }> => item.kind === 'option');
  if (options.length === 0) return -1;

  const currentPos = options.findIndex((item) => item.index === start);
  let nextPos = currentPos === -1 ? (direction === 1 ? 0 : options.length - 1) : currentPos + direction;

  for (let step = 0; step < options.length; step += 1) {
    if (nextPos < 0) nextPos = options.length - 1;
    if (nextPos >= options.length) nextPos = 0;
    const candidate = options[nextPos];
    if (!candidate.disabled) {
      return candidate.index;
    }
    nextPos += direction;
  }

  return -1;
}

function findInitialActiveIndex(items: SelectItem[]): number {
  const selected = items.find(
    (item): item is Extract<SelectItem, { kind: 'option' }> => item.kind === 'option' && item.selected && !item.disabled,
  );
  if (selected) return selected.index;

  const firstEnabled = items.find(
    (item): item is Extract<SelectItem, { kind: 'option' }> => item.kind === 'option' && !item.disabled,
  );
  return firstEnabled ? firstEnabled.index : -1;
}

function setNativeSelectValue(select: HTMLSelectElement, nextValue: string) {
  const descriptor = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value');
  if (descriptor?.set) {
    descriptor.set.call(select, nextValue);
  } else {
    select.value = nextValue;
  }
  select.dispatchEvent(new Event('input', { bubbles: true }));
  select.dispatchEvent(new Event('change', { bubbles: true }));
}

function toggleMultipleOption(select: HTMLSelectElement, optionIndex: number) {
  const options = getOptionElements(select);
  const opt = options[optionIndex];
  if (!opt || opt.disabled) return;
  opt.selected = !opt.selected;
  select.dispatchEvent(new Event('input', { bubbles: true }));
  select.dispatchEvent(new Event('change', { bubbles: true }));
}

function isEnhanceableSelect(target: EventTarget | null): HTMLSelectElement | null {
  if (!(target instanceof HTMLSelectElement)) return null;
  if (target.disabled) return null;
  if (target.dataset.nativeSelect === 'true') return null;
  return target;
}

export default function GlobalSelectMenu() {
  const [menu, setMenu] = useState<MenuState | null>(null);
  const menuRef = useRef<HTMLDivElement | null>(null);
  const menuStateRef = useRef<MenuState | null>(null);
  const pointerHandledRef = useRef<HTMLSelectElement | null>(null);
  const typeaheadRef = useRef<{ buffer: string; timer: number | null }>({ buffer: '', timer: null });
  const openCounterRef = useRef(0);

  menuStateRef.current = menu;

  const closeMenu = useCallback((returnFocus = false) => {
    const current = menuStateRef.current;
    if (!current) return;
    current.select.removeAttribute('data-cu-select-open');
    current.select.removeAttribute('aria-activedescendant');
    current.select.setAttribute('aria-expanded', 'false');
    setMenu(null);
    if (returnFocus && current.select.isConnected) {
      current.select.focus();
    }
  }, []);

  const openMenu = useCallback((select: HTMLSelectElement, preferDirection?: 1 | -1) => {
    const current = menuStateRef.current;
    if (current && current.select !== select) {
      current.select.removeAttribute('data-cu-select-open');
      current.select.removeAttribute('aria-activedescendant');
      current.select.setAttribute('aria-expanded', 'false');
    }

    const items = readSelectItems(select);
    if (items.every((item) => item.kind !== 'option')) return;

    let activeIndex = findInitialActiveIndex(items);
    if (preferDirection) {
      activeIndex = findNextEnabledIndex(items, activeIndex, preferDirection);
    }

    const portalTarget = select.closest('dialog[open]') ?? document.body;
    openCounterRef.current += 1;

    select.setAttribute('data-cu-select-open', 'true');
    select.setAttribute('aria-expanded', 'true');
    if (activeIndex >= 0) {
      select.setAttribute('aria-activedescendant', `cu-select-opt-${activeIndex}`);
    }

    setMenu({
      select,
      items,
      multiple: select.multiple,
      activeIndex,
      position: computePosition(select),
      portalTarget,
      openKey: openCounterRef.current,
    });
  }, []);

  const commitOption = useCallback((select: HTMLSelectElement, optionIndex: number, multiple: boolean) => {
    if (multiple) {
      toggleMultipleOption(select, optionIndex);
      const updatedItems = readSelectItems(select);
      setMenu((prev) => (prev && prev.select === select ? { ...prev, items: updatedItems, activeIndex: optionIndex } : prev));
      return;
    }

    const options = getOptionElements(select);
    const opt = options[optionIndex];
    if (!opt || opt.disabled) return;

    if (select.value !== opt.value || !opt.selected) {
      setNativeSelectValue(select, opt.value);
    }
    closeMenu(true);
  }, [closeMenu]);

  useLayoutEffect(() => {
    if (!menu || !menuRef.current) return;
    const nextPos = computePosition(menu.select, menuRef.current);
    setMenu((prev) => {
      if (!prev || prev.openKey !== menu.openKey) return prev;
      if (
        prev.position.top === nextPos.top
        && prev.position.left === nextPos.left
        && prev.position.width === nextPos.width
        && prev.position.maxHeight === nextPos.maxHeight
        && prev.position.placement === nextPos.placement
      ) {
        return prev;
      }
      return { ...prev, position: nextPos };
    });
  }, [menu?.openKey]);

  useEffect(() => {
    if (!menu || !menuRef.current || menu.activeIndex < 0) return;
    const activeEl = menuRef.current.querySelector<HTMLElement>(`[data-option-index="${menu.activeIndex}"]`);
    activeEl?.scrollIntoView({ block: 'nearest' });
  }, [menu?.openKey, menu?.activeIndex]);

  useEffect(() => {
    const onPointerDown = (event: PointerEvent) => {
      if (event.button !== 0 && event.pointerType !== 'touch') return;
      const target = event.target as Node | null;

      if (menuRef.current && target && menuRef.current.contains(target)) {
        return;
      }

      const select = isEnhanceableSelect(event.target);
      if (select) {
        if (event.pointerType === 'mouse' || event.pointerType === 'pen') {
          pointerHandledRef.current = select;
          window.setTimeout(() => {
            if (pointerHandledRef.current === select) {
              pointerHandledRef.current = null;
            }
          }, 400);

          event.preventDefault();
          select.focus();
          if (menuStateRef.current?.select === select) {
            closeMenu(false);
          } else {
            openMenu(select);
          }
        }
        return;
      }

      if (menuStateRef.current) {
        closeMenu(false);
      }
    };

    const onMouseDown = (event: MouseEvent) => {
      if (event.button !== 0) return;
      const select = isEnhanceableSelect(event.target);
      if (select) {
        event.preventDefault();
      }
    };

    const onClick = (event: MouseEvent) => {
      const target = event.target as Node | null;
      if (menuRef.current && target && menuRef.current.contains(target)) {
        return;
      }

      const select = isEnhanceableSelect(event.target);
      if (!select) return;

      event.preventDefault();
      if (pointerHandledRef.current === select) {
        pointerHandledRef.current = null;
        return;
      }

      select.focus();
      if (menuStateRef.current?.select === select) {
        closeMenu(false);
      } else {
        openMenu(select);
      }
    };

    const onKeyDown = (event: KeyboardEvent) => {
      const current = menuStateRef.current;

      if (!current) {
        const select = isEnhanceableSelect(event.target);
        if (!select) return;
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp' || event.key === ' ' || event.key === 'Enter') {
          event.preventDefault();
          openMenu(select, event.key === 'ArrowDown' ? 1 : event.key === 'ArrowUp' ? -1 : undefined);
        }
        return;
      }

      if (event.key === 'Escape') {
        event.preventDefault();
        event.stopPropagation();
        closeMenu(true);
        return;
      }

      if (event.key === 'Tab') {
        closeMenu(false);
        return;
      }

      if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        event.stopPropagation();
        const dir = event.key === 'ArrowDown' ? 1 : -1;
        const nextIndex = findNextEnabledIndex(current.items, current.activeIndex, dir);
        if (nextIndex >= 0) {
          current.select.setAttribute('aria-activedescendant', `cu-select-opt-${nextIndex}`);
          setMenu((prev) => (prev ? { ...prev, activeIndex: nextIndex } : prev));
        }
        return;
      }

      if (event.key === 'Home' || event.key === 'End') {
        event.preventDefault();
        event.stopPropagation();
        const enabled = current.items.filter(
          (item): item is Extract<SelectItem, { kind: 'option' }> => item.kind === 'option' && !item.disabled,
        );
        const target = event.key === 'Home' ? enabled[0] : enabled[enabled.length - 1];
        if (target) {
          current.select.setAttribute('aria-activedescendant', `cu-select-opt-${target.index}`);
          setMenu((prev) => (prev ? { ...prev, activeIndex: target.index } : prev));
        }
        return;
      }

      if (event.key === 'Enter' || event.key === ' ') {
        event.preventDefault();
        event.stopPropagation();
        if (current.activeIndex >= 0) {
          commitOption(current.select, current.activeIndex, current.multiple);
        } else {
          closeMenu(true);
        }
        return;
      }

      if (event.key.length === 1 && !event.ctrlKey && !event.metaKey && !event.altKey) {
        const buffer = (typeaheadRef.current.buffer + event.key).toLowerCase();
        typeaheadRef.current.buffer = buffer;
        if (typeaheadRef.current.timer) {
          window.clearTimeout(typeaheadRef.current.timer);
        }
        typeaheadRef.current.timer = window.setTimeout(() => {
          typeaheadRef.current.buffer = '';
        }, 500);

        const match = current.items.find(
          (item): item is Extract<SelectItem, { kind: 'option' }> =>
            item.kind === 'option' && !item.disabled && item.label.toLowerCase().startsWith(buffer),
        );
        if (match) {
          event.preventDefault();
          current.select.setAttribute('aria-activedescendant', `cu-select-opt-${match.index}`);
          setMenu((prev) => (prev ? { ...prev, activeIndex: match.index } : prev));
        }
      }
    };

    const reposition = (event: Event) => {
      const current = menuStateRef.current;
      if (!current) return;
      if (event.type === 'scroll' && menuRef.current && event.target instanceof Node && menuRef.current.contains(event.target)) {
        return;
      }
      if (!current.select.isConnected) {
        closeMenu(false);
        return;
      }
      const rect = current.select.getBoundingClientRect();
      if (rect.bottom < 0 || rect.top > window.innerHeight || rect.width === 0) {
        closeMenu(false);
        return;
      }
      const nextPos = computePosition(current.select, menuRef.current);
      setMenu((prev) => (prev && prev.select === current.select ? { ...prev, position: nextPos } : prev));
    };

    const onNavigate = () => closeMenu(false);

    document.addEventListener('pointerdown', onPointerDown, true);
    document.addEventListener('mousedown', onMouseDown, true);
    document.addEventListener('click', onClick, true);
    window.addEventListener('keydown', onKeyDown, true);
    window.addEventListener('scroll', reposition, true);
    window.addEventListener('resize', reposition);
    document.addEventListener('inertia:navigate', onNavigate);

    return () => {
      document.removeEventListener('pointerdown', onPointerDown, true);
      document.removeEventListener('mousedown', onMouseDown, true);
      document.removeEventListener('click', onClick, true);
      window.removeEventListener('keydown', onKeyDown, true);
      window.removeEventListener('scroll', reposition, true);
      window.removeEventListener('resize', reposition);
      document.removeEventListener('inertia:navigate', onNavigate);
      if (typeaheadRef.current.timer) {
        window.clearTimeout(typeaheadRef.current.timer);
      }
    };
  }, [closeMenu, commitOption, openMenu]);

  if (!menu) return null;

  const isTop = menu.position.placement === 'top';
  const style: React.CSSProperties = {
    position: 'fixed',
    ...(isTop
      ? { bottom: `${Math.max(VIEWPORT_MARGIN, window.innerHeight - menu.position.top)}px` }
      : { top: `${menu.position.top}px` }),
    left: `${menu.position.left}px`,
    minWidth: `${menu.position.width}px`,
    maxWidth: `min(360px, calc(100vw - ${VIEWPORT_MARGIN * 2}px))`,
    maxHeight: `${menu.position.maxHeight}px`,
    transformOrigin: `${isTop ? 'bottom' : 'top'} ${menu.position.align}`,
  };

  return createPortal(
    <div
      key={menu.openKey}
      ref={menuRef}
      className={`cu-select-menu${isTop ? ' is-top' : ''}${menu.multiple ? ' is-multiple' : ''}`}
      role="listbox"
      aria-multiselectable={menu.multiple || undefined}
      style={style}
    >
      {menu.items.map((item) => {
        if (item.kind === 'group') {
          return (
            <div key={item.key} className="cu-select-group-label" role="presentation">
              {item.label}
            </div>
          );
        }

        const isActive = item.index === menu.activeIndex;

        return (
          <button
            key={item.key}
            id={`cu-select-opt-${item.index}`}
            type="button"
            role="option"
            data-option-index={item.index}
            aria-selected={item.selected}
            aria-disabled={item.disabled || undefined}
            disabled={item.disabled}
            className={`cu-select-option${item.selected ? ' is-selected' : ''}${isActive ? ' is-active' : ''}`}
            onMouseDown={(event) => {
              // Keep DOM focus on the native <select> so modal focus traps remain intact
              event.preventDefault();
            }}
            onMouseEnter={() => {
              if (!item.disabled) {
                menu.select.setAttribute('aria-activedescendant', `cu-select-opt-${item.index}`);
                setMenu((prev) => (prev ? { ...prev, activeIndex: item.index } : prev));
              }
            }}
            onClick={(event) => {
              event.preventDefault();
              event.stopPropagation();
              commitOption(menu.select, item.index, menu.multiple);
            }}
          >
            {menu.multiple && (
              <span className={`cu-select-check${item.selected ? ' is-checked' : ''}`} aria-hidden="true">
                {item.selected && (
                  <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="3.2" strokeLinecap="round" strokeLinejoin="round">
                    <path d="M20 6 9 17l-5-5" />
                  </svg>
                )}
              </span>
            )}
            <span className="cu-select-option-label">{item.label}</span>
            {!menu.multiple && item.selected && (
              <svg className="cu-select-option-tick" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                <path d="M20 6 9 17l-5-5" />
              </svg>
            )}
          </button>
        );
      })}
    </div>,
    menu.portalTarget,
  );
}
