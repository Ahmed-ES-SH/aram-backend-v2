<?php

namespace App\Http\Requests\Content;

use App\Http\Requests\BaseFormRequest;
use App\Support\Helpers\UploadRules;

class StoreSubCategoryRequest extends BaseFormRequest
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
            'title_en' => 'required|string|max:255',
            'title_ar' => 'required|string|max:255',
            'bg_color' => ['required', 'regex:/^#(?:[0-9a-fA-F]{3}){1,2}$/'],
            'icon_name' => 'required|string|max:255',
            'image' => 'required|'.UploadRules::image(),
            'parent_id' => 'required|exists:categories,id',
            // Off until the admin switches it on, unless sent.
            'is_active' => 'sometimes|boolean',
        ];
    }
}
