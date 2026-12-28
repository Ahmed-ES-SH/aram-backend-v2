<?php

namespace App\Services\Organizations;

use App\Models\Organization;
use App\Services\Media\ImageService;
use App\Support\Http\ApiResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class UpdateOrganizationService
{
    use ApiResponse;

    protected $imageservice;

    public function __construct(ImageService $imageservice)
    {
        $this->imageservice = $imageservice;
    }

    public function updateOrganization($request, $id)
    {
        $org = Organization::findOrFail($id);

        // All or nothing: a part that fails must not leave the rest saved.
        DB::transaction(fn () => $this->saveChanges($request, $org));

        $org->load(['subCategories', 'keywords', 'categories',  'benefits']);

        return $org->fresh();
    }

    private function saveChanges($request, Organization $org): void
    {
        // The uploader saves the image and logo itself and deletes the old files, whose URLs it reads from the row.
        $data = $request->safe()->except(['image', 'logo', 'benefits', 'keywords', 'categories', 'sub_categories']);
        // تحديث كلمة المرور بعد التحقق من وجودها
        if ($request->filled('password')) {
            $data['password'] = Hash::make($request->password);
        } else {
            unset($data['password']);
        }

        $org->update($data);

        // تحديث الصورة إذا تم رفع صورة جديدة
        if ($request->hasFile('image')) {
            $this->imageservice->ImageUploaderwithvariable($request, $org, 'images/organizations', 'image');
        }

        // تحديث الصورة إذا تم رفع صورة جديدة
        if ($request->hasFile('logo')) {
            $this->imageservice->ImageUploaderwithvariable($request, $org, 'images/logo-organizations', 'logo');
        }

        // Update benefits if provided
        if ($request->has('benefits')) {
            // Delete old benefits
            $org->benefits()->delete();

            // Insert new benefits
            foreach ($request->benefits ?? [] as $benefit) {
                $org->benefits()->create([
                    'title' => $benefit['title'],
                ]);
            }
        }

        // Update Main Categories if provided
        if ($request->has('categories')) {
            $org->categories()->sync($request->categories);
        }

        // Update subCategories if provided
        if ($request->has('sub_categories')) {
            $org->subCategories()->sync($request->sub_categories);
        }

        // Update keywords if provided
        if ($request->has('keywords')) {
            $org->keywords()->sync($request->keywords ?? []);
        }
    }
}
