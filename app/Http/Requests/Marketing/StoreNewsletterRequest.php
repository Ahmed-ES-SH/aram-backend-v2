<?php

namespace App\Http\Requests\Marketing;

use App\Http\Requests\BaseFormRequest;
use App\Support\Helpers\UploadRules;

class StoreNewsletterRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'subject' => 'required|string|max:255',
            'content' => 'nullable|string',
            'section_1_title' => 'nullable|string|max:255',
            'section_1_description' => 'nullable|string',
            'section_1_image' => 'nullable|'.UploadRules::image(),
            'section_2_title' => 'nullable|string|max:255',
            'section_2_description' => 'nullable|string',
            'section_2_image' => 'nullable|'.UploadRules::image(),
            'section_3_title' => 'nullable|string|max:255',
            'section_3_description' => 'nullable|string',
            'section_3_image' => 'nullable|'.UploadRules::image(),
        ];
    }

    /**
     * The image fields, uploaded one by one after the newsletter is saved.
     *
     * @return list<string>
     */
    public static function imageFields(): array
    {
        return ['section_1_image', 'section_2_image', 'section_3_image'];
    }
}
