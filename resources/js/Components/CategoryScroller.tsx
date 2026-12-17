import { useRef } from 'react';
import { Link } from '@inertiajs/react';
import Icon from './Icon';
import type { IconName } from './Icon';

interface CategoryScrollerProps {
  categories: string[];
  categoryImages: Record<string, string>;
  selectedCategory: string;
  allLabel: string;
  allIcon?: IconName;
  ariaLabel: string;
  hrefForCategory: (category: string) => string;
}

export const categoryIcons: Record<string, IconName> = {
  Apparel: 'shirt',
  'Food & Snacks': 'basket',
  'Tech & Gadgets': 'laptop',
  'Books & Study': 'book',
  'Beauty & Care': 'sparkles',
  'Hostel & Essentials': 'package',
  'Campus Services': 'store',
};

export default function CategoryScroller({
  categories,
  categoryImages,
  selectedCategory,
  allLabel,
  allIcon = 'basket',
  ariaLabel,
  hrefForCategory,
}: CategoryScrollerProps) {
  const scroller = useRef<HTMLDivElement>(null);

  function scrollCategories() {
    const prefersReducedMotion = typeof window !== 'undefined' && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    scroller.current?.scrollBy({ left: scroller.current.clientWidth * 0.78, behavior: prefersReducedMotion ? 'auto' : 'smooth' });
  }

  const allCategoryImage = categoryImages[allLabel] ?? categoryImages['All finds'];

  return (
    <div className="catalog-category-shell">
      <div className="catalog-category-scroller" ref={scroller} role="group" aria-label={ariaLabel} tabIndex={0}>
        <Link
          className={`catalog-category-link${selectedCategory === '' ? ' is-active' : ''}`}
          href={hrefForCategory('')}
          aria-current={selectedCategory === '' ? 'true' : undefined}
        >
          <span className={`catalog-category-image catalog-category-image--${allIcon}`}>
            {allCategoryImage ? <img src={allCategoryImage} alt="" loading="lazy" /> : <Icon name={allIcon} size={27} />}
          </span>
          <span>{allLabel}</span>
        </Link>
        {categories.map((category) => {
          const icon = categoryIcons[category] ?? 'package';
          const image = categoryImages[category];

          return (
            <Link
              className={`catalog-category-link${selectedCategory === category ? ' is-active' : ''}`}
              href={hrefForCategory(category)}
              aria-current={selectedCategory === category ? 'true' : undefined}
              key={category}
            >
              <span className={`catalog-category-image catalog-category-image--${icon}`}>
                {image ? <img src={image} alt="" loading="lazy" /> : <Icon name={icon} size={27} />}
              </span>
              <span>{category}</span>
            </Link>
          );
        })}
      </div>
      <button className="catalog-category-next" type="button" aria-label="Scroll to more categories" onClick={scrollCategories}>
        <Icon name="arrow-right" size={18} />
      </button>
    </div>
  );
}
