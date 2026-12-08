import { Link } from '@inertiajs/react';
import ProductArt from './ProductArt';
import { formatNaira, storeHref } from '../lib/format';
import type { ProductPreview } from '../types';

interface ProductCardProps {
  product: ProductPreview;
  index: number;
  showCategory?: boolean;
}

export default function ProductCard({ product, index, showCategory = true }: ProductCardProps) {
  return (
    <article className="market-product-card">
      <Link className="market-product-image" href={storeHref(product.store.slug)} aria-label={`View ${product.name} from ${product.store.name}`}>
        <ProductArt variant={index} imageUrl={product.imageUrl} label={product.store.name} caption="FROM CU CAMPUS">
          <span className="product-card-arrow" aria-hidden="true">↗</span>
        </ProductArt>
      </Link>
      <div className="market-product-meta">{showCategory && <span>{product.store.category}</span>}<Link href={storeHref(product.store.slug)}>{product.store.name}</Link></div>
      <h3><Link href={storeHref(product.store.slug)}>{product.name}</Link></h3>
      <div className="market-price-row"><b>{formatNaira(product.price)}</b><span>{product.stock > 0 ? 'In stock' : 'Ask seller'}</span></div>
    </article>
  );
}
