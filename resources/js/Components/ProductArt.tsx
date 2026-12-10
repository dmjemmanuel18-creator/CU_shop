import type { PropsWithChildren } from 'react';

interface ProductArtProps extends PropsWithChildren {
  variant: number;
  imageUrl?: string | null;
  label: string;
  className?: string;
}

export default function ProductArt({ variant, imageUrl, label, className = '', children }: ProductArtProps) {
  const fallbackImage = '/images/product-placeholder.svg';

  return (
    <div className={`product-art product-art--${variant % 4} ${className}`}>
      <img
        src={imageUrl || fallbackImage}
        alt={imageUrl ? label : `Campus Store product placeholder for ${label}`}
        loading="lazy"
        onError={(event) => {
          event.currentTarget.onerror = null;
          event.currentTarget.src = fallbackImage;
        }}
      />
      {children}
    </div>
  );
}
