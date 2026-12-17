<?php

namespace App\Http\Controllers\Content;

use App\Http\Controllers\Controller;

use App\Http\Requests\Content\UpdateAboutContentRequest;
use App\Services\Media\ImageService;
use App\Support\Http\ApiResponse;
use App\Models\About;
use Illuminate\Http\Request;

class AboutController extends Controller
{
    use ApiResponse;
    protected $imageservice;

    public function __construct(ImageService $imageservice)
    {
        $this->imageservice = $imageservice;
    }





    public function index()
    {
        try {
            $companydetailes = About::findOrFail(1);
            return $this->successResponse($companydetailes, 200);
        } catch (\Exception $e) {
            return $this->errorResponse($e->getMessage(), 500);
        }
    }


    public function getcooperation_pdf()
    {
        try {
            $model = About::findOrFail(1);
            return $this->successResponse($model->cooperation_pdf, 200);
        } catch (\Exception $e) {
            return $this->errorResponse($e->getMessage(), 500);
        }
    }

    public function uploadcooperation_pdf(Request $request)
    {
        try {
            $model = About::findOrFail(1);
            $model->cooperation_pdf = $request->cooperation_pdf;
            $model->save();
            return $this->successResponse($model->cooperation_pdf, 200);
        } catch (\Exception $e) {
            return $this->errorResponse($e->getMessage(), 500);
        }
    }


    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateAboutContentRequest $request)
    {
        try {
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
        } catch (\Exception $e) {
            return $this->errorResponse($e->getMessage(), 500);
        }
    }


    public function getLogo()
    {
        $logo = About::where('id', 1)->select('id', 'logo')->first();
        return $this->successResponse($logo, 200);
    }
}
