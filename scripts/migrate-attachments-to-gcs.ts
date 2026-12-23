import 'dotenv/config';
import fs from 'fs';
import path from 'path';
import { eq } from 'drizzle-orm';
import { Storage } from '@google-cloud/storage';
import { db } from '../src/db/index.ts';
import { attachments } from '../src/db/schema.ts';
import { computeSha256, PRIVATE_UPLOAD_DIR } from '../src/lib/storage.ts';

async function main() {
  const bucketName = process.env['GCS_BUCKET_NAME']?.trim();
  if (!bucketName) {
    console.error('ERROR: GCS_BUCKET_NAME must be set before running migration.');
    process.exit(1);
  }

  const deleteLocalAfterVerify = process.argv.includes('--delete-verified-local');
  const storage = new Storage(process.env['GCS_PROJECT_ID'] ? { projectId: process.env['GCS_PROJECT_ID'] } : undefined);
  const bucket = storage.bucket(bucketName);

  const pending = await db
    .select()
    .from(attachments)
    .where(eq(attachments.storageProvider, 'local_private'));

  console.log(`Found ${pending.length} local_private attachment records to migrate to gs://${bucketName}.`);

  let migrated = 0;
  let failed = 0;

  for (const att of pending) {
    const localPath = path.resolve(PRIVATE_UPLOAD_DIR, att.storedFilename);
    if (!localPath.startsWith(PRIVATE_UPLOAD_DIR + path.sep) || !fs.existsSync(localPath)) {
      console.error(`MISSING local file for attachment ${att.id}: ${att.storedFilename}`);
      failed++;
      continue;
    }

    try {
      const buf = fs.readFileSync(localPath);
      const localHash = computeSha256(buf);
      const now = att.createdAt ? new Date(att.createdAt) : new Date();
      const ym = `${now.getUTCFullYear()}/${String(now.getUTCMonth() + 1).padStart(2, '0')}`;
      const objectKey = `patients/${att.patientId ?? 'unassigned'}/${ym}/${att.storedFilename}`;

      const remoteFile = bucket.file(objectKey);
      await remoteFile.save(buf, {
        resumable: false,
        contentType: att.mimeType,
        public: false,
        metadata: {
          cacheControl: 'private, no-store',
          metadata: { sha256: localHash, attachmentId: att.id },
        },
      });

      // Verify integrity by re-downloading and comparing SHA-256
      const [downloaded] = await remoteFile.download();
      const remoteHash = computeSha256(downloaded);
      if (remoteHash !== localHash) {
        throw new Error(`SHA-256 mismatch for ${att.id}: local=${localHash} remote=${remoteHash}`);
      }

      await db
        .update(attachments)
        .set({
          storageProvider: 'gcs',
          storageBucket: bucketName,
          objectKey,
          sha256: remoteHash,
        })
        .where(eq(attachments.id, att.id));

      if (deleteLocalAfterVerify) {
        fs.unlinkSync(localPath);
      }

      console.log(`MIGRATED & VERIFIED ${att.id} -> ${objectKey} (sha256=${remoteHash.slice(0, 12)}...)`);
      migrated++;
    } catch (err) {
      console.error(`FAILED migrating attachment ${att.id}:`, err);
      failed++;
    }
  }

  console.log(`Migration summary: migrated=${migrated}, failed=${failed}, deleteLocal=${deleteLocalAfterVerify}`);
  if (failed > 0) process.exit(1);
  process.exit(0);
}

main().catch((err) => {
  console.error(err);
  process.exit(1);
});
