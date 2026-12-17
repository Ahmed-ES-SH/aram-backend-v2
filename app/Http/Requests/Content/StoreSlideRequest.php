<?php

namespace App\Http\Requests\Content;

use Illuminate\Foundation\Http\FormRequest;

class StoreSlideRequest extends FormRequest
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
            'image' => 'required|string|max:255',
            'title' => 'required', // لأنه JSON
            'description' => 'required|array',
            'circle_1_color' => 'nullable|string|max:20',
            'circle_2_color' => 'nullable|string|max:20',
            'status' => 'required|in:active,inactive',
        ];
    }
}
