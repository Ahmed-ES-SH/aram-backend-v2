<?php

namespace Database\Seeders\Demo;

use App\Models\Organization;
use App\Models\ServicePage;
use App\Models\ServicePageContactMessage;
use App\Models\ServiceTracking;
use App\Models\ServiceTrackingFile;
use App\Models\User;
use Database\Seeders\Core\ServicePageSeeder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

/**
 * Demo data: sample service trackings (with files) and contact messages for each
 * service page, taken from the "demo" part of the files in database/data/service_pages.
 * Trackings go to the first user and the first organization, when they exist.
 */
class ServiceTrackingDemoSeeder extends Seeder
{
    private const FILES_DIR = 'uploads/service-tracking';

    public function run(): void
    {
        Schema::disableForeignKeyConstraints();
        ServiceTrackingFile::truncate();
        ServiceTracking::truncate();
        ServicePageContactMessage::truncate();
        Schema::enableForeignKeyConstraints();

        $owners = [
            'user' => User::first(),
            'organization' => Organization::first(),
        ];

        foreach (ServicePageSeeder::pages() as $data) {
            $page = ServicePage::where('slug', $data['page']['slug'])->firstOrFail();

            foreach ($data['demo']['trackings'] as $tracking) {
                $owner = $owners[$tracking['owner']];
                if ($owner) {
                    $this->seedTracking($page, $owner, $tracking);
                }
            }

            foreach ($data['demo']['contact_messages'] as $message) {
                ServicePageContactMessage::create(['service_page_id' => $page->id] + $message);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $tracking
     */
    private function seedTracking(ServicePage $page, User|Organization $owner, array $tracking): void
    {
        $files = $tracking['files'] ?? [];
        unset($tracking['owner'], $tracking['files']);

        $record = ServiceTracking::create([
            'service_id' => $page->id,
            'user_id' => $owner->id,
            'user_type' => $owner instanceof User ? 'user' : 'organization',
        ] + $tracking);

        foreach ($files as $file) {
            $this->seedFile($record, $file['url'], $file['name']);
        }
    }

    /**
     * Downloads the sample file once (or writes a placeholder when offline) and records it.
     */
    private function seedFile(ServiceTracking $tracking, string $url, string $filename): void
    {
        $directory = public_path(self::FILES_DIR);
        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        $fullPath = $directory.'/'.$filename;
        if (! file_exists($fullPath)) {
            $content = @file_get_contents($url);
            file_put_contents($fullPath, $content ?: 'Dummy content for '.$filename);
        }

        ServiceTrackingFile::create([
            'service_tracking_id' => $tracking->id,
            'disk' => 'public_path',
            'path' => self::FILES_DIR.'/'.$filename,
            'file_type' => 'attachment',
            'original_name' => $filename,
            'mime_type' => mime_content_type($fullPath),
            'size' => filesize($fullPath),
            'uploaded_by' => $tracking->user_id,
            'uploaded_by_type' => $tracking->user_type,
        ]);
    }
}
