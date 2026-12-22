<?php

namespace App\Services\Services;

use App\Models\PendingServiceOrderFile;
use App\Services\Billing\PendingOrderFileStore;
use App\Support\Auth\AccountAccess;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;

class TempUploadService
{
    /**
     * Maximum file size in bytes (10MB).
     */
    public const MAX_FILE_SIZE = 10 * 1024 * 1024;

    /**
     * Allowed MIME types.
     */
    public const ALLOWED_MIMES = [
        'image/jpeg',
        'image/png',
        'image/gif',
        'image/webp',
        'application/pdf',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ];

    /**
     * Upload a single file to temporary storage.
     *
     * @throws \Exception
     */
    public function upload(UploadedFile $file, $orderId): PendingServiceOrderFile
    {
        $this->validateFile($file);

        return app(PendingOrderFileStore::class)->storeOne($file, (int) $orderId);
    }

    /**
     * Validate uploaded file.
     *
     * @throws \Exception
     */
    public function validateFile(UploadedFile $file): void
    {
        if (! $file->isValid()) {
            throw new \Exception('Invalid file upload.');
        }

        if ($file->getSize() > self::MAX_FILE_SIZE) {
            throw new \Exception('File size exceeds maximum allowed size of 10MB.');
        }

        if (! in_array($file->getMimeType(), self::ALLOWED_MIMES)) {
            throw new \Exception('File type not allowed. Allowed types: images, PDF, Word, Excel.');
        }
    }

    /**
     * Get pending file by UUID.
     */
    public function getByUuid(string $uuid): ?PendingServiceOrderFile
    {
        return PendingServiceOrderFile::where('uuid', $uuid)
            ->notExpired()
            ->notAttached()
            ->first();
    }

    /**
     * Delete a pending file by UUID, when it belongs to an order of the given account.
     */
    public function deleteByUuid(string $uuid, mixed $account): bool
    {
        $pendingFile = PendingServiceOrderFile::where('uuid', $uuid)
            ->notAttached()
            ->with('serviceOrder')
            ->first();

        $order = $pendingFile?->serviceOrder;

        if (! $order || ! AccountAccess::owns($account, (string) $order->user_type, $order->user_id)) {
            return false;
        }

        app(PendingOrderFileStore::class)->discard($pendingFile);

        $pendingFile->delete();

        return true;
    }

    /**
     * Get allowed MIME types as validation string.
     */
    public static function getAllowedMimesString(): string
    {
        return implode(',', self::ALLOWED_MIMES);
    }
}
