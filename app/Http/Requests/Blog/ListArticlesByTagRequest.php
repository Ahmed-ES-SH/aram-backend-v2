<?php

namespace App\Http\Requests\Blog;

use App\Http\Requests\BaseFormRequest;

class ListArticlesByTagRequest extends BaseFormRequest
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
            'tag_id' => 'required|integer|exists:tags,id',
            'category' => 'nullable|integer|exists:article_categories,id',
        ];
    }
}
