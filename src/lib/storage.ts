import crypto from 'crypto';
import fs from 'fs';
import path from 'path';
import type { Readable } from 'stream';
import { Storage } from '@google-cloud/storage';

export const ALLOWED_MIME_TYPES = new Set([
  'application/pdf',
  'image/jpeg',
  'image/png',
  'image/webp',
]);

export const MIME_TO_EXT: Record<string, string> = {
  'application/pdf': '.pdf',
  'image/jpeg': '.jpg',
  'image/png': '.png',
  'image/webp': '.webp',
};

export const ALLOWED_EXTENSIONS = new Set(['.pdf', '.jpg', '.jpeg', '.png', '.webp']);
export const MAX_UPLOAD_BYTES = 8 * 1024 * 1024;

export const PRIVATE_UPLOAD_DIR = path.resolve(process.cwd(), 'private_uploads');

export function isGcsConfigured(): boolean {
  return Boolean(process.env['GCS_BUCKET_NAME']?.trim());
}

export function getGcsBucketName(): string | null {
  const b = process.env['GCS_BUCKET_NAME']?.trim();
  return b || null;
}

let cachedStorage: Storage | null = null;
function getStorageClient(): Storage {
  if (!cachedStorage) {
    const projectId = process.env['GCS_PROJECT_ID']?.trim() || undefined;
    cachedStorage = new Storage(projectId ? { projectId } : undefined);
  }
  return cachedStorage;
}

export function computeSha256(buf: Buffer): string {
  return crypto.createHash('sha256').update(buf).digest('hex');
}

export function hasValidMagicBytesBuffer(buf: Buffer, mimeType: string): boolean {
  if (buf.length < 4) return false;
  if (mimeType === 'application/pdf') {
    return buf.subarray(0, 4).toString('ascii') === '%PDF';
  }
  if (mimeType === 'image/jpeg') {
    return buf[0] === 0xff && buf[1] === 0xd8 && buf[2] === 0xff;
  }
  if (mimeType === 'image/png') {
    return buf[0] === 0x89 && buf[1] === 0x50 && buf[2] === 0x4e && buf[3] === 0x47;
  }
  if (mimeType === 'image/webp') {
    return (
      buf.length >= 12 &&
      buf.subarray(0, 4).toString('ascii') === 'RIFF' &&
      buf.subarray(8, 12).toString('ascii') === 'WEBP'
    );
  }
  return false;
}

export function validateUploadMetadata(originalName: string, mimeType: string, sizeBytes: number): string | null {
  if (!ALLOWED_MIME_TYPES.has(mimeType)) {
    return 'Only PDF, JPG, PNG, and WEBP files are permitted.';
  }
  const ext = path.extname(originalName).toLowerCase();
  if (ext && !ALLOWED_EXTENSIONS.has(ext)) {
    return 'Disallowed file extension.';
  }
  if (sizeBytes <= 0 || sizeBytes > MAX_UPLOAD_BYTES) {
    return 'File size must be between 1 byte and 8 MB.';
  }
  return null;
}

export interface StoredObjectResult {
  storageProvider: 'gcs' | 'local_private';
  storageBucket: string | null;
  objectKey: string;
  storedFilename: string;
  sha256: string;
}

export async function storePrivateAttachment(
  buffer: Buffer,
  mimeType: string,
  originalName: string,
  patientId: string | null
): Promise<StoredObjectResult> {
  const ext = MIME_TO_EXT[mimeType] ?? '.bin';
  const uuidName = `${crypto.randomUUID()}${ext}`;
  const now = new Date();
  const ym = `${now.getUTCFullYear()}/${String(now.getUTCMonth() + 1).padStart(2, '0')}`;
  const scope = patientId ?? 'unassigned';
  const objectKey = `patients/${scope}/${ym}/${uuidName}`;
  const sha256 = computeSha256(buffer);

  const bucketName = getGcsBucketName();
  if (bucketName) {
    const bucket = getStorageClient().bucket(bucketName);
    const file = bucket.file(objectKey);
    await file.save(buffer, {
      resumable: false,
      contentType: mimeType,
      metadata: {
        cacheControl: 'private, no-store',
        contentDisposition: `attachment; filename="${encodeURIComponent(path.basename(originalName).slice(0, 200))}"`,
        metadata: {
          sha256,
          patientId: scope,
          clinicPlatform: 'dr-osama-el-gebaly',
        },
      },
      // Never grant public access
      public: false,
    });
    return {
      storageProvider: 'gcs',
      storageBucket: bucketName,
      objectKey,
      storedFilename: uuidName,
      sha256,
    };
  }

  // Fallback strictly for local dev environments before GCS_BUCKET_NAME is configured
  if (!fs.existsSync(PRIVATE_UPLOAD_DIR)) {
    fs.mkdirSync(PRIVATE_UPLOAD_DIR, { recursive: true });
  }
  const destPath = path.resolve(PRIVATE_UPLOAD_DIR, uuidName);
  if (!destPath.startsWith(PRIVATE_UPLOAD_DIR + path.sep)) {
    throw new Error('Invalid storage target path');
  }
  fs.writeFileSync(destPath, buffer);
  return {
    storageProvider: 'local_private',
    storageBucket: null,
    objectKey: uuidName,
    storedFilename: uuidName,
    sha256,
  };
}

export async function openAttachmentReadStream(att: {
  storageProvider: string;
  storageBucket: string | null;
  objectKey: string | null;
  storedFilename: string;
}): Promise<{ stream: Readable; size?: number } | null> {
  if (att.storageProvider === 'gcs' && att.storageBucket && att.objectKey) {
    const file = getStorageClient().bucket(att.storageBucket).file(att.objectKey);
    const [exists] = await file.exists();
    if (!exists) return null;
    return { stream: file.createReadStream() };
  }

  const resolvedPath = path.resolve(PRIVATE_UPLOAD_DIR, att.storedFilename);
  if (!resolvedPath.startsWith(PRIVATE_UPLOAD_DIR + path.sep) || !fs.existsSync(resolvedPath)) {
    return null;
  }
  const stat = fs.statSync(resolvedPath);
  return { stream: fs.createReadStream(resolvedPath), size: stat.size };
}

export async function getAttachmentSignedUrl(att: {
  storageProvider: string;
  storageBucket: string | null;
  objectKey: string | null;
  originalName: string;
}): Promise<string | null> {
  if (att.storageProvider !== 'gcs' || !att.storageBucket || !att.objectKey) {
    return null;
  }
  const rawTtl = Number(process.env['GCS_SIGNED_URL_TTL_SECONDS'] ?? 300);
  const ttlSeconds = Math.min(900, Math.max(60, Number.isFinite(rawTtl) ? rawTtl : 300));
  const [url] = await getStorageClient()
    .bucket(att.storageBucket)
    .file(att.objectKey)
    .getSignedUrl({
      version: 'v4',
      action: 'read',
      expires: Date.now() + ttlSeconds * 1000,
      responseDisposition: `attachment; filename="${encodeURIComponent(att.originalName)}"`,
    });
  return url;
}
