import { useRef, useState } from 'react';
import type { MouseEvent as ReactMouseEvent } from 'react';
import { prepareProductImage, PRODUCT_IMAGE_ACCEPT } from '../../lib/imageUpload';
import type { BuilderMediaAsset, BuilderMediaQuota } from '../../lib/storeBuilderTypes';

interface MediaLibraryModalProps {
  storeSlug: string;
  csrfToken: string;
  assets: BuilderMediaAsset[];
  quota: BuilderMediaQuota;
  folders: Record<string, string>;
  defaultFolder?: string;
  selectionTitle?: string;
  onSelect?: (asset: BuilderMediaAsset) => void;
  onAssetsChange: (assets: BuilderMediaAsset[], quota?: BuilderMediaQuota) => void;
  onClose: () => void;
}

function formatBytes(bytes: number): string {
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
  return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

export default function MediaLibraryModal({
  storeSlug,
  csrfToken,
  assets,
  quota,
  folders,
  defaultFolder = 'all',
  selectionTitle,
  onSelect,
  onAssetsChange,
  onClose,
}: MediaLibraryModalProps) {
  const [activeFolder, setActiveFolder] = useState<string>(defaultFolder);
  const [uploadFolder, setUploadFolder] = useState<string>(defaultFolder === 'all' ? 'general' : defaultFolder);
  const [search, setSearch] = useState('');
  const [selectedId, setSelectedId] = useState<number | null>(assets[0]?.id ?? null);
  const [uploading, setUploading] = useState(false);
  const [savingMeta, setSavingMeta] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const fileInputRef = useRef<HTMLInputElement | null>(null);

  const selectedAsset = assets.find((a) => a.id === selectedId) ?? null;

  const filteredAssets = assets.filter((asset) => {
    if (activeFolder !== 'all' && asset.folder !== activeFolder) return false;
    if (search.trim()) {
      const q = search.trim().toLowerCase();
      return asset.filename.toLowerCase().includes(q) || asset.altText.toLowerCase().includes(q);
    }
    return true;
  });

  const handleUpload = async (files: FileList | null) => {
    if (!files || files.length === 0) return;
    setError(null);
    setUploading(true);
    let currentAssets = [...assets];
    let latestQuota = quota;

    try {
      for (const file of Array.from(files)) {
        const prepared = await prepareProductImage(file, 5 * 1024 * 1024);
        if (!prepared.file) {
          setError(prepared.error || 'Could not process this image.');
          break;
        }
        const fd = new FormData();
        fd.append('image', prepared.file);
        fd.append('folder', uploadFolder);
        const res = await fetch(`/seller-admin/stores/${encodeURIComponent(storeSlug)}/builder/media`, {
          method: 'POST',
          headers: {
            Accept: 'application/json',
            'X-CSRF-TOKEN': csrfToken,
            'X-Requested-With': 'XMLHttpRequest',
          },
          credentials: 'same-origin',
          body: fd,
        });
        const data = await res.json();
        if (!res.ok) {
          const msg = data?.errors?.image?.[0] || data?.message || 'Upload failed.';
          setError(msg);
          break;
        }
        if (data.asset) {
          currentAssets = [data.asset as BuilderMediaAsset, ...currentAssets.filter((a) => a.id !== data.asset.id)];
          setSelectedId(data.asset.id);
        }
        if (data.quota) {
          latestQuota = data.quota as BuilderMediaQuota;
        }
      }
      onAssetsChange(currentAssets, latestQuota);
    } catch {
      setError('Could not upload image. Check your connection and try again.');
    } finally {
      setUploading(false);
      if (fileInputRef.current) fileInputRef.current.value = '';
    }
  };

  const updateSelectedAsset = async (patch: Partial<Pick<BuilderMediaAsset, 'altText' | 'folder' | 'focalX' | 'focalY'>>) => {
    if (!selectedAsset) return;
    setSavingMeta(true);
    setError(null);
    try {
      const payload: Record<string, unknown> = {};
      if (patch.altText !== undefined) payload.alt_text = patch.altText;
      if (patch.folder !== undefined) payload.folder = patch.folder;
      if (patch.focalX !== undefined) payload.focal_x = patch.focalX;
      if (patch.focalY !== undefined) payload.focal_y = patch.focalY;

      const res = await fetch(`/seller-admin/stores/${encodeURIComponent(storeSlug)}/builder/media/${selectedAsset.id}`, {
        method: 'PATCH',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-CSRF-TOKEN': csrfToken,
          'X-Requested-With': 'XMLHttpRequest',
        },
        credentials: 'same-origin',
        body: JSON.stringify(payload),
      });
      const data = await res.json();
      if (res.ok && data.asset) {
        onAssetsChange(assets.map((item) => (item.id === selectedAsset.id ? (data.asset as BuilderMediaAsset) : item)));
      }
    } finally {
      setSavingMeta(false);
    }
  };

  const handleFocalClick = (event: ReactMouseEvent<HTMLDivElement>) => {
    if (!selectedAsset) return;
    const rect = event.currentTarget.getBoundingClientRect();
    const focalX = Math.max(0, Math.min(100, Math.round(((event.clientX - rect.left) / Math.max(rect.width, 1)) * 100)));
    const focalY = Math.max(0, Math.min(100, Math.round(((event.clientY - rect.top) / Math.max(rect.height, 1)) * 100)));
    onAssetsChange(assets.map((a) => (a.id === selectedAsset.id ? { ...a, focalX, focalY } : a)));
    void updateSelectedAsset({ focalX, focalY });
  };

  const handleDelete = async (asset: BuilderMediaAsset) => {
    setError(null);
    const res = await fetch(`/seller-admin/stores/${encodeURIComponent(storeSlug)}/builder/media/${asset.id}`, {
      method: 'DELETE',
      headers: {
        Accept: 'application/json',
        'X-CSRF-TOKEN': csrfToken,
        'X-Requested-With': 'XMLHttpRequest',
      },
      credentials: 'same-origin',
    });
    const data = await res.json();
    if (res.ok) {
      const remaining = assets.filter((item) => item.id !== asset.id);
      onAssetsChange(remaining, data.quota);
      if (selectedId === asset.id) setSelectedId(remaining[0]?.id ?? null);
    }
  };

  const usagePct = Math.min(100, Math.round((quota.usedBytes / Math.max(quota.maxBytes, 1)) * 100));

  return (
    <div className="builder-palette-modal-backdrop" onClick={onClose}>
      <div
        className="builder-media-modal"
        role="dialog"
        aria-modal="true"
        aria-label={selectionTitle || 'Shop Media Library'}
        onClick={(e) => e.stopPropagation()}
      >
        <div className="builder-palette-head">
          <div>
            <small>REUSABLE MEDIA LIBRARY</small>
            <h3>{selectionTitle || 'Shop Images & Assets'}</h3>
          </div>
          <div className="builder-media-quota-pill">
            <span>{quota.usedAssets} / {quota.maxAssets} files · {formatBytes(quota.usedBytes)} / 50 MB</span>
            <div className="builder-media-quota-bar"><i style={{ width: `${usagePct}%` }} /></div>
          </div>
          <button type="button" className="builder-modal-close" aria-label="Close media library" onClick={onClose}>
            ×
          </button>
        </div>

        {error && <div className="builder-inline-alert is-error">{error}</div>}

        <div className="builder-media-toolbar">
          <div className="builder-media-folders">
            <button
              type="button"
              className={activeFolder === 'all' ? 'is-active' : ''}
              onClick={() => setActiveFolder('all')}
            >
              All ({assets.length})
            </button>
            {Object.entries(folders).map(([key, label]) => (
              <button
                key={key}
                type="button"
                className={activeFolder === key ? 'is-active' : ''}
                onClick={() => {
                  setActiveFolder(key);
                  setUploadFolder(key);
                }}
              >
                {label}
              </button>
            ))}
          </div>

          <div className="builder-media-upload-controls">
            <input
              type="search"
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              placeholder="Search filename or alt text..."
            />
            <select value={uploadFolder} onChange={(e) => setUploadFolder(e.target.value)} aria-label="Upload destination folder">
              {Object.entries(folders).map(([key, label]) => (
                <option key={key} value={key}>{label}</option>
              ))}
            </select>
            <label className="builder-media-upload-btn">
              <span>{uploading ? 'Uploading...' : '＋ Upload image'}</span>
              <input
                ref={fileInputRef}
                type="file"
                accept={PRODUCT_IMAGE_ACCEPT}
                multiple
                disabled={uploading}
                onChange={(e) => void handleUpload(e.target.files)}
              />
            </label>
          </div>
        </div>

        <div className="builder-media-body">
          <div className="builder-media-grid">
            {filteredAssets.length === 0 ? (
              <div className="builder-media-empty">
                <p>No images in this folder yet. Upload PNG, JPG, or WebP files (auto-optimized for fast loading).</p>
              </div>
            ) : (
              filteredAssets.map((asset) => (
                <button
                  key={asset.id}
                  type="button"
                  className={`builder-media-thumb${selectedId === asset.id ? ' is-selected' : ''}`}
                  onClick={() => setSelectedId(asset.id)}
                  onDoubleClick={() => {
                    if (onSelect) {
                      onSelect(asset);
                      onClose();
                    }
                  }}
                >
                  <img
                    src={asset.url}
                    alt={asset.altText || asset.filename}
                    style={{ objectPosition: `${asset.focalX}% ${asset.focalY}%` }}
                  />
                  <span>{asset.filename}</span>
                </button>
              ))
            )}
          </div>

          {selectedAsset && (
            <aside className="builder-media-inspector">
              <div
                className="builder-focal-picker"
                onClick={handleFocalClick}
                title="Click anywhere on the image to set its focal point for cropped banners and cards"
              >
                <img src={selectedAsset.url} alt={selectedAsset.altText || selectedAsset.filename} />
                <span
                  className="builder-focal-reticle"
                  style={{ left: `${selectedAsset.focalX}%`, top: `${selectedAsset.focalY}%` }}
                />
              </div>
              <small className="shop-editor-field-note">
                Focal point: {selectedAsset.focalX}% × {selectedAsset.focalY}% (click photo to adjust)
                {selectedAsset.width && selectedAsset.height ? ` · ${selectedAsset.width}×${selectedAsset.height}px` : ''}
                {selectedAsset.sizeBytes > 0 ? ` · ${formatBytes(selectedAsset.sizeBytes)}` : ''}
              </small>

              <label className="shop-editor-field">
                Folder
                <select
                  value={selectedAsset.folder}
                  onChange={(e) => {
                    const folder = e.target.value;
                    onAssetsChange(assets.map((a) => (a.id === selectedAsset.id ? { ...a, folder } : a)));
                    void updateSelectedAsset({ folder });
                  }}
                >
                  {Object.entries(folders).map(([k, lbl]) => (
                    <option key={k} value={k}>{lbl}</option>
                  ))}
                </select>
              </label>

              <label className="shop-editor-field">
                Alt text (accessibility &amp; SEO)
                <input
                  value={selectedAsset.altText}
                  maxLength={180}
                  placeholder="Describe this image..."
                  onChange={(e) => {
                    const altText = e.target.value;
                    onAssetsChange(assets.map((a) => (a.id === selectedAsset.id ? { ...a, altText } : a)));
                  }}
                  onBlur={() => void updateSelectedAsset({ altText: selectedAsset.altText })}
                />
              </label>

              <div className="builder-media-inspector-actions">
                {onSelect && (
                  <button
                    type="button"
                    className="shop-editor-publish-button"
                    onClick={() => {
                      onSelect(selectedAsset);
                      onClose();
                    }}
                  >
                    Use this image
                  </button>
                )}
                <button
                  type="button"
                  className="shop-editor-danger-button"
                  disabled={savingMeta}
                  onClick={() => void handleDelete(selectedAsset)}
                >
                  Delete file
                </button>
              </div>
            </aside>
          )}
        </div>
      </div>
    </div>
  );
}
