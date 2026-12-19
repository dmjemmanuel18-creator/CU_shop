const DOC_EXTENSIONS = ['jpg', 'jpeg', 'jfif', 'png', 'webp', 'pdf'];
const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'jfif', 'png', 'webp'];
const DOC_MIMES = ['image/jpeg', 'image/pjpeg', 'image/png', 'image/webp', 'application/pdf', 'application/x-pdf'];
const IMAGE_MIMES = ['image/jpeg', 'image/pjpeg', 'image/png', 'image/webp'];

export const DEFAULT_MAX_UPLOAD_BYTES = 5 * 1024 * 1024;
export const DEFAULT_MAX_UPLOAD_LABEL = '5 MB';

export function formatFileSize(bytes: number): string {
  if (bytes >= 1024 * 1024) {
    const mb = bytes / (1024 * 1024);
    return `${mb >= 10 ? mb.toFixed(0) : mb.toFixed(1)} MB`;
  }
  return `${Math.max(1, Math.round(bytes / 1024))} KB`;
}

function fileExtension(name: string): string {
  const dot = name.lastIndexOf('.');
  return dot >= 0 ? name.slice(dot + 1).toLowerCase() : '';
}

export function validateVerificationFile(
  file: File,
  kind: 'document' | 'selfie',
  maxBytes = DEFAULT_MAX_UPLOAD_BYTES,
  maxLabel = DEFAULT_MAX_UPLOAD_LABEL,
): string | null {
  const ext = fileExtension(file.name);
  const mime = (file.type || '').toLowerCase();
  const allowedExts = kind === 'document' ? DOC_EXTENSIONS : IMAGE_EXTENSIONS;
  const allowedMimes = kind === 'document' ? DOC_MIMES : IMAGE_MIMES;
  const label = kind === 'document' ? 'Student document' : 'Selfie photo';
  const formatDesc = kind === 'document' ? 'JPG, JPEG, JFIF, PNG, WebP, or PDF' : 'JPG, JPEG, JFIF, PNG, or WebP';

  const mimeOk = mime === '' || allowedMimes.includes(mime);
  const extOk = ext === '' || allowedExts.includes(ext);

  if (!extOk || (!mimeOk && mime !== 'application/octet-stream')) {
    return `${label} format is not supported (${ext ? `.${ext}` : mime}). Please upload a ${formatDesc} file.`;
  }

  if (file.size === 0) {
    return `${label} appears to be empty. Choose a valid file and try again.`;
  }

  if (file.size > maxBytes) {
    return `${label} is ${formatFileSize(file.size)}, which exceeds the ${maxLabel} upload limit. Compress the file and try again.`;
  }

  return null;
}

export function firstVerificationError(errors: Record<string, string | undefined>): string | null {
  for (const key of ['document', 'selfie', 'student_email', 'document_type', 'matric_number', 'method', 'verification']) {
    if (errors[key]) return errors[key] as string;
  }
  const anyVal = Object.values(errors).find((val) => Boolean(val));
  return anyVal ?? null;
}
