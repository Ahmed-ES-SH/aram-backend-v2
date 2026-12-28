<?php

namespace App\Http\Controllers\Content;

use App\Http\Controllers\Controller;
use App\Http\Requests\Content\UpdateHomeSectionRequest;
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

        // An empty limit_number arrives as null.
        $limit = $request->input('limit_number') ?? 30;

        $section = HomePage::findOrFail($id);

        if ($request->boolean('main_page')) {
            $media = [
                'main_video' => WebsiteVideo::where('video_id', 'main_page')->first(),
                'demo_video' => WebsiteVideo::where('video_id', 'demo_video')->first(),
            ];
        } else {
            $media = $section->only(['video', 'image']);
        }

        return $this->successResponse(['id' => $section->id, ...$media, ...$section->decodedColumns((int) $limit)], 200);
    }

    /**
     * Update a home page section.
     *
     * Admin only. Answers 404 when the section does not exist. `limit_number` in the query sets
     * how many `column_N` fields are required. `column_30` is `swiper` or `video`. `video` is a
     * file or a link.
     */
    public function updateSection(UpdateHomeSectionRequest $request, $id)
    {
        $section = HomePage::findOrFail($id);
        $section->fill(HomePage::encodeColumns($request->input()));

        if ($request->hasFile('image')) {
            $this->imageservice->ImageUploaderwithvariable($request, $section, 'images/homepage', 'image');
        }

        if ($request->hasFile('video')) {
            $this->imageservice->ImageUploaderwithvariable($request, $section, 'videos/homepage', 'video');
        } elseif ($request->has('video')) {
            $section->video = $request->input('video');
        }

        $section->save();

        return $this->successResponse([...$section->attributesToArray(), ...$section->decodedColumns()], 200);
    }
}
