<?php

namespace App\Services\Billing;

use App\Models\PendingServiceOrderFile;
use Illuminate\Http\UploadedFile;

/**
 * Keeps files a buyer uploads with a service order until the payment is confirmed.
 */
class PendingOrderFileStore
{
    private const UPLOAD_PATH = 'uploads/service-tracking';

    /**
     * @param  array<UploadedFile>  $files
     */
    public function store(array $files, int $orderId): void
    {
        $storagePath = public_path(self::UPLOAD_PATH);

        if (! file_exists($storagePath)) {
            mkdir($storagePath, 0777, true);
        }

        foreach ($files as $file) {
            $filename = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME).'_'.uniqid().'.'.\App\Support\Helpers\UploadExtension::for($file);
            $fullPath = $storagePath.'/'.$filename;
            $file->move($storagePath, $filename);

            PendingServiceOrderFile::create([
                'service_order_id' => $orderId,
                'disk' => 'public',
                'file_path' => rtrim(config('app.backend_url'), '/').'/'.self::UPLOAD_PATH.'/'.$filename,
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => mime_content_type($fullPath),
                'size' => filesize($fullPath),
                'expires_at' => now()->addDays(1),
                'attached_at' => now(),
            ]);
        }
    }
}
