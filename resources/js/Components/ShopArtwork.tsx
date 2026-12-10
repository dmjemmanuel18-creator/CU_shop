interface ShopArtworkProps {
  name: string;
  imageUrl?: string | null;
  logoUrl?: string | null;
}

export default function ShopArtwork({ name, imageUrl, logoUrl }: ShopArtworkProps) {
  const coverImage = '/images/shop-placeholder.svg';
  const brandLogo = '/images/campus-store-logo.png';

  return (
    <div className={`shop-art${imageUrl ? '' : ' shop-art--empty'}`} role="img" aria-label={`${name} shop image`}>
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
