<?php

namespace App\Http\Requests\Blog;

use App\Http\Requests\BaseFormRequest;

class ListArticlesByStatusRequest extends BaseFormRequest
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
            // Free text matched against the titles and bodies.
            'query' => 'nullable|string|max:255',
            'category' => 'nullable|integer',
        ];
    }
}
