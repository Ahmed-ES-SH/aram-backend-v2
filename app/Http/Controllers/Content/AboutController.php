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
     * Admin only. Send `cooperation_pdf`.
     */
    public function uploadcooperation_pdf(Request $request)
    {
        $model = About::findOrFail(1);
        $model->cooperation_pdf = $request->cooperation_pdf;
        $model->save();

        return $this->successResponse($model->cooperation_pdf, 200);
    }

    /**
     * Update the company details and their images.
     *
     * Admin only. Send multipart with `_method=PUT`; each image field replaces the old file.
     */
    public function update(UpdateAboutContentRequest $request)
    {
        $detailes = About::findOrFail(1);
        $data = $request->validated();
        $detailes->fill($data);

        // معالجة الصور
        $imageFields = ['first_section_image', 'second_section_image', 'thired_section_image', 'fourth_section_image', 'cooperation_pdf', 'logo'];
        foreach ($imageFields as $field) {
            if ($request->has($field)) {
                $this->imageservice->ImageUploaderwithvariable($request, $detailes, 'images/companydetailes', $field);
            }
        }

        // حفظ البيانات
        $detailes->save();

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
