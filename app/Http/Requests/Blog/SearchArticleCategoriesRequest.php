<?php

namespace App\Http\Requests\Blog;

use App\Http\Requests\BaseFormRequest;

class SearchArticleCategoriesRequest extends BaseFormRequest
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
            'query' => 'required|string|max:255',
        ];
    }
}
