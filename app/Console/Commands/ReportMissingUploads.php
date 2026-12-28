<?php

namespace App\Console\Commands;

use App\Models\ServicePageGalleryImage;
use App\Models\ServicePageHeroSection;
use App\Models\ServicePageSolutionFeature;
use App\Models\ServicePageTestimonial;
use App\Models\WebsiteVideo;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Lists rows whose uploaded file is gone, so an admin can upload it again. Before SVC-101,
 * SVC-202 and CONT-102 were fixed, ordinary edits could delete a file that a row still named.
 */
class ReportMissingUploads extends Command
{
    /** Model => its columns that hold an uploaded file's URL. */
    private const FILE_COLUMNS = [
        ServicePageHeroSection::class => ['hero_image', 'background_image'],
        ServicePageSolutionFeature::class => ['preview_image'],
        ServicePageGalleryImage::class => ['path'],
        ServicePageTestimonial::class => ['avatar'],
        WebsiteVideo::class => ['video_url', 'video_image'],
    ];

    protected $signature = 'uploads:report-missing';

    protected $description = 'List service page and website video rows whose uploaded file is missing; changes nothing';

    public function handle(): int
    {
        $missing = collect(self::FILE_COLUMNS)->flatMap(
            fn (array $columns, string $model) => collect($columns)->flatMap(fn (string $column) => $this->missingIn($model, $column))
        );

        if ($missing->isEmpty()) {
            $this->info('No uploaded file is missing.');

            return self::SUCCESS;
        }

        $this->table(['Row', 'Id', 'Column', 'URL'], $missing->all());

        return self::SUCCESS;
    }

    /**
     * @param  class-string<\Illuminate\Database\Eloquent\Model>  $model
     * @return Collection<int, array{string, int, string, string}>
     */
    private function missingIn(string $model, string $column): Collection
    {
        return $model::whereNotNull($column)->get(['id', $column])
            ->filter(fn ($row) => $this->isMissing($row->{$column}))
            ->map(fn ($row) => [class_basename($model), $row->id, $column, $row->{$column}])
            ->values();
    }

    /** Only URLs in the upload folders are files of this server; others are links or frontend assets. */
    private function isMissing(string $url): bool
    {
        $path = (string) parse_url($url, PHP_URL_PATH);

        return Str::startsWith($path, ['/images/', '/videos/']) && ! file_exists(public_path($path));
    }
}
