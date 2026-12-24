<?php

namespace App\Services\Billing;

use App\Models\PendingServiceOrderFile;
use App\Models\ServiceTracking;
use App\Models\ServiceTrackingFile;
use App\Support\Helpers\UploadExtension;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * Keeps files a buyer uploads for a service order out of public reach until the order goes
 * ahead (it is paid, or an admin starts its tracking). Only then is a file moved to the
 * public uploads folder and given a URL.
 *
 * Rows saved before this class kept files private have `disk` set to `public` or
 * `public_path` and a full URL in `file_path`; they are handled as they are.
 */
class PendingOrderFileStore
{
    public const DISK = 'local';

    private const PRIVATE_FOLDER = 'pending-uploads';

    private const PUBLIC_FOLDER = 'uploads/service-tracking';

    private const LIFETIME_HOURS = 24;

    /**
     * @param  array<UploadedFile>  $files
     */
    public function store(array $files, int $orderId): void
    {
        foreach ($files as $file) {
            $this->storeOne($file, $orderId);
        }
    }

    public function storeOne(UploadedFile $file, int $orderId): PendingServiceOrderFile
    {
        $filename = UploadExtension::safeBaseName($file).'_'.uniqid().'.'.UploadExtension::for($file);
        $path = Storage::disk(self::DISK)->putFileAs(self::PRIVATE_FOLDER.'/'.$orderId, $file, $filename);

        return PendingServiceOrderFile::create([
            'service_order_id' => $orderId,
            'disk' => self::DISK,
            'file_path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType(),
            'size' => $file->getSize(),
            'expires_at' => now()->addHours(self::LIFETIME_HOURS),
        ]);
    }

    /**
     * Publishes every pending file of the tracking's order and attaches it to the tracking.
     */
    public function attachTo(ServiceTracking $tracking): void
    {
        // Without an order there is nothing to attach: a null here would match files whose order was deleted.
        if ($tracking->service_order_id === null) {
            return;
        }

        foreach (PendingServiceOrderFile::where('service_order_id', $tracking->service_order_id)->get() as $pending) {
            ServiceTrackingFile::create([
                'service_tracking_id' => $tracking->id,
                'disk' => 'public_path',
                'path' => $this->publish($pending),
                'file_type' => str_starts_with((string) $pending->mime_type, 'image/') ? 'design_file' : 'attachment',
                'original_name' => $pending->original_name,
                'mime_type' => $pending->mime_type,
                'size' => $pending->size,
                'uploaded_by' => $tracking->user_id,
                'uploaded_by_type' => $tracking->user_type,
            ]);

            $pending->delete();
        }
    }

    /**
     * Moves a pending file to the public uploads folder and returns its URL.
     */
    private function publish(PendingServiceOrderFile $pending): string
    {
        if ($pending->disk !== self::DISK) {
            return $pending->file_path;
        }

        $filename = basename($pending->file_path);
        File::ensureDirectoryExists(public_path(self::PUBLIC_FOLDER));
        File::move(Storage::disk(self::DISK)->path($pending->file_path), public_path(self::PUBLIC_FOLDER.'/'.$filename));

        return rtrim((string) config('app.backend_url'), '/').'/'.self::PUBLIC_FOLDER.'/'.$filename;
    }

    /**
     * Deletes a pending file from disk.
     */
    public function discard(PendingServiceOrderFile $pending): void
    {
        if ($pending->disk === self::DISK) {
            Storage::disk(self::DISK)->delete($pending->file_path);

            return;
        }

        // Older rows hold a public URL; the file sits under public/ at the URL's path.
        File::delete(public_path(ltrim((string) parse_url($pending->file_path, PHP_URL_PATH), '/')));
    }
}
