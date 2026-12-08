interface ShopArtworkProps {
  name: string;
  imageUrl?: string | null;
  logoUrl?: string | null;
}

export default function ShopArtwork({ name, imageUrl, logoUrl }: ShopArtworkProps) {
  return (
    <div className={`shop-art${imageUrl ? '' : ' shop-art--empty'}`} role="img" aria-label={`${name} shop image`}>
      {imageUrl && <img className="shop-art-cover" src={imageUrl} alt="" />}
      {imageUrl && <span className="shop-art-shade" aria-hidden="true" />}
      <span className="shop-art-logo-slot">
        {logoUrl ? (
          <img className="shop-art-logo" src={logoUrl} alt="" />
        ) : (
          <svg className="shop-art-logo-placeholder" viewBox="0 0 32 32" aria-hidden="true">
            <path d="M5 13.5 7.8 5h16.4l2.8 8.5M4.5 14h23v13h-23zM10 27V18h7v9m5-9h2v3h-2z" />
            <path d="M4.5 14c0 2 1.3 3.5 3 3.5s3-1.5 3-3.5c0 2 1.3 3.5 3 3.5s3-1.5 3-3.5c0 2 1.3 3.5 3 3.5s3-1.5 3-3.5c0 2 1.3 3.5 3 3.5s3-1.5 3-3.5" />
          </svg>
        )}
      </span>
    </div>
  );
}
