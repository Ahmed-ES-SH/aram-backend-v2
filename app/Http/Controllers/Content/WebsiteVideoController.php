<?php

namespace App\Http\Controllers\Content;

use App\Http\Controllers\Controller;
use App\Models\WebsiteVideo;
use App\Services\Media\ImageService;
use App\Support\Helpers\UploadRules;
use App\Support\Http\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\Rule;

class WebsiteVideoController extends Controller
{
    use ApiResponse;

    protected $imageservice;

    public function __construct(ImageService $imageService)
    {
        $this->imageservice = $imageService;
    }

    /**
     * Show one site video by its `video_id`.
     *
     * Answers 404 when there is none.
     *
     * @unauthenticated
     */
    public function getVideo(Request $request)
    {
        $request->validate([
            'video_id' => 'required|string',
        ]);

        $video = WebsiteVideo::where('video_id', $request->video_id)->first();

        if (! $video) {
            return $this->noContentResponse();
        }

        return $this->successResponse($video, 200);
    }

    /**
     * Show the main and demo home page videos.
     *
     * @unauthenticated
     */
    public function getMainPageVideos()
    {
        $Mainvideo = WebsiteVideo::where('video_id', 'main_page')->first();
        $demovideo = WebsiteVideo::where('video_id', 'demo_video')->first();

        $data = [
            'main_video' => $Mainvideo,
            'demo_video' => $demovideo,
        ];

        return $this->successResponse($data, 200);
    }

    /**
     * Add or update a site video.
     *
     * Admin only. Send `video_id` with a `video` file, or a YouTube `video_url` with `video_type=youtube`.
     * Fields left out or empty keep their value.
     */
    public function updateVideo(Request $request)
    {
        $validated = $request->validate([
            'video_id' => 'required|string|max:255',
            'video_image' => 'nullable|image|max:5120',
            'video' => 'nullable|'.UploadRules::video(),
            // A new video needs a file or a link; an existing one keeps what it has.
            'video_url' => [Rule::requiredIf(fn () => ! $request->hasFile('video') && ! $this->videoExists($request)), 'nullable', 'string', 'url'],
            'aspect_ratio' => 'nullable|string',
            'video_type' => 'nullable|in:file,youtube',
            'is_file' => 'nullable|boolean',
        ]);

        return DB::transaction(function () use ($request, $validated) {

            /**
             * 1️⃣ Prepare base data
             */
            $data = collect($validated)->only([
                'video_type',
                'is_file',
                'video_url',
                'aspect_ratio',
            ])->whereNotNull()->toArray();

            /**
             * 2️⃣ Find or create model
             */
            $video = WebsiteVideo::firstOrNew([
                'video_id' => $request->video_id,
            ]);

            $oldVideoUrl = $video->exists ? $video->video_url : null;

            /**
             * 3️⃣ Handle video upload
             */
            if ($request->hasFile('video')) {
                $videoFile = $request->file('video');

                $filename =
                    \App\Support\Helpers\UploadExtension::safeBaseName($videoFile)
                    .'_'.uniqid()
                    .'.'.\App\Support\Helpers\UploadExtension::for($videoFile);

                $storagePath = 'videos/website_videos';
                $videoFile->move(public_path($storagePath), $filename);

                $data['video_url'] = url('/').'/'.$storagePath.'/'.$filename;
            }

            /**
             * 4️⃣ Save model
             */
            $video->fill($data);
            $video->save();

            /**
             * 5️⃣ Delete old video safely AFTER save
             */
            if ($oldVideoUrl && isset($data['video_url'])) {
                $oldName = basename(parse_url($oldVideoUrl, PHP_URL_PATH));
                $oldPath = public_path('videos/website_videos/'.$oldName);

                if (File::exists($oldPath)) {
                    File::delete($oldPath);
                }
            }

            /**
             * 6️⃣ Update image AFTER model exists
             */
            if ($request->hasFile('video_image')) {
                $this->imageservice->ImageUploaderwithvariable(
                    $request,
                    $video,
                    'images/website_videos',
                    'video_image'
                );
            }

            return $this->successResponse($video, 200);
        });
    }

    private function videoExists(Request $request): bool
    {
        return is_string($request->input('video_id'))
            && WebsiteVideo::where('video_id', $request->input('video_id'))->exists();
    }
}
