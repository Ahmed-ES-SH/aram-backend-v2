<?php

namespace App\Http\Requests\Content;

use App\Support\Helpers\UploadRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSlideRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // Multipart forms send these as JSON strings.
        foreach (['title', 'description'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => json_decode($this->input($field), true) ?? $this->input($field)]);
            }
        }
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
