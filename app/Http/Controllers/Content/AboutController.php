<?php

namespace App\Http\Controllers\Content;

use App\Http\Controllers\Controller;
use App\Http\Requests\Content\UpdateAboutContentRequest;
use App\Models\About;
use App\Services\Media\ImageService;
use App\Support\Http\ApiResponse;
use Illuminate\Http\Request;

class AboutController extends Controller
{
    use ApiResponse;

    private const FILE_FIELDS = ['first_section_image', 'second_section_image', 'thired_section_image', 'fourth_section_image', 'cooperation_pdf', 'logo'];

    protected $imageservice;

    public function __construct(ImageService $imageservice)
    {
        $this->imageservice = $imageservice;
    }

    /**
     * Show the company details.
     *
     * @unauthenticated
     */
    public function index()
    {
        $companydetailes = About::findOrFail(1);

        return $this->successResponse($companydetailes, 200);
    }

    /**
     * Show the cooperation file link.
     *
     * @unauthenticated
     */
    public function getcooperation_pdf()
    {
        $model = About::findOrFail(1);

        return $this->successResponse($model->cooperation_pdf, 200);
    }

    /**
     * Set the cooperation file link.
     *
     * Admin only. Send the link as `cooperation_pdf`; a file goes to the company details route.
     */
    public function uploadcooperation_pdf(Request $request)
    {
        $request->validate(['cooperation_pdf' => 'nullable|string|max:2048']);

        $model = About::findOrFail(1);
        $model->cooperation_pdf = $request->input('cooperation_pdf');
        $model->save();

        return $this->successResponse($model->cooperation_pdf, 200);
    }

    /**
     * Update the company details and their images.
     *
     * Admin only. Send multipart with `_method=PUT`; each image field replaces the old file, and `null` deletes it.
     */
    public function update(UpdateAboutContentRequest $request)
    {
        $detailes = About::findOrFail(1);
        $files = array_filter(self::FILE_FIELDS, fn (string $field) => $request->hasFile($field));
        $oldUrls = array_filter($detailes->only(self::FILE_FIELDS));
        // The uploader sets these, and needs the old values to delete their files.
        $detailes->fill($request->safe()->except($files));

        foreach ($files as $field) {
            $this->imageservice->ImageUploaderwithvariable($request, $detailes, 'images/companydetailes', $field);
        }

        $detailes->save();

        $savedUrls = array_filter($detailes->only(self::FILE_FIELDS));
        $clearedUrls = array_diff(array_diff_key($oldUrls, $savedUrls), $savedUrls);
        $this->imageservice->deleteStored($clearedUrls, 'images/companydetailes');

        return $this->successResponse($detailes, 200);
    }

    /**
     * Show the site logo.
     *
     * @unauthenticated
     */
    public function getLogo()
    {
        $logo = About::where('id', 1)->select('id', 'logo')->first();

        return $this->successResponse($logo, 200);
    }
}
