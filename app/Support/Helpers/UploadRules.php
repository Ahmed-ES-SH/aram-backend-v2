<?php

namespace App\Support\Helpers;

use Illuminate\Http\UploadedFile;

/**
 * Validation rules for the kinds of file the API accepts. Every route that takes a file
 * uses one of these, so SVG, HTML and scripts are refused before anything is saved.
 */
class UploadRules
{
    public const IMAGE_MIMES = 'jpg,jpeg,png,webp';

    public const DOCUMENT_MIMES = 'pdf,doc,docx,xls,xlsx,jpg,jpeg,png,webp';

    public const VIDEO_MIMES = 'mp4,webm,mov';

    /** The most files one checkout or service order may carry. */
    public const MAX_ORDER_FILES = 5;

    public static function image(int $maxKb = 5120): string
    {
        return 'image|mimes:'.self::IMAGE_MIMES.'|max:'.$maxKb;
    }

    /**
     * A field that takes a new image, or the saved URL of the current one sent back as text.
     *
     * @return list<string>
     */
    public static function imageOrSavedUrl(mixed $value): array
    {
        return ['nullable', ...explode('|', $value instanceof UploadedFile ? self::image() : 'string')];
    }

    public static function document(int $maxKb = 5120): string
    {
        return 'file|mimes:'.self::DOCUMENT_MIMES.'|max:'.$maxKb;
    }

    public static function video(int $maxKb = 40960): string
    {
        return 'file|mimes:'.self::VIDEO_MIMES.'|max:'.$maxKb;
    }
}
