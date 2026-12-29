export const PRODUCT_IMAGE_ACCEPT = '.jpg,.jpeg,.jfif,.png,.webp,image/jpeg,image/png,image/webp';
export const MAX_PRODUCT_IMAGE_BYTES = 4 * 1024 * 1024; // 4 MB server validation cap
const COMPRESS_THRESHOLD_BYTES = 350 * 1024; // Compress photos larger than 350 KB
const MAX_DIMENSION = 1600;
const QUALITY = 0.82;

export function formatUploadSize(bytes: number): string {
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1024 * 1024) return `${Math.round(bytes / 1024)} KB`;
  return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

export function firstProductImageError(
  errors: Record<string, string | undefined>,
  field: 'image' | 'images',
): string | null {
  if (errors[field]) return errors[field] ?? null;
  if (field === 'images') {
    const nestedKey = Object.keys(errors).find((key) => key.startsWith('images.') && errors[key]);
    if (nestedKey) return errors[nestedKey] ?? null;
  }
  return null;
}

function loadImageElement(file: File): Promise<HTMLImageElement> {
  return new Promise((resolve, reject) => {
    const objectUrl = URL.createObjectURL(file);
    const img = new Image();
    img.onload = () => {
      URL.revokeObjectURL(objectUrl);
      resolve(img);
    };
    img.onerror = () => {
      URL.revokeObjectURL(objectUrl);
      reject(new Error('Could not read this image file.'));
    };
    img.src = objectUrl;
  });
}

function canvasToBlob(canvas: HTMLCanvasElement, mimeType: string, quality: number): Promise<Blob | null> {
  return new Promise((resolve) => {
    canvas.toBlob((blob) => resolve(blob), mimeType, quality);
  });
}

function replaceExtension(filename: string, ext: string): string {
  const clean = filename.replace(/\.[^.]+$/, '') || 'photo';
  return `${clean}.${ext}`;
}

/**
 * Resize and compress large phone photos in the browser before upload so they reliably
 * pass PHP upload_max_filesize / post_max_size limits on shared hosting and upload fast.
 */
export async function prepareProductImage(
  file: File,
  maxBytes: number = MAX_PRODUCT_IMAGE_BYTES,
): Promise<{ file: File | null; error: string | null }> {
  const maxLabel = formatUploadSize(maxBytes);
  const lowerName = file.name.toLowerCase();
  const isHeic =
    file.type === 'image/heic' ||
    file.type === 'image/heif' ||
    lowerName.endsWith('.heic') ||
    lowerName.endsWith('.heif');

  if (isHeic) {
    return {
      file: null,
      error: `"${file.name}" is an HEIC/HEIF photo. Please export or screenshot it as JPG or PNG and try again.`,
    };
  }

  const isAllowedMime =
    file.type === 'image/jpeg' ||
    file.type === 'image/png' ||
    file.type === 'image/webp' ||
    (!file.type && /\.(jpe?g|jfif|png|webp)$/i.test(lowerName));

  if (!isAllowedMime) {
    return {
      file: null,
      error: `"${file.name}" is not a supported format. Please choose a JPG, PNG, or WebP photo.`,
    };
  }

  // Already compact and supported - upload as-is
  if (file.size <= COMPRESS_THRESHOLD_BYTES && file.size <= maxBytes) {
    return { file, error: null };
  }

  try {
    const img = await loadImageElement(file);
    const naturalWidth = img.naturalWidth || img.width;
    const naturalHeight = img.naturalHeight || img.height;

    if (!naturalWidth || !naturalHeight) {
      return {
        file: file.size <= maxBytes ? file : null,
        error: file.size <= maxBytes
          ? null
          : `"${file.name}" is ${formatUploadSize(file.size)}. Please choose a photo under ${maxLabel}.`,
      };
    }

    const scale = naturalWidth > MAX_DIMENSION || naturalHeight > MAX_DIMENSION
      ? Math.min(MAX_DIMENSION / naturalWidth, MAX_DIMENSION / naturalHeight)
      : 1;

    const targetWidth = Math.max(1, Math.round(naturalWidth * scale));
    const targetHeight = Math.max(1, Math.round(naturalHeight * scale));

    const canvas = document.createElement('canvas');
    canvas.width = targetWidth;
    canvas.height = targetHeight;
    const ctx = canvas.getContext('2d');
    if (!ctx) {
      return {
        file: file.size <= maxBytes ? file : null,
        error: file.size <= maxBytes ? null : `"${file.name}" is too large (${formatUploadSize(file.size)}). Max ${maxLabel}.`,
      };
    }

    // Use white backdrop when converting non-transparent images to JPEG
    const preferWebp = file.type === 'image/png' || file.type === 'image/webp';
    const targetMime = preferWebp ? 'image/webp' : 'image/jpeg';
    const targetExt = preferWebp ? 'webp' : 'jpg';

    if (targetMime === 'image/jpeg') {
      ctx.fillStyle = '#ffffff';
      ctx.fillRect(0, 0, targetWidth, targetHeight);
    }

    ctx.drawImage(img, 0, 0, targetWidth, targetHeight);

    let blob = await canvasToBlob(canvas, targetMime, QUALITY);
    if (!blob && preferWebp) {
      // Fallback for older browsers without canvas WebP encoding
      ctx.fillStyle = '#ffffff';
      ctx.fillRect(0, 0, targetWidth, targetHeight);
      ctx.drawImage(img, 0, 0, targetWidth, targetHeight);
      blob = await canvasToBlob(canvas, 'image/jpeg', QUALITY);
    }

    if (!blob) {
      return {
        file: file.size <= maxBytes ? file : null,
        error: file.size <= maxBytes ? null : `"${file.name}" is too large (${formatUploadSize(file.size)}). Max ${maxLabel}.`,
      };
    }

    const finalMime = blob.type || targetMime;
    const finalExt = finalMime === 'image/webp' ? 'webp' : targetExt === 'webp' ? 'jpg' : targetExt;
    const compressed = new File([blob], replaceExtension(file.name, finalExt), {
      type: finalMime,
      lastModified: Date.now(),
    });

    const chosen = compressed.size < file.size ? compressed : file;
    if (chosen.size > maxBytes) {
      return {
        file: null,
        error: `"${file.name}" is still ${formatUploadSize(chosen.size)} after compression. Please pick a smaller photo (under ${maxLabel}).`,
      };
    }

    return { file: chosen, error: null };
  } catch {
    if (file.size <= maxBytes) {
      return { file, error: null };
    }
    return {
      file: null,
      error: `"${file.name}" is ${formatUploadSize(file.size)} and could not be resized. Please choose a JPG, PNG, or WebP photo under ${maxLabel}.`,
    };
  }
}

export async function prepareProductImages(
  files: File[],
  maxCount = 6,
): Promise<{ files: File[]; error: string | null }> {
  const limited = files.slice(0, maxCount);
  const prepared: File[] = [];
  let firstError: string | null = null;

  for (const file of limited) {
    const result = await prepareProductImage(file);
    if (result.file) {
      prepared.push(result.file);
    } else if (!firstError && result.error) {
      firstError = result.error;
    }
  }

  if (files.length > maxCount && !firstError) {
    firstError = `Only the first ${maxCount} gallery photos were added.`;
  }

  return { files: prepared, error: firstError };
}
