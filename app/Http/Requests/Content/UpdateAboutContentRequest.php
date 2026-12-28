<?php

namespace App\Http\Requests\Content;

use App\Support\Helpers\UploadRules;
use Illuminate\Foundation\Http\FormRequest;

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
            'first_section_title_en' => 'nullable|string|max:255',
            'first_section_title_ar' => 'nullable|string|max:255',
            'first_section_content_ar' => 'nullable|string',
            'first_section_content_en' => 'nullable|string',
            'second_section_title_en' => 'nullable|string|max:255',
            'second_section_title_ar' => 'nullable|string|max:255',
            'second_section_content_ar' => 'nullable|string',
            'second_section_content_en' => 'nullable|string',
            'thired_section_title_en' => 'nullable|string|max:255',
            'thired_section_title_ar' => 'nullable|string|max:255',
            'thired_section_content_ar' => 'nullable|string',
            'thired_section_content_en' => 'nullable|string',
            'fourth_section_title_en' => 'nullable|string|max:255',
            'fourth_section_title_ar' => 'nullable|string|max:255',
            'fourth_section_content_ar' => 'nullable|string',
            'fourth_section_content_en' => 'nullable|string',
            'first_section_image' => UploadRules::newImage($this->input('first_section_image')),
            'second_section_image' => UploadRules::newImage($this->input('second_section_image')),
            'thired_section_image' => UploadRules::newImage($this->input('thired_section_image')),
            'fourth_section_image' => UploadRules::newImage($this->input('fourth_section_image')),
            'show_map' => 'sometimes|boolean',
            'address' => 'nullable|string|max:255',
            'main_video' => 'nullable|string',
            'link_video' => 'nullable|string',
            // A file, or the link of one hosted elsewhere.
            'cooperation_pdf' => $this->hasFile('cooperation_pdf') ? UploadRules::document() : 'nullable|string|max:2048',
            'logo' => UploadRules::newImage($this->input('logo')),
        ];
    }
}
