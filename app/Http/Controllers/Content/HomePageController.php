<?php

namespace App\Http\Controllers\Content;

use App\Http\Controllers\Controller;
use App\Models\HomePage;
use App\Models\WebsiteVideo;
use App\Services\Media\ImageService;
use App\Support\Http\ApiResponse;
use Illuminate\Http\Request;

class HomePageController extends Controller
{
    use ApiResponse;

    protected $imageservice;

    public function __construct(ImageService $imageService)
    {
        $this->imageservice = $imageService;
    }

    /**
     * Show whether the home page hero section is on.
     *
     * @unauthenticated
     */
    public function activeHeroSection()
    {
        $section = HomePage::findOrFail(1);
        $is_active = $section->column_30;

        return $this->successResponse($is_active, 200);
    }

    /**
     * Show one home page section's columns.
     *
     * `limit_number` (1 to 30) caps the columns; `main_page` adds the main and demo videos.
     *
     * @unauthenticated
     */
    public function getSection($id, Request $request)
    {
        $request->validate([
            'limit_number' => 'nullable|integer|min:1|max:30',
            'main_page' => 'nullable|boolean',
        ]);

        $limit = $request->input('limit_number', 30);

        $section = HomePage::findOrFail($id);

        if ($request->boolean('main_page')) {

            $Mainvideo = WebsiteVideo::where('video_id', 'main_page')->first();
            $demovideo = WebsiteVideo::where('video_id', 'demo_video')->first();

            $data = [
                'id' => $section->id,
                'main_video' => $Mainvideo,
                'demo_video' => $demovideo,
            ];

            for ($i = 1; $i <= $limit; $i++) {
                $column = 'column_'.$i;
                $value = $section->$column;

                $data[$column] = $this->isJson($value)
                    ? json_decode($value, true)
                    : $value;
            }

            return $this->successResponse($data, 200);
        }

        $data = [
            'id' => $section->id,
            'video' => $section->video, // always string (link)
            'image' => $section->image, // always string (link)
        ];

        // Add dynamic columns
        for ($i = 1; $i <= $limit; $i++) {
            $column = 'column_'.$i;
            $value = $section->$column;

            if ($this->isJson($value)) {
                $data[$column] = json_decode($value, true);
            } else {
                $data[$column] = $value;
            }
        }

        return $this->successResponse($data, 200);
    }

    /**
     * Update a home page section, creating it if it does not exist.
     *
     * Admin only. `limit_number` in the query sets how many `column_N` fields are required.
     */
    public function updateSection(Request $request, $id)
    {
        // تحقق أساسي من الصورة
        $rules = [
            'image' => 'nullable|file|image|max:5048', // 5048 KB ≈ 5 MB
            'video' => 'nullable|max:30720', // 30 MB
        ];

        // لو فيه limit_number نضيف قواعد تحقق للأعمدة المطلوبة
        $limit = $request->query('limit_number', 0);

        for ($i = 1; $i <= $limit; $i++) {
            $rules['column_'.$i] = ['required']; // أي محتوى غير فاضي
        }

        $request->validate($rules);

        // تجهيز البيانات (استثناء الصورة لأنها هتتعامل لوحدها)
        $data = $request->except(['image', 'video']);

        // Update or Create
        $section = HomePage::updateOrCreate(
            ['id' => $id],
            $data
        );

        // معالجة الصورة إذا تم رفعها
        if ($request->hasFile('image')) {
            $this->imageservice->ImageUploaderwithvariable(
                $request,
                $section,
                'images/homepage',
                'image'
            );
        }

        // معالجة الصورة إذا تم رفعها
        if ($request->hasFile('video')) {
            $this->imageservice->ImageUploaderwithvariable(
                $request,
                $section,
                'videos/homepage',
                'video'
            );
        } elseif ($request->has('video')) {
            $section->video = $request->video;
        }

        $section->save();

        return $this->successResponse($section, 200);
    }

    private function isJson($string): bool
    {
        if (! is_string($string)) {
            return false;
        }
        json_decode($string);

        return json_last_error() === JSON_ERROR_NONE;
    }
}
