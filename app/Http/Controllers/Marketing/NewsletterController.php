<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Marketing\SendNewsletterRequest;
use App\Http\Requests\Marketing\StoreNewsletterRequest;
use App\Http\Requests\Marketing\UpdateNewsletterRequest;
use App\Mail\NewsletterMail;
use App\Models\Member;
use App\Models\Newsletter;
use App\Services\Media\ImageService;
use App\Support\Http\ApiResponse;
use Illuminate\Support\Facades\Mail;

class NewsletterController extends Controller
{
    use ApiResponse;

    private const IMAGE_FOLDER = 'images/newsletters';

    public function __construct(private ImageService $images) {}

    /**
     * List all newsletters, newest first.
     */
    public function index()
    {
        return $this->successResponse(Newsletter::latest()->get(), 200);
    }

    /**
     * Create a newsletter with up to three illustrated sections.
     *
     * Send as multipart/form-data when it has images.
     */
    public function store(StoreNewsletterRequest $request)
    {
        $newsletter = Newsletter::create(collect($request->validated())->except(StoreNewsletterRequest::imageFields())->all());
        $this->uploadImages($request, $newsletter);

        return $this->successResponse($newsletter, 201);
    }

    /**
     * Show one newsletter.
     */
    public function show(Newsletter $newsletter)
    {
        return $this->successResponse($newsletter, 200);
    }

    /**
     * Update a newsletter.
     *
     * Send as multipart/form-data with _method=PUT when it has new images.
     */
    public function update(UpdateNewsletterRequest $request, Newsletter $newsletter)
    {
        $newsletter->update(collect($request->validated())->except(StoreNewsletterRequest::imageFields())->all());
        $this->uploadImages($request, $newsletter);

        return $this->successResponse($newsletter, 200);
    }

    /**
     * Delete a newsletter and its images.
     */
    public function destroy(Newsletter $newsletter)
    {
        $newsletter->delete();
        $this->images->deleteStored($newsletter->only(StoreNewsletterRequest::imageFields()), self::IMAGE_FOLDER);

        return $this->successResponse(null, 200);
    }

    /**
     * Email a newsletter to a list of addresses.
     *
     * Only addresses of confirmed members get it; the answer counts the ones sent and skipped.
     */
    public function send(SendNewsletterRequest $request, Newsletter $newsletter)
    {
        $emails = array_unique($request->validated('emails'));

        // Only confirmed members get newsletters, each with their own unsubscribe link.
        $members = Member::confirmed()->whereIn('email', $emails)->get();

        foreach ($members as $member) {
            Mail::to($member->email)->send(new NewsletterMail($newsletter, $member->unsubscribeUrl()));
        }

        return response()->json([
            'message' => 'Newsletter sent successfully',
            'sent' => $members->count(),
            'skipped' => count($emails) - $members->count(),
        ]);
    }

    private function uploadImages(StoreNewsletterRequest $request, Newsletter $newsletter): void
    {
        foreach (StoreNewsletterRequest::imageFields() as $field) {
            $this->images->ImageUploaderwithvariable($request, $newsletter, self::IMAGE_FOLDER, $field);
        }
    }
}
