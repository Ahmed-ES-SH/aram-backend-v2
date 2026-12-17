<?php

namespace Database\Seeders\Core;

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
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

/**
 * Seeds the public service pages from the files in database/data/service_pages.
 * Each file holds one page; the order of the file names is the order of the pages.
 */
class ServicePageSeeder extends Seeder
{
    public function run(): void
    {
        Schema::disableForeignKeyConstraints();

        foreach ([
            ServicePage::class,
            ServicePageHeroSection::class,
            ServicePageProblemSection::class,
            ServicePageProblemItem::class,
            ServicePageSolutionSection::class,
            ServicePageSolutionFeature::class,
            ServicePageGalleryImage::class,
            ServicePageStat::class,
            ServicePageTestimonial::class,
            ServicePageCtaSection::class,
        ] as $model) {
            $model::truncate();
        }

        foreach (self::pages() as $data) {
            $this->seedPage($data);
        }

        Schema::enableForeignKeyConstraints();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function pages(): array
    {
        $files = glob(database_path('data/service_pages/*.php'));
        sort($files);

        return array_map(fn (string $file) => require $file, $files);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function seedPage(array $data): void
    {
        $page = ServicePage::create($data['page']);
        $pageKey = ['service_page_id' => $page->id];

        ServicePageHeroSection::create($pageKey + $data['hero']);

        $problemItems = $data['problem']['items'];
        unset($data['problem']['items']);
        $problem = ServicePageProblemSection::create($pageKey + $data['problem']);
        foreach ($problemItems as $item) {
            ServicePageProblemItem::create(['problem_section_id' => $problem->id] + $item);
        }

        $features = $data['solution']['features'];
        unset($data['solution']['features']);
        $solution = ServicePageSolutionSection::create($pageKey + $data['solution']);
        foreach ($features as $feature) {
            ServicePageSolutionFeature::create(['solution_section_id' => $solution->id] + $feature);
        }

        foreach ($data['gallery'] as $image) {
            ServicePageGalleryImage::create($pageKey + $image);
        }
        foreach ($data['stats'] as $stat) {
            ServicePageStat::create($pageKey + $stat);
        }
        foreach ($data['testimonials'] as $testimonial) {
            ServicePageTestimonial::create($pageKey + $testimonial);
        }

        ServicePageCtaSection::create($pageKey + $data['cta']);
    }
}
