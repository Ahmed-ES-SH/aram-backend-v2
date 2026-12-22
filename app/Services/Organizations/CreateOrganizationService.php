<?php

namespace App\Services\Organizations;

use App\Mail\VerifyEmail;
use App\Models\Organization;
use App\Models\Promoter;
use App\Models\PromoterRatio;
use App\Models\PromotionActivity;
use App\Models\Referral;
use App\Services\Auth\EmailVerificationTokenService;
use App\Services\Media\ImageService;
use App\Support\Http\ApiResponse;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class CreateOrganizationService
{
    use ApiResponse;

    protected $imageservice;

    public function __construct(
        ImageService $imageService,
        private readonly EmailVerificationTokenService $verificationTokens,
    ) {
        $this->imageservice = $imageService;
    }

    // ///////////////////////////////////////////////////////////////////////////////////////////////
    // /////////////////////////  Store Organization with offer ///////////////////////////////////
    // ///////////////////////////////////////////////////////////////////////////////////////////////
    public function storeOrganizationWithOffer($request)
    {
        try {

            $refCode = $request->ref_code;
            $organizationData = $request->validated();

            // احتفظ فقط بالحقول المطلوبة من البيانات الموثقة
            $organizationData = collect($organizationData)
                ->only([
                    'email',
                    'password',
                    'title',
                    'description',
                    'phone_number',
                    'open_at',
                    'close_at',
                    'confirmation_price',
                    'confirmation_status',
                    'booking_status',
                ])
                ->toArray();

            $offerData = $request->input('offer');

            // التعامل مع كلمة المرور
            if ($request['password']) {
                $organizationData['password'] = Hash::make($request['password']);
            }

            // Decode location if sent as JSON string
            if ($request->has('location') && is_string($request->location)) {
                $organizationData['location'] = json_decode($request->location, true);
            } elseif ($request->has('location')) {
                $organizationData['location'] = $request->location;
            }

            // 🔒 Use transaction for entire process
            return DB::transaction(function () use ($request, $organizationData, $offerData, $refCode) {

                // Create the organization with unique order
                $organizationData['order'] = Organization::generateUniqueOrder();
                $organizationData['account_type'] = 'organization';
                $organization = Organization::create($organizationData);

                // Handle Referral
                if ($refCode) {
                    $this->processReferral($organization, $refCode, $request->ip(), $request->device_type);
                }

                if ($request['image']) {
                    $this->imageservice->ImageUploaderwithvariable(
                        $request,
                        $organization,
                        'images/organizations',
                        'image'
                    );
                }

                if ($request['logo']) {
                    $this->imageservice->ImageUploaderwithvariable(
                        $request,
                        $organization,
                        'images/logo-organizations',
                        'logo'
                    );
                }

                // Update Main Categories if provided
                if ($request['categories']) {
                    $organization->categories()->sync($request['categories']);
                }

                // Update subCategories if provided
                if ($request['subcategories']) {
                    $organization->subCategories()->sync($request->subcategories);
                }

                // Update keywords if provided
                if ($request['keywords']) {
                    $this->syncKeywords($organization, $request->keywords);
                }

                // Create offer linked to this organization
                $offer = $organization->offers()->create($offerData);

                if (isset($offerData['categories'])) {
                    $offer->categories()->sync($offerData['categories']);
                }

                // Handle offer image upload directly
                $offerImageFile = $request->file('offer.image') ?? ($request['offer']['image'] ?? null);

                if ($offerImageFile && $offerImageFile instanceof \Illuminate\Http\UploadedFile) {

                    // Generate unique filename
                    $originalName = pathinfo($offerImageFile->getClientOriginalName(), PATHINFO_FILENAME);
                    $extension = \App\Support\Helpers\UploadExtension::for($offerImageFile);
                    $filename = $originalName.'_'.uniqid().'.'.$extension;

                    $storagePath = 'images/offers';

                    // Move the file to public path
                    $offerImageFile->move(public_path($storagePath), $filename);
                    $fullImagePath = url('/').'/'.$storagePath.'/'.$filename;

                    // Delete old image if exists
                    $old_image = $offer->image;
                    if ($old_image) {
                        $old_image_name = basename(parse_url($old_image, PHP_URL_PATH));
                        $file_path = public_path($storagePath.'/'.$old_image_name);
                        if (File::exists($file_path)) {
                            File::delete($file_path);
                        }
                    }

                    // Update offer image
                    $offer->image = $fullImagePath;
                    $offer->save();

                }

                // Send verification email (outside transaction concern - won't rollback)
                try {
                    Mail::to($organization->email)->send(new VerifyEmail($organization, $this->verificationTokens->issue($organization)));
                } catch (Exception $e) {
                    Log::error('❌ Error sending organization verification email', ['error' => $e->getMessage()]);
                }

                return [
                    'offer' => $offer,
                    'organization' => $organization,
                ];
            });
        } catch (Exception $e) {
            Log::error('❌ storeOrganizationWithOffer failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            throw $e;
        }
    }

    // ///////////////////////////////////////////////////////////////////////////////////////////////
    // /////////////////////////  Store Organization without offer ///////////////////////////////////
    // ///////////////////////////////////////////////////////////////////////////////////////////////

    public function store($request)
    {
        try {
            $data = $request->validated();

            // 🔐 Encrypt password if provided
            if ($request->filled('password')) {
                $data['password'] = Hash::make($request->password);
            }

            // Decode location if sent as JSON string
            if ($request->has('location') && is_string($request->location)) {
                $data['location'] = json_decode($request->location, true);
            }

            // ✅ Safe unique "order" generation
            $organization = DB::transaction(function () use ($data) {
                return Organization::create(array_merge($data, [
                    'order' => Organization::generateUniqueOrder(),
                ]));
            });

            // 🖼️ Handle image upload
            if ($request->hasFile('image')) {
                $this->imageservice->ImageUploaderwithvariable(
                    $request,
                    $organization,
                    'images/organizations',
                    'image'
                );
            }

            // 🖼️ Handle logo upload
            if ($request->hasFile('logo')) {
                $this->imageservice->ImageUploaderwithvariable(
                    $request,
                    $organization,
                    'images/logo-organizations',
                    'logo'
                );
            }

            // 🧩 Create related benefits
            if ($request->has('benefits')) {
                foreach ($request->benefits as $benefit) {
                    $organization->benefits()->create([
                        'title' => $benefit['title'],
                    ]);
                }
            }

            // 🧭 Sync main & sub categories
            if ($request->has('categories')) {
                $organization->categories()->sync($request->categories);
            }

            if ($request->has('sub_categories')) {
                $organization->subCategories()->sync($request->sub_categories);
            }

            // 🏷️ Sync keywords (accepts IDs or objects)
            if ($request->has('keywords')) {
                $this->syncKeywords($organization, $request->keywords);
            }

            return $organization;
        } catch (Exception $e) {
            return $this->errorResponse($e->getMessage(), 500);
        }
    }

    // ///////////////////////////////////////////////////////////////////////////////////////////////
    // ///////////////////////// help functions //////////////////////////////////////////////////////
    // ///////////////////////////////////////////////////////////////////////////////////////////////

    // Sync Keywords
    private function syncKeywords(Organization $organization, $keywords)
    {
        $keywordIds = collect($keywords)
            ->map(function ($item) {
                if (is_array($item) && isset($item['id'])) {
                    return $item['id'];
                }
                if (is_object($item) && isset($item->id)) {
                    return $item->id;
                }

                return $item;
            })
            ->toArray();

        $organization->keywords()->sync($keywordIds);
    }

    // Process Referral
    private function processReferral(Organization $organization, string $refCode, ?string $ip, $device_type = null)
    {
        $promoter = Promoter::where('referral_code', $refCode)->first();
        $ratios = PromoterRatio::find(1);

        if ($promoter) {
            // Increment Signups
            $promoter->increment('total_signups');

            // Log Activity
            PromotionActivity::create([
                'promoter_type' => $promoter->promoter_type,
                'promoter_id' => $promoter->promoter_id,
                'member_id' => $organization->id,
                'member_type' => 'organization',
                'activity_type' => 'signup',
                'device_type' => $device_type,
                'commission_amount' => $ratios->signup_ratio,
                'metadata' => ['user_id' => $organization->id, 'account_type' => 'organization'],
                'ip_address' => $ip,
                'ref_code' => $refCode,
            ]);
        }
    }
}
