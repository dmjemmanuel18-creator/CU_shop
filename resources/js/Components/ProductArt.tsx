import type { PropsWithChildren } from 'react';

interface ProductArtProps extends PropsWithChildren {
  variant: number;
  imageUrl?: string | null;
  label: string;
  caption?: string;
  className?: string;
}

export default function ProductArt({ variant, imageUrl, label, caption = 'FROM CU CAMPUS', className = '', children }: ProductArtProps) {
  const [firstLine, secondLine] = caption.split(' ');

  return (
    <div className={`product-art product-art--${variant % 4} ${className}`}>
      {imageUrl ? (
        <img src={imageUrl} alt={label} />
      ) : (
        <>
          <span className="art-disc" />
          <span className="art-label">{label.slice(0, 2).toUpperCase()}</span>
          <span className="art-caption">{firstLine}<br />{secondLine}</span>
        </>
      )}
      {children}
    </div>
  );
}
