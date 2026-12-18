<?php

namespace App\Http\Requests\Blog;

use App\Http\Requests\BaseFormRequest;

class SearchArticlesRequest extends BaseFormRequest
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
            'search_content' => 'required|string|min:2|max:255',
        ];
    }
}
