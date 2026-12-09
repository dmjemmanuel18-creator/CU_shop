import type { PropsWithChildren } from 'react';

interface ProductArtProps extends PropsWithChildren {
  variant: number;
  imageUrl?: string | null;
  label: string;
  className?: string;
}

export default function ProductArt({ variant, imageUrl, label, className = '', children }: ProductArtProps) {
  return (
    <div className={`product-art product-art--${variant % 4} ${className}`}>
      {imageUrl ? (
        <img src={imageUrl} alt={label} />
      ) : (
        <span className="art-disc" aria-hidden="true" />
      )}
      {children}
    </div>
  );
}
