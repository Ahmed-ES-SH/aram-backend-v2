<?php

namespace App\Http\Controllers\Content;

use App\Http\Controllers\Controller;
use App\Http\Requests\Content\StoreSlideRequest;
use App\Http\Requests\Content\UpdateSlideRequest;
use App\Models\Slide;
use App\Services\Media\ImageService;
use App\Support\Http\ApiResponse;

class SlideController extends Controller
{
    use ApiResponse;

    protected $imageservice;

    public function __construct(ImageService $imageService)
    {
        $this->imageservice = $imageService;
    }

    /**
     * List every slide.
     *
     * Admin only.
     */
    public function index()
    {
        $slides = Slide::all();

        // Decode JSON fields if needed
        $slides->transform(function ($slide) {
            if (is_string($slide->title)) {
                $slide->title = json_decode($slide->title, true);
            }

            if (is_string($slide->description)) {
                $slide->description = json_decode($slide->description, true);
            }

            return $slide;
        });

        return $this->successResponse($slides, 200);
    }

    /**
     * List the active slides.
     *
     * @unauthenticated
     */
    public function activeSlides()
    {
        $slides = Slide::where('status', 'active')->get();

        // Decode JSON fields if needed
        $slides->transform(function ($slide) {
            if (is_string($slide->title)) {
                $slide->title = json_decode($slide->title, true);
            }

            if (is_string($slide->description)) {
                $slide->description = json_decode($slide->description, true);
            }

            return $slide;
        });

        return $this->successResponse($slides, 200);
    }

    /**
     * Add a slide with its image.
     *
     * Admin only.
     */
    public function store(StoreSlideRequest $request)
    {
        $data = $request->validated();
        $slide = new Slide(collect($data)->except('image')->toArray());
        // The image column is NOT NULL, so the uploader sets the image and saves the slide in one insert.
        $this->imageservice->ImageUploaderwithvariable($request, $slide, 'images/slides', 'image');

        return $this->successResponse($slide, 201);
    }

    /**
     * Show one slide.
     *
     * Admin only.
     */
    public function show($id)
    {
        $slide = Slide::findOrFail($id);

        // Decode JSON fields if needed
        if (is_string($slide->title)) {
            $slide->title = json_decode($slide->title, true);
        }

        if (is_string($slide->description)) {
            $slide->description = json_decode($slide->description, true);
        }

        return $this->successResponse($slide, 200);
    }

    /**
     * Update a slide.
     *
     * Admin only. Send multipart with `_method=PUT`; a new `image` replaces the old one.
     */
    public function update(UpdateSlideRequest $request, $id)
    {
        $data = $request->validated();
        $slide = Slide::findOrFail($id);

        $slide->update(collect($data)->except('image')->toArray());

        // Handle image upload if provided
        if ($request->hasFile('image')) {
            $this->imageservice->ImageUploaderwithvariable($request, $slide, 'images/slides', 'image');
        }

        // Decode JSON fields if needed
        if (is_string($slide->title)) {
            $slide->title = json_decode($slide->title, true);
        }

        if (is_string($slide->description)) {
            $slide->description = json_decode($slide->description, true);
        }

        return $this->successResponse($slide, 200);
    }

    /**
     * Delete a slide and its image.
     *
     * Admin only.
     */
    public function destroy($id)
    {
        $slide = Slide::findOrFail($id);
        if (filled($slide->image)) {
            $this->imageservice->deleteOldImage($slide, 'images/slides');
        }

        $slide->delete();

        return $this->successResponse([], 200, 'slide deleted successfully .');
    }
}
