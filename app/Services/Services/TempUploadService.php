<?php

namespace App\Services\Services;

use App\Models\PendingServiceOrderFile;
use App\Support\Auth\AccountAccess;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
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
     * Hours until temp file expires.
     */
    public const TEMP_EXPIRES_HOURS = 24;

    /**
     * Upload directory relative to public path.
     */
    public const UPLOAD_DIR = 'uploads/temp-files';

    /**
     * Upload a single file to temporary storage.
     *
     * @throws \Exception
     */
    public function upload(UploadedFile $file, $orderId): PendingServiceOrderFile
    {
        // Validate file
        $this->validateFile($file);

        // Get current user info
        $user = Auth::user();

        // Prepare upload directory
        $relativePath = self::UPLOAD_DIR;
        $absolutePath = public_path($relativePath);

        if (! is_dir($absolutePath)) {
            mkdir($absolutePath, 0755, true);
        }

        // Extract file metadata BEFORE moving
        $originalName = $file->getClientOriginalName();
        $extension = \App\Support\Helpers\UploadExtension::for($file);
        $mimeType = $file->getMimeType();
        $size = $file->getSize();

        // Generate safe unique filename
        $safeName = pathinfo($originalName, PATHINFO_FILENAME);
        $safeName = preg_replace('/[^A-Za-z0-9_\-]/', '_', $safeName);
        $filename = $safeName.'_'.uniqid().'.'.$extension;

        // Move file to public path
        $file->move($absolutePath, $filename);

        // Create database record
        $pendingFile = PendingServiceOrderFile::create([
            'disk' => 'public_path',
            'service_order_id' => $orderId,
            'file_path' => config('app.backend_url').'/'.$relativePath.'/'.$filename,
            'original_name' => $originalName,
            'mime_type' => $mimeType,
            'size' => $size,
            'expires_at' => now()->addHours(self::TEMP_EXPIRES_HOURS),
        ]);

        return $pendingFile;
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

        // Delete physical file
        // file_path holds the public URL; the file sits under public/ at the URL's path.
        $filePath = public_path(ltrim((string) parse_url($pendingFile->file_path, PHP_URL_PATH), '/'));
        if (File::exists($filePath)) {
            File::delete($filePath);
        }

        // Delete database record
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
