import type { CSSProperties } from 'react';

interface ShopArtworkProps {
  name: string;
  imageUrl?: string | null;
  logoUrl?: string | null;
  bannerStyle?: string | null;
  accentColor?: string | null;
}

export default function ShopArtwork({ name, imageUrl, logoUrl, bannerStyle = 'emerald', accentColor }: ShopArtworkProps) {
  const coverImage = '/images/shop-placeholder.svg';
  const brandLogo = '/images/campus-store-logo.png';
  const normalizedBanner = bannerStyle === 'night' || bannerStyle === 'paper' ? bannerStyle : 'emerald';
  const style = accentColor ? ({ '--shopfront-accent': accentColor } as CSSProperties) : undefined;

  return (
    <div
      className={`shop-art shopfront-cover--${normalizedBanner}${imageUrl ? '' : ' shop-art--empty'}`}
      style={style}
      role="img"
      aria-label={`${name} shop image`}
    >
      <img
        className="shop-art-cover"
        src={imageUrl || coverImage}
        alt=""
        onError={(event) => {
          event.currentTarget.onerror = null;
          event.currentTarget.src = coverImage;
        }}
      />
      <span className="shop-art-shade" aria-hidden="true" />
      <span className="shop-art-logo-slot">
        <img
          className="shop-art-logo"
          src={logoUrl || brandLogo}
          alt=""
          onError={(event) => {
            event.currentTarget.onerror = null;
            event.currentTarget.src = brandLogo;
          }}
        />
      </span>
    </div>
  );
}
