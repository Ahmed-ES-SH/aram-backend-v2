<?php

namespace App\Services\Services;

use App\Models\ServiceForm;
use App\Models\ServiceFormField;
use App\Models\ServicePage;
use App\Models\ServicePageCtaSection;
use App\Models\ServicePageGalleryImage;
use App\Models\ServicePageHeroSection;
use App\Models\ServicePageProblemItem;
use App\Models\ServicePageProblemSection;
use App\Models\ServicePageSolutionFeature;
use App\Models\ServicePageSolutionSection;
use App\Models\ServicePageStat;
use App\Models\ServicePageTestimonial;
use App\Services\Media\ImageService;
use App\Support\Cache\VersionedCache;
use App\Support\Helpers\UploadExtension;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class ServicePageService
{
    private const IMAGE_FOLDER = 'images/service-pages';

    private const FORM_IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/jpg', 'image/webp'];

    /** The hero uploads, and the column each one is saved in. */
    private const HERO_UPLOADS = ['hero_image' => 'hero_image', 'hero_background_image' => 'background_image'];

    public function __construct(private ImageService $imageService, private SubmittedFiles $submittedFiles) {}

    /**
     * Create a new service page with all sections
     */
    public function create(array $data, Request $request): ServicePage
    {
        return DB::transaction(function () use ($data, $request) {

            $maxOrder = ServicePage::max('order') ?? 1;
            $order = $maxOrder + 1;

            // Create main service page
            $servicePage = ServicePage::create([
                'slug' => $data['slug'],
                'is_active' => $data['is_active'] ?? true,
                'price' => $data['price'] ?? null,
                'price_before_discount' => $data['price_before_discount'] ?? null,
                'category_id' => $data['category_id'] ?? null,
                'type' => $data['type'] ?? 'one_time',
                'payment_type' => $data['payment_type'] ?? 'direct',
                'order' => $data['order'] ?? $order,
                'status' => $data['status'] ?? 'active',
                'whatsapp_number' => $data['whatsapp_number'] ?? null,
            ]);

            $this->saveHeroSection($servicePage, $data['hero_section'] ?? [], $request);
            $this->createProblemSection($servicePage, $data['problem_section'] ?? null);
            $this->createSolutionSection($servicePage, $data['solution_section'] ?? null);

            // Handle Gallery Creation (reuse update logic for file handling)
            if ($request->has('gallery_images') || $request->file('gallery_images')) {
                // Get files from the request - they might be in gallery_images[*][file] or gallery_images_files[*]
                $galleryFiles = $this->extractGalleryFiles($request);

                $this->updateGallerySection(
                    $servicePage,
                    [], // No deleted images for new creation
                    $request->gallery_images ?? [],
                    $galleryFiles
                );
            }

            $this->createStats($servicePage, $data['stats'] ?? []);
            $this->createTestimonials($servicePage, $data['testimonials'] ?? []);
            $this->createCtaSection($servicePage, $data['cta_section'] ?? null);

            // Handle Service Form
            if (isset($data['form'])) {
                $this->createServiceForm($servicePage, $data['form']);
            }

            return $servicePage->load($this->getEagerLoadRelations());
        });
    }

    /**
     * Update an existing service page
     */
    public function update(ServicePage $servicePage, array $data, Request $request): ServicePage
    {
        return DB::transaction(function () use ($servicePage, $data, $request) {
            // Some sections are replaced with bulk deletes, which fire no model events.
            VersionedCache::flush(ServicePage::SERVICE_PAGES_CACHE);

            // Update main service page
            $servicePage->update([
                'slug' => $data['slug'] ?? $servicePage->slug,
                'is_active' => $data['is_active'] ?? $servicePage->is_active,
                'price' => $data['price'] ?? $servicePage->price,
                'price_before_discount' => $data['price_before_discount'] ?? $servicePage->price_before_discount,
                'category_id' => $data['category_id'] ?? $servicePage->category_id,
                'type' => $data['type'] ?? $servicePage->type,
                'payment_type' => $data['payment_type'] ?? $servicePage->payment_type,
                'order' => $data['order'] ?? $servicePage->order,
                'status' => $data['status'] ?? $servicePage->status,
                // null clears the number; leaving the field out keeps it.
                'whatsapp_number' => array_key_exists('whatsapp_number', $data) ? $data['whatsapp_number'] : $servicePage->whatsapp_number,
            ]);

            // Update sections
            if (isset($data['hero_section']) || array_filter(array_keys(self::HERO_UPLOADS), $request->hasFile(...))) {
                $this->saveHeroSection($servicePage, $data['hero_section'] ?? [], $request);
            }
            if (isset($data['problem_section'])) {

                $this->updateProblemSection($servicePage, $data['problem_section']);
            }
            if (isset($data['solution_section'])) {

                $this->updateSolutionSection($servicePage, $data['solution_section']);
            }

            // Handle Gallery Update
            if ($request->has('deleted_images') || $request->has('gallery_images') || $request->file('gallery_images')) {
                // Get files from the request
                $galleryFiles = $this->extractGalleryFiles($request);

                $this->updateGallerySection(
                    $servicePage,
                    $request->deleted_images ?? [],
                    $request->gallery_images ?? [],
                    $galleryFiles
                );
            }

            if (isset($data['stats'])) {
                $this->updateStats($servicePage, $data['stats']);
            }
            if (isset($data['testimonials'])) {
                $this->updateTestimonials($servicePage, $data['testimonials']);
            }
            if (isset($data['cta_section'])) {
                $this->updateCtaSection($servicePage, $data['cta_section']);
            }

            // Handle Service Form Update
            if (isset($data['form'])) {
                $this->updateServiceForm($servicePage, $data['form']);
            }

            return $servicePage->fresh($this->getEagerLoadRelations());
        });
    }

    /**
     * Delete a service page with its forms and images. Its orders would be deleted with it, so
     * the caller refuses a page that has any.
     */
    public function delete(ServicePage $servicePage): void
    {
        $images = [
            self::IMAGE_FOLDER => [
                $servicePage->heroSection?->hero_image,
                $servicePage->heroSection?->background_image,
            ],
            self::IMAGE_FOLDER.'/solutions' => $servicePage->solutionSection?->features->pluck('preview_image') ?? [],
            self::IMAGE_FOLDER.'/gallery' => $servicePage->galleryImages->pluck('path'),
            self::IMAGE_FOLDER.'/avatars' => $servicePage->testimonials->pluck('avatar'),
        ];
        $answers = $this->submittedFiles->ofFields(
            ServiceFormField::whereIn('service_form_id', ServiceForm::where('service_page_id', $servicePage->id)->select('id'))
        );

        DB::transaction(function () use ($servicePage) {
            $servicePage->form?->delete();
            $servicePage->delete();
        });

        foreach ($images as $folder => $urls) {
            $this->imageService->deleteStored($urls, $folder);
        }
        $this->submittedFiles->delete($answers);
    }

    /**
     * Everything the dashboard edits, including the messages visitors sent about the page.
     */
    public function getEagerLoadRelations(): array
    {
        return [...$this->getPublicRelations(), 'contactMessages'];
    }

    /**
     * What the public page shows. Visitor messages stay out: they hold names, emails and phones.
     */
    public function getPublicRelations(): array
    {
        return [
            'heroSection',
            'problemSection.items' => fn ($q) => $q->orderBy('order'),
            'solutionSection.features' => fn ($q) => $q->orderBy('order'),
            'galleryImages' => fn ($q) => $q->orderBy('order'),
            'stats' => fn ($q) => $q->orderBy('order'),
            'testimonials' => fn ($q) => $q->orderBy('order'),
            'ctaSection',
            'category',
        ];
    }

    /**
     * Extract gallery files from the request
     * Files can be sent as gallery_images[index][file] or gallery_images_files[index]
     */
    protected function extractGalleryFiles(Request $request): array
    {
        $files = [];

        // Method 1: Files embedded in gallery_images array (gallery_images[0][file], gallery_images[1][file], etc.)
        $galleryImages = $request->file('gallery_images');
        if (is_array($galleryImages)) {
            foreach ($galleryImages as $index => $imageData) {
                if (is_array($imageData) && isset($imageData['file']) && $imageData['file'] instanceof UploadedFile) {
                    $files[$index] = $imageData['file'];
                } elseif ($imageData instanceof UploadedFile) {
                    // Direct file: gallery_images[0], gallery_images[1], etc.
                    $files[$index] = $imageData;
                }
            }
        }

        // Method 2: Separate files array (gallery_images_files[0], gallery_images_files[1], etc.)
        $separateFiles = $request->file('gallery_images_files');
        if (is_array($separateFiles)) {
            foreach ($separateFiles as $index => $file) {
                if ($file instanceof UploadedFile && ! isset($files[$index])) {
                    $files[$index] = $file;
                }
            }
        }

        return $files;
    }

    // =========================================================================
    // HERO SECTION
    // =========================================================================

    /**
     * Create or change the hero section. Its images come as uploads beside it, never as text inside it.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException when a new section has no hero image
     */
    private function saveHeroSection(ServicePage $servicePage, array $data, Request $request): void
    {
        $hero = $servicePage->heroSection ?? new ServicePageHeroSection(['service_page_id' => $servicePage->id]);

        if (! $hero->exists && ! $request->hasFile('hero_image')) {
            throw ValidationException::withMessages(['hero_image' => __('validation.required', ['attribute' => 'hero_image'])]);
        }

        $fields = Arr::except($data, ['service_page_id', ...self::HERO_UPLOADS]);
        $replaced = [];

        foreach (self::HERO_UPLOADS as $input => $column) {
            if ($request->hasFile($input)) {
                $replaced[] = $hero->{$column};
                $fields[$column] = $this->storeImage($request->file($input), self::IMAGE_FOLDER);
            }
        }

        $hero->fill($fields)->save();
        DB::afterCommit(fn () => $this->imageService->deleteStored($replaced, self::IMAGE_FOLDER));
    }

    private function storeImage(UploadedFile $file, string $folder): string
    {
        $filename = UploadExtension::safeBaseName($file).'_'.uniqid().'.'.UploadExtension::for($file);
        $file->move(public_path($folder), $filename);

        return url($folder.'/'.$filename);
    }

    // =========================================================================
    // PROBLEM SECTION
    // =========================================================================

    protected function createProblemSection(ServicePage $servicePage, ?array $data): void
    {
        if (! $data) {
            return;
        }

        $items = $data['items'] ?? [];
        unset($data['items']);

        $problemSection = ServicePageProblemSection::create(array_merge($data, [
            'service_page_id' => $servicePage->id,
        ]));

        foreach ($items as $index => $item) {
            ServicePageProblemItem::create(array_merge($item, [
                'problem_section_id' => $problemSection->id,
                'order' => $item['order'] ?? $index,
            ]));
        }
    }

    protected function updateProblemSection(ServicePage $servicePage, array $data): void
    {
        $items = $data['items'] ?? null;
        unset($data['items']);

        if ($servicePage->problemSection) {
            $servicePage->problemSection->update($data);

            if ($items !== null) {
                // Delete existing items and recreate
                $servicePage->problemSection->items()->delete();
                foreach ($items as $index => $item) {
                    ServicePageProblemItem::create(array_merge($item, [
                        'problem_section_id' => $servicePage->problemSection->id,
                        'order' => $item['order'] ?? $index,
                    ]));
                }
            }
        } else {
            $data['items'] = $items ?? [];
            $this->createProblemSection($servicePage, $data);
        }
    }

    // =========================================================================
    // SOLUTION SECTION
    // =========================================================================

    protected function createSolutionSection(ServicePage $servicePage, ?array $data): void
    {
        if (! $data) {
            return;
        }

        $features = $data['features'] ?? [];
        unset($data['features']);

        $solutionSection = ServicePageSolutionSection::create(array_merge($data, [
            'service_page_id' => $servicePage->id,
        ]));

        $storagePath = 'images/service-pages/solutions';

        foreach ($features as $index => $feature) {
            $imagePath = $this->storeAvatarIfUploaded($feature['preview_image'] ?? null, $storagePath);

            ServicePageSolutionFeature::create(array_merge($feature, [
                'feature_key' => $feature['feature_key'] ?? 'random'.$index,
                'solution_section_id' => $solutionSection->id,
                'preview_image' => $imagePath ?? ($feature['preview_image'] ?? null),
                'order' => $feature['order'] ?? $index,
            ]));
        }
    }

    protected function updateSolutionSection(ServicePage $servicePage, array $data): void
    {
        $features = $data['features'] ?? null;
        unset($data['features']);

        if ($servicePage->solutionSection) {
            $servicePage->solutionSection->update($data);

            if ($features !== null) {
                $storagePath = 'images/service-pages/solutions';

                DB::transaction(function () use ($servicePage, $features, $storagePath) {
                    $existing = $servicePage->solutionSection->features->keyBy('id');
                    $savedImages = $existing->pluck('preview_image')->all();
                    $incomingIds = collect($features)->pluck('id')->filter()->values()->all();

                    // 1) Delete removed features
                    foreach ($existing as $id => $model) {
                        if (! in_array($id, $incomingIds)) {
                            $model->delete();
                        }
                    }

                    // 2) Update existing or create new
                    foreach ($features as $index => $feature) {
                        if (! empty($feature['id']) && $existing->has($feature['id'])) {
                            // Update existing
                            $model = $existing->get($feature['id']);
                            $imageInput = $feature['preview_image'] ?? null;

                            $imagePath = $this->storeAvatarIfUploaded($imageInput, $storagePath);

                            $model->update(array_merge($feature, [
                                'preview_image' => $imagePath ?? ($feature['preview_image'] ?? $model->preview_image),
                                'order' => $feature['order'] ?? $index,
                                'feature_key' => $feature['feature_key'] ?? $model->feature_key,
                            ]));
                        } else {
                            // Create new
                            $imagePath = $this->storeAvatarIfUploaded($feature['preview_image'] ?? null, $storagePath);

                            ServicePageSolutionFeature::create(array_merge($feature, [
                                'solution_section_id' => $servicePage->solutionSection->id,
                                'preview_image' => $imagePath ?? ($feature['preview_image'] ?? null),
                                'order' => $feature['order'] ?? $index,
                                'feature_key' => $feature['feature_key'] ?? 'random'.$index,
                            ]));
                        }
                    }

                    $this->imageService->deleteUnreferenced($savedImages, $storagePath, ServicePageSolutionFeature::class, 'preview_image');
                });
            }
        } else {
            $data['features'] = $features ?? [];
            $this->createSolutionSection($servicePage, $data);
        }
    }

    // =========================================================================
    // GALLERY SECTION
    // =========================================================================

    protected function updateGallerySection(ServicePage $servicePage, array $deletedImages, $newImages, ?array $galleryFiles = null): void
    {
        if (is_string($deletedImages)) {
            $deletedImages = json_decode($deletedImages, true) ?? [];
        }

        if (is_string($newImages)) {
            $newImages = json_decode($newImages, true) ?? [];
        }

        // Ensure newImages is an array
        if (! is_array($newImages)) {
            $newImages = [];
        }

        $storagePath = 'images/service-pages/gallery';

        // An id counts only among this page's own images, and the file to delete is the one its row names.
        $savedPaths = $servicePage->galleryImages()->pluck('path')->all();
        $servicePage->galleryImages()->whereKey(collect($deletedImages)->pluck('id')->filter()->all())->delete();

        foreach ($newImages as $index => $image) {
            // Ensure image is an array
            if (! is_array($image)) {
                Log::warning('Skipping non-array gallery image', ['index' => $index, 'value' => $image]);

                continue;
            }

            Log::info('processing_image', $image);

            $id = $image['id'] ?? null;

            // Check for file in the image array first, then in separate galleryFiles array
            $file = $image['file'] ?? null;
            if (! $file && $galleryFiles && isset($galleryFiles[$index])) {
                $file = $galleryFiles[$index];
            }

            // Calculate order
            $order = $image['order'] ?? (ServicePageGalleryImage::max('order') + 1);

            // Try to find existing record in database (not just check if ID is present)
            $galleryImage = null;
            if ($id) {
                $galleryImage = $servicePage->galleryImages()->find($id);
            }

            if ($galleryImage) {
                // --- UPDATE EXISTING (record found in database) ---
                $updateData = [
                    'alt_en' => $image['alt_en'] ?? $galleryImage->alt_en,
                    'alt_ar' => $image['alt_ar'] ?? $galleryImage->alt_ar,
                    'order' => $order,
                ];

                // If a new file is uploaded, replace the old one
                if ($file instanceof \Illuminate\Http\UploadedFile) {
                    // Upload new file
                    $originalName = \App\Support\Helpers\UploadExtension::safeBaseName($file);
                    $extension = \App\Support\Helpers\UploadExtension::for($file);
                    $filename = $originalName.'_'.uniqid().'.'.$extension;
                    $file->move(public_path($storagePath), $filename);

                    $updateData['path'] = url('/').'/'.$storagePath.'/'.$filename;
                }

                $galleryImage->update($updateData);
                Log::info('Updated gallery image', ['id' => $id]);
            } else {
                // --- CREATE NEW (no existing record found) ---
                if ($file instanceof \Illuminate\Http\UploadedFile) {
                    $originalName = \App\Support\Helpers\UploadExtension::safeBaseName($file);
                    $extension = \App\Support\Helpers\UploadExtension::for($file);
                    $filename = $originalName.'_'.uniqid().'.'.$extension;

                    $file->move(public_path($storagePath), $filename);
                    $fullImagePath = url('/').'/'.$storagePath.'/'.$filename;

                    $newImage = ServicePageGalleryImage::create([
                        'service_page_id' => $servicePage->id,
                        'order' => $order,
                        'path' => $fullImagePath,
                        'alt_en' => $image['alt_en'] ?? '',
                        'alt_ar' => $image['alt_ar'] ?? '',
                    ]);
                    Log::info('Created new gallery image', ['id' => $newImage->id, 'path' => $fullImagePath]);
                } else {
                    Log::warning('No valid file for new gallery image', ['index' => $index, 'image' => $image, 'frontend_id' => $id]);
                }
            }
        }

        $this->imageService->deleteUnreferenced($savedPaths, $storagePath, ServicePageGalleryImage::class, 'path');
    }

    // =========================================================================
    // STATS
    // =========================================================================

    protected function createStats(ServicePage $servicePage, array $stats): void
    {
        foreach ($stats as $index => $stat) {
            ServicePageStat::create(array_merge($stat, [
                'service_page_id' => $servicePage->id,
                'order' => $stat['order'] ?? $index,
            ]));
        }
    }

    protected function updateStats(ServicePage $servicePage, array $stats): void
    {
        $servicePage->stats()->delete();
        $this->createStats($servicePage, $stats);
    }

    // =========================================================================
    // TESTIMONIALS
    // =========================================================================

    /**
     * Saves an uploaded image. Text (an existing URL) is returned as it is.
     */
    private function storeAvatarIfUploaded(mixed $avatar, string $storagePath): ?string
    {
        if (! $avatar instanceof UploadedFile) {
            return $avatar;
        }

        return $this->storeImage($avatar, $storagePath);
    }

    protected function createTestimonials(ServicePage $servicePage, array $testimonials): void
    {
        $storagePath = 'images/service-pages/avatars';

        foreach ($testimonials as $index => $testimonial) {
            // handle avatar if file uploaded or keep string/null
            $avatarPath = $this->storeAvatarIfUploaded($testimonial['avatar'] ?? null, $storagePath);

            ServicePageTestimonial::create(array_merge($testimonial, [
                'service_page_id' => $servicePage->id,
                'avatar' => $avatarPath ?? ($testimonial['avatar'] ?? null),
                'order' => $testimonial['order'] ?? $index,
            ]));
        }
    }

    protected function updateTestimonials(ServicePage $servicePage, array $testimonials): void
    {
        $storagePath = 'images/service-pages/avatars';

        DB::transaction(function () use ($servicePage, $testimonials, $storagePath) {

            // Existing testimonials keyed by id (if id exists)
            $existing = $servicePage->testimonials->keyBy('id');
            $savedAvatars = $existing->pluck('avatar')->all();

            // collect incoming ids (only numeric/non-empty ids)
            $incomingIds = collect($testimonials)->pluck('id')->filter()->values()->all();

            // 1) Delete testimonials that were removed in the incoming payload
            foreach ($existing as $id => $model) {
                if (! in_array($id, $incomingIds)) {
                    $model->delete();
                }
            }

            // 2) Update existing or create new
            foreach ($testimonials as $index => $testimonial) {
                if (! empty($testimonial['id']) && $existing->has($testimonial['id'])) {
                    // update existing
                    $model = $existing->get($testimonial['id']);

                    $avatarInput = $testimonial['avatar'] ?? null;

                    $avatarPath = $this->storeAvatarIfUploaded($avatarInput, $storagePath);

                    $model->update(array_merge($testimonial, [
                        'avatar' => $avatarPath ?? ($testimonial['avatar'] ?? $model->avatar),
                        'order' => $testimonial['order'] ?? $index,
                    ]));
                } else {
                    // create new testimonial
                    $avatarPath = $this->storeAvatarIfUploaded($testimonial['avatar'] ?? null, $storagePath);

                    ServicePageTestimonial::create(array_merge($testimonial, [
                        'service_page_id' => $servicePage->id,
                        'avatar' => $avatarPath ?? ($testimonial['avatar'] ?? null),
                        'order' => $testimonial['order'] ?? $index,
                    ]));
                }
            }

            $this->imageService->deleteUnreferenced($savedAvatars, $storagePath, ServicePageTestimonial::class, 'avatar');
        });
    }

    // =========================================================================
    // CTA SECTION
    // =========================================================================

    protected function createCtaSection(ServicePage $servicePage, ?array $data): void
    {
        if (! $data) {
            return;
        }

        ServicePageCtaSection::create(array_merge($data, [
            'service_page_id' => $servicePage->id,
        ]));
    }

    protected function updateCtaSection(ServicePage $servicePage, array $data): void
    {
        Log::info('cta_section_from_update', $data);
        $servicePage->ctaSection?->update($data)
            ?? $this->createCtaSection($servicePage, $data);
    }

    // =========================================================================
    // SERVICE FORM
    // =========================================================================

    protected function createServiceForm(ServicePage $servicePage, array $formData): void
    {
        // Extract title map
        $title = $formData['title'] ?? []; // {"ar": "...", "en": "..."}

        // Handle case where title might be JSON string
        if (is_string($title)) {
            $title = json_decode($title, true) ?? [];
        }

        $form = ServiceForm::create([
            'service_page_id' => $servicePage->id,
            'name_ar' => $title['ar'] ?? ($title['en'] ?? 'Service Form'),
            'name_en' => $title['en'] ?? ($title['ar'] ?? 'Service Form'),
            'is_active' => true,
            'version' => 1,
        ]);

        $fields = $formData['fields'] ?? [];
        foreach ($fields as $index => $fieldData) {
            $this->createServiceFormField($form, $fieldData, $index);
        }
    }

    protected function updateServiceForm(ServicePage $servicePage, array $formData): void
    {
        $form = $servicePage->form; // Access relationship directly\
        Log::info($form);

        $title = $formData['title'] ?? [];
        if (is_string($title)) {
            $title = json_decode($title, true) ?? [];
        }

        if (! $form) {
            // Create if not exists
            $this->createServiceForm($servicePage, $formData);

            return;
        }

        $form->update([
            'name_ar' => $title['ar'] ?? $form->name_ar,
            'name_en' => $title['en'] ?? $form->name_en,
            'version' => $form->version + 1,
        ]);

        // A form sent without `fields` changes its title only. An empty list deletes every field.
        if (! isset($formData['fields'])) {
            return;
        }

        $existingFields = $form->fields()->get()->keyBy('field_key');
        $incomingFields = $formData['fields'];
        $incomingKeys = [];

        foreach ($incomingFields as $index => $fieldData) {
            // Frontend sends "name" for key.
            $key = $fieldData['name'] ?? 'field_'.$index;
            $incomingKeys[] = $key;

            if ($existingFields->has($key)) {
                // Update
                $fieldModel = $existingFields->get($key);
                $this->updateServiceFormField($fieldModel, $fieldData, $index);
            } else {
                // Create
                $this->createServiceFormField($form, $fieldData, $index);
            }
        }

        $removed = $existingFields->whereNotIn('field_key', $incomingKeys);
        $answers = $this->submittedFiles->ofFields(ServiceFormField::whereKey($removed->modelKeys()));
        $removed->each->delete();
        DB::afterCommit(fn () => $this->submittedFiles->delete($answers));
    }

    protected function createServiceFormField(ServiceForm $form, array $fieldData, int $index): void
    {
        ServiceFormField::create($this->mapFieldData($form->id, $fieldData, $index));
    }

    protected function updateServiceFormField(ServiceFormField $field, array $fieldData, int $index): void
    {
        $field->update($this->mapFieldData($field->service_form_id, $fieldData, $index, $field));
    }

    /**
     * The columns of a field sent with its page. The page editor shows only some of a field's
     * settings, so what it leaves out keeps the saved value, as long as the field's type is the same.
     */
    protected function mapFieldData(int $formId, array $data, int $index, ?ServiceFormField $field = null): array
    {
        $typeMap = [
            'text' => 'short_text',
            'textarea' => 'long_text',
            'email' => 'email',
            'image' => 'image_upload',
            'file' => 'file_upload',
            'number' => 'number',
            'dropdown' => 'dropdown',
            'checkbox' => 'checkbox',
            'radio' => 'radio',
        ];

        $type = $data['type'] ?? $field?->field_type ?? 'text';
        $type = $typeMap[$type] ?? $type;
        $saved = $type === $field?->field_type ? $field : null;

        $labels = $data['label'] ?? [];
        if (is_string($labels)) {
            $labels = json_decode($labels, true) ?? [];
        }

        $placeholders = $data['placeholder'] ?? [];
        if (is_string($placeholders)) {
            $placeholders = json_decode($placeholders, true) ?? [];
        }

        if (is_string($data['options'] ?? null)) {
            $data['options'] = json_decode($data['options'], true) ?? [];
        }

        return [
            'service_form_id' => $formId,
            'field_key' => $data['name'] ?? 'field_'.uniqid(),
            'field_type' => $type,
            'label_ar' => $labels['ar'] ?? '',
            'label_en' => $labels['en'] ?? '',
            'placeholder_ar' => $placeholders['ar'] ?? null,
            'placeholder_en' => $placeholders['en'] ?? null,
            'is_required' => filter_var($data['required'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'order' => $data['order'] ?? $index,
            'options' => [
                'choices' => $data['options'] ?? $saved?->options['choices'] ?? [],
                'width' => $data['width'] ?? $saved?->options['width'] ?? 'full',
                'rows' => $data['rows'] ?? $saved?->options['rows'] ?? null,
                'accept' => $data['accept'] ?? $saved?->options['accept'] ?? null,
            ],
            'validation_rules' => $this->fieldRules($data, $saved) ?: null,
        ];
    }

    /**
     * A field's saved rules, with the file types of `accept` when that setting is new or changed.
     */
    private function fieldRules(array $data, ?ServiceFormField $saved): array
    {
        $rules = $saved?->validation_rules ?? [];
        $accept = $data['accept'] ?? null;

        if (! $saved && ($data['type'] ?? null) === 'image') {
            $rules = ['mime_types' => self::FORM_IMAGE_TYPES, 'file_size_kb' => 5120];
        }

        if ($accept !== null && $accept !== ($saved?->options['accept'] ?? null)) {
            unset($rules['mime_types']);

            if (str_starts_with($accept, 'image/')) {
                $rules['mime_types'] = self::FORM_IMAGE_TYPES;
            }
        }

        return $rules;
    }
}
