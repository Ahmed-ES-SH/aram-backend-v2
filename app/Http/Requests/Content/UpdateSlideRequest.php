<?php

namespace App\Http\Requests\Content;

use App\Http\Requests\Concerns\DecodesJsonFields;
use App\Support\Helpers\UploadRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSlideRequest extends FormRequest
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
            // Only a new file changes the image; the current URL sent back is ignored.
            'image' => [Rule::excludeIf(! $this->hasFile('image')), ...explode('|', UploadRules::image())],
            'title' => 'sometimes|array',
            'description' => 'sometimes|array',
            'circle_1_color' => 'nullable|string|max:20',
            'circle_2_color' => 'nullable|string|max:20',
            'status' => 'sometimes|in:active,inactive',
        ];
    }
}
