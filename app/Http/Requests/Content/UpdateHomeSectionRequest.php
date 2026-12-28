<?php

namespace App\Http\Requests\Content;

use App\Models\HomePage;
use App\Support\Helpers\UploadRules;
use Illuminate\Foundation\Http\FormRequest;

class UpdateHomeSectionRequest extends FormRequest
{
    private const MAX_VIDEO_KB = 30720;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [
            'limit_number' => 'nullable|integer|min:0|max:'.HomePage::CONTENT_COLUMN_COUNT,
            'image' => UploadRules::newImage($this->input('image')),
            // A file, or the link of a video hosted elsewhere.
            'video' => $this->hasFile('video') ? UploadRules::video(self::MAX_VIDEO_KB) : 'nullable|string|max:2048',
        ];

        foreach (HomePage::contentColumnNames((int) $this->query('limit_number', 0)) as $column) {
            $rules[$column] = ['required'];
        }

        // What the hero section shows; its column takes nothing else.
        $rules['column_30'] = ['sometimes', 'required', 'in:swiper,video'];

        return $rules;
    }
}
