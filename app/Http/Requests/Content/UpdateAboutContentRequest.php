<?php

namespace App\Http\Requests\Content;

use App\Support\Helpers\UploadRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAboutContentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'first_section_title_en' => 'string|sometimes',
            'first_section_title_ar' => 'string|sometimes',
            'first_section_content_ar' => 'sometimes|string',
            'first_section_content_en' => 'sometimes|string',
            'second_section_title_en' => 'string|sometimes',
            'second_section_title_ar' => 'string|sometimes',
            'second_section_content_ar' => 'sometimes|string',
            'second_section_content_en' => 'sometimes|string',
            'thired_section_title_en' => 'string|sometimes',
            'thired_section_title_ar' => 'string|sometimes',
            'thired_section_content_ar' => 'sometimes|string',
            'thired_section_content_en' => 'sometimes|string',
            'fourth_section_title_en' => 'string|sometimes',
            'fourth_section_title_ar' => 'string|sometimes',
            'fourth_section_content_ar' => 'sometimes|string',
            'fourth_section_content_en' => 'sometimes|string',
            'first_section_image' => $this->imageRules('first_section_image'),
            'second_section_image' => $this->imageRules('second_section_image'),
            'thired_section_image' => $this->imageRules('thired_section_image'),
            'fourth_section_image' => $this->imageRules('fourth_section_image'),
            'show_map' => 'sometimes|boolean',
            'address' => 'nullable|string|max:255',
            'main_video' => 'nullable|string',
            'link_video' => 'nullable|string',
            // A file, or the link of one hosted elsewhere.
            'cooperation_pdf' => $this->hasFile('cooperation_pdf') ? UploadRules::document() : 'nullable|string|max:2048',
            'logo' => $this->imageRules('logo'),
        ];
    }

    /**
     * Only a new file changes an image, and null clears it; the current URL sent back is ignored.
     *
     * @return list<mixed>
     */
    private function imageRules(string $field): array
    {
        return [Rule::excludeIf(is_string($this->input($field))), 'nullable', ...explode('|', UploadRules::image())];
    }
}
