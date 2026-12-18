<?php

namespace App\Http\Requests\Blog;

use App\Http\Requests\BaseFormRequest;

/**
 * Filters for the admin article list.
 */
class ListArticlesRequest extends BaseFormRequest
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
            'category_id' => 'nullable|integer',
            'author_id' => 'nullable|integer',
            'status' => 'nullable|in:draft,published,archived',
            'from_date' => 'nullable|date',
            'to_date' => 'nullable|date',
            'search' => 'nullable|string|max:255',
        ];
    }
}
