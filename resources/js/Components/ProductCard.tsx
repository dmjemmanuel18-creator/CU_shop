import { Link } from '@inertiajs/react';
import ProductArt from './ProductArt';
import Icon from './Icon';
import { formatNaira, productHref, storeHref } from '../lib/format';
import type { ProductPreview } from '../types';

interface ProductCardProps {
  product: ProductPreview;
  index: number;
  showCategory?: boolean;
  onAddToCart?: () => void;
  addToCartDisabled?: boolean;
}

export default function ProductCard({ product, index, showCategory = true, onAddToCart, addToCartDisabled = false }: ProductCardProps) {
  const detailHref = productHref(product.store.slug, product.slug, Boolean(product.store.isStandalone));

  return (
    <article className="market-product-card">
      <Link className="market-product-image" href={detailHref} aria-label={`View ${product.name}`}>
        <ProductArt variant={index} imageUrl={product.imageUrl} label={product.name}>
          <span className="product-card-arrow" aria-hidden="true">↗</span>
        </ProductArt>
      </Link>
      <div className="market-product-meta">
        {showCategory && <span>{product.store.category}</span>}
        {product.store.isStandalone ? (
          product.store.sellerProfileSlug ? (
            <Link href={`/sellers/${encodeURIComponent(product.store.sellerProfileSlug)}`}>
              {product.store.name}{product.store.verified && <span className="shopfront-product-verified"> · Verified</span>}
            </Link>
          ) : (
            <span>{product.store.name}{product.store.verified && <span className="shopfront-product-verified"> · Verified</span>}</span>
          )
        ) : (
          <Link href={storeHref(product.store.slug)}>{product.store.name}</Link>
        )}
        {product.isPreorder && <span className="promo-tag">Pre-order</span>}
        {product.promoTag && <span className="promo-tag">{product.promoTag}</span>}
      </div>
      <h3><Link href={detailHref}>{product.name}</Link></h3>
      <div className="market-price-row">
        <span className="market-price-stack">
          <b>{formatNaira(product.price)}</b>
          {product.originalPrice && product.originalPrice > product.price && (
            <s className="market-price-original">{formatNaira(product.originalPrice)}</s>
          )}
        </span>
        <span>{product.isPreorder ? (product.preorderDate ? `Pre-order · ${new Date(`${product.preorderDate}T00:00:00`).toLocaleDateString('en-NG', { day: 'numeric', month: 'short' })}` : 'Pre-order') : (product.stock > 0 ? 'In stock' : 'Ask seller')}</span>
      </div>
      {onAddToCart && <button type="button" className="market-product-add-to-cart" onClick={onAddToCart} disabled={addToCartDisabled}>
        <Icon name="shopping-bag" size={15} />{addToCartDisabled ? 'Out of stock' : 'Add to cart'}
      </button>}
    </article>
  );
}
