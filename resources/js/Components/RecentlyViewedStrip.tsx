import { useEffect, useState } from 'react';
import ProductCard from './ProductCard';
import { getRecentlyViewed } from '../lib/recentlyViewed';
import type { ProductPreview } from '../types';

export default function RecentlyViewedStrip() {
  const [items, setItems] = useState<ProductPreview[]>([]);

  useEffect(() => {
    setItems(getRecentlyViewed());
  }, []);

  if (items.length === 0) {
    return null;
  }

  return (
    <section className="campus-rail-section" aria-label="Recently viewed items">
      <div className="market-section-heading">
        <div>
          <span className="eyebrow">PICK UP WHERE YOU LEFT OFF</span>
          <h2>Recently viewed</h2>
        </div>
        <span className="result-count">{items.length} {items.length === 1 ? 'item' : 'items'}</span>
      </div>
      <div className="campus-product-rail">
        {items.map((product, index) => (
          <div className="campus-product-rail-item" key={`rv-${product.id}`}>
            <ProductCard product={product} index={index} />
          </div>
        ))}
      </div>
    </section>
  );
}
