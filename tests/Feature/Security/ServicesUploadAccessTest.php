<?php

use App\Models\PendingServiceOrderFile;
use App\Models\ServiceCategory;
use App\Models\ServiceTracking;
use App\Models\ServiceTrackingFile;
use App\Models\User;
use App\Support\Helpers\UploadExtension;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;

/*
 * Services uploads and access: files are saved under an extension read from their content,
 * pending uploads stay with their order's owner, and the public sees active categories only.
 */

// Remove what the tests uploaded, keeping the folder's tracked .gitkeep.
afterEach(fn () => File::delete(File::glob(public_path('uploads/service-tracking/*_*'))));

/**
 * A real file on disk sent under the given name, so its type is read from its content.
 */
function uploadNamed(string $name, string $content): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'upload');
    file_put_contents($path, $content);

    return new UploadedFile($path, $name, null, null, true);
}

it('saves a PHP file sent with a service order without a .php extension', function () {
    $owner = User::factory()->create();

    actingAsAccount($owner)->post('/api/service-orders', [
        'service_id' => servicePage()->id,
        'metadata' => json_encode(['slug' => 'logo-design', 'metadata' => []]),
        'files' => [uploadNamed('shell.php', "<?php echo 'x';")],
    ], ['Accept' => 'application/json'])->assertCreated();

    expect(ServiceTrackingFile::sole()->path)->not->toEndWith('.php');
});

it('never gives an upload an extension a server can run', function (string $name, string $content) {
    expect(UploadExtension::for(uploadNamed($name, $content)))->toBe('bin');
})->with([
    'php code' => ['note.jpg', "<?php echo 'x';"],
    'html page' => ['page.png', '<html><body><script>alert(1)</script></body></html>'],
]);

it('refuses a PHP file on an admin tracking update', function () {
    orderWithTracking(User::factory()->create());

    actingAsAccount(User::factory()->create(['role' => 'admin']))
        ->post('/api/dashboard/service-trackings/'.ServiceTracking::sole()->id, [
            '_method' => 'PUT',
            'files' => [uploadNamed('run.php', "<?php echo 'x';")],
        ], ['Accept' => 'application/json'])
        ->assertStatus(422);
});

it('lets only the order owner delete a pending upload', function () {
    $owner = User::factory()->create();
    $pending = PendingServiceOrderFile::forceCreate([
        'uuid' => 'owner-check-uuid', 'disk' => 'public_path', 'service_order_id' => orderWithTracking($owner)->id,
        'file_path' => 'http://localhost/uploads/temp-files/none.pdf', 'original_name' => 'a.pdf', 'expires_at' => now()->addHour(),
    ]);

    actingAsAccount(User::factory()->create())->deleteJson("/api/uploads/temp/{$pending->uuid}")->assertNotFound();
    expect(PendingServiceOrderFile::count())->toBe(1);

    actingAsAccount($owner)->deleteJson("/api/uploads/temp/{$pending->uuid}")->assertOk();
});

it('shows inactive service categories to admins only', function () {
    foreach ([true, false] as $active) {
        ServiceCategory::forceCreate(['title_en' => 'C', 'title_ar' => 'ق', 'bg_color' => '#fff', 'icon_name' => 'i', 'image' => 'x.png', 'is_active' => $active]);
    }

    $this->getJson('/api/service-categories/all')->assertJsonCount(1, 'data');
    $this->getJson('/api/service-categories')->assertJsonCount(1, 'data');
    actingAsAccount(User::factory()->create(['role' => 'admin']))->getJson('/api/service-categories/all')->assertJsonCount(2, 'data');
});

it('caps the page size of the admin tracking list', function () {
    orderWithTracking(User::factory()->create());

    actingAsAccount(User::factory()->create(['role' => 'admin']))
        ->getJson('/api/dashboard/service-trackings?per_page=100000')
        ->assertJsonPath('data.per_page', 100);
});
