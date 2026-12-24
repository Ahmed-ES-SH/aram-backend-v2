<?php

namespace App\Http\Requests\Content;

use App\Http\Requests\Concerns\DecodesJsonFields;
use App\Support\Helpers\UploadRules;
use Illuminate\Foundation\Http\FormRequest;

class StoreSlideRequest extends FormRequest
{
    use DecodesJsonFields;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->decodeJsonFields('title', 'description');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'image' => 'required|'.UploadRules::image(),
            'title' => 'required|array',
            'description' => 'required|array',
            'circle_1_color' => 'nullable|string|max:20',
            'circle_2_color' => 'nullable|string|max:20',
            'status' => 'required|in:active,inactive',
        ];
    }
}
