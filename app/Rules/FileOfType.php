<?php

namespace App\Rules;

use App\Support\Helpers\UploadExtension;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Symfony\Component\Mime\MimeTypes;

/**
 * Checks an upload's content against the types an admin listed for a form field: MIME types
 * (`application/pdf`), groups of them (`image/*`) or extensions (`pdf`).
 */
class FileOfType implements ValidationRule
{
    /**
     * @param  list<string>  $types
     */
    public function __construct(private array $types) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $allowed = Arr::flatten(array_map($this->mimeTypes(...), $this->types));

        foreach ($value instanceof UploadedFile ? $this->mimeTypesOf($value) : [] as $mimeType) {
            if (Str::is($allowed, $mimeType)) {
                return;
            }
        }

        $fail('validation.mimetypes')->translate(['values' => implode(', ', $this->types)]);
    }

    /**
     * @return list<string>
     */
    private function mimeTypes(string $type): array
    {
        return match (true) {
            $type === 'image/jpg' => ['image/jpeg'],
            str_contains($type, '/') => [$type],
            default => MimeTypes::getDefault()->getMimeTypes(ltrim(strtolower($type), '.')),
        };
    }

    /**
     * @return list<string>
     */
    private function mimeTypesOf(UploadedFile $file): array
    {
        $officeExtension = UploadExtension::office($file);

        return $officeExtension ? $this->mimeTypes($officeExtension) : [(string) $file->getMimeType()];
    }
}
