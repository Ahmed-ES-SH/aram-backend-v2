<?php

use App\Models\Organization;
use App\Models\PendingServiceOrderFile;
use App\Models\ServiceFormField;
use App\Models\User;
use App\Services\Billing\PendingOrderFileStore;
use App\Support\Helpers\UploadExtension;
use App\Support\Helpers\UploadRules;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * A real file on disk, so its type is read from its content, sent under the given name.
 */
function fileWith(string $name, string $content): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'upload');
    file_put_contents($path, $content);

    return new UploadedFile($path, $name, null, null, true);
}

function svgWithScript(string $name = 'logo.png'): UploadedFile
{
    return fileWith($name, '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
}

describe('ADM-1: files a browser would run are never saved under their own extension', function () {
    it('saves an SVG as .bin', function () {
        expect(UploadExtension::for(svgWithScript()))->toBe('bin');
    });

    it('keeps the extension of an ordinary image', function () {
        expect(UploadExtension::for(UploadedFile::fake()->image('photo.jpg')))->toBe('jpg');
    });

    it('cleans the client file name', function () {
        expect(UploadExtension::safeBaseName(fileWith('../my "logo".php.png', 'x')))->toBe('my__logo__php');
    });

    it('refuses an SVG logo on an organization', function () {
        $organization = Organization::factory()->create();

        actingAsAccount($organization)->post("/api/organizations/{$organization->id}", [
            '_method' => 'PUT',
            'logo' => svgWithScript(),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrorFor('logo');
    });
});

describe('SVC-3: files sent with a service order', function () {
    it('refuses an SVG', function () {
        actingAsAccount(User::factory()->create())->post('/api/service-orders', [
            'service_id' => servicePage()->id,
            'metadata' => json_encode(['slug' => 'logo-design', 'metadata' => []]),
            'files' => [svgWithScript('brief.pdf')],
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrorFor('files.0');
    });

    it('refuses more than the file limit', function () {
        $files = array_map(fn () => UploadedFile::fake()->create('brief.pdf', 10, 'application/pdf'), range(1, UploadRules::MAX_ORDER_FILES + 1));

        actingAsAccount(User::factory()->create())->post('/api/service-orders', [
            'service_id' => servicePage()->id,
            'metadata' => json_encode(['slug' => 'logo-design', 'metadata' => []]),
            'files' => $files,
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrorFor('files');
    });
});

it('SVC-2: limits a form file field to documents and images when the admin set no types', function () {
    $field = new ServiceFormField(['field_type' => 'file_upload', 'is_required' => false, 'validation_rules' => []]);

    expect($field->getValidationRules())->toContain('mimes:'.UploadRules::DOCUMENT_MIMES);
});

describe('BILL-2 and SVC-3: files uploaded before an order goes ahead', function () {
    it('keeps a temp upload private until it is published', function () {
        Storage::fake('local');
        $user = User::factory()->create();
        $order = orderWithTracking($user);

        actingAsAccount($user)->post('/api/uploads/temp', [
            'service_order_id' => $order->id, 'file' => UploadedFile::fake()->create('brief.pdf', 10, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated();

        $pending = PendingServiceOrderFile::sole();
        expect($pending->disk)->toBe('local')
            ->and($pending->file_path)->toStartWith('pending-uploads/')
            ->and(Storage::disk('local')->exists($pending->file_path))->toBeTrue();
    });

    it('deletes a private pending file when its owner removes it', function () {
        Storage::fake('local');
        $user = User::factory()->create();
        $order = orderWithTracking($user);
        $pending = app(PendingOrderFileStore::class)->storeOne(UploadedFile::fake()->create('brief.pdf', 10, 'application/pdf'), $order->id);

        actingAsAccount($user)->deleteJson("/api/uploads/temp/{$pending->uuid}")->assertOk();

        expect(Storage::disk('local')->exists($pending->file_path))->toBeFalse();
    });

    it('prunes pending files a week after they expire, and keeps newer ones', function () {
        Storage::fake('local');
        $order = orderWithTracking(User::factory()->create());
        $store = app(PendingOrderFileStore::class);
        $old = $store->storeOne(UploadedFile::fake()->create('old.pdf', 1, 'application/pdf'), $order->id);
        $old->forceFill(['expires_at' => now()->subDays(8)])->save();
        $recent = $store->storeOne(UploadedFile::fake()->create('new.pdf', 1, 'application/pdf'), $order->id);

        $this->artisan('uploads:prune-pending')->assertSuccessful();

        expect(PendingServiceOrderFile::pluck('id')->all())->toBe([$recent->id])
            ->and(Storage::disk('local')->exists($old->file_path))->toBeFalse();
    });

    it('rate limits new service orders per account', function () {
        $user = User::factory()->create();

        foreach (range(1, 10) as $i) {
            actingAsAccount($user)->postJson('/api/service-orders', [])->assertUnprocessable();
        }

        actingAsAccount($user)->postJson('/api/service-orders', [])->assertTooManyRequests();
    });
});
