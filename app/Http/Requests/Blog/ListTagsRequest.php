<?php

namespace App\Http\Requests\Blog;

use App\Http\Requests\BaseFormRequest;

class ListTagsRequest extends BaseFormRequest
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
            // 0 or missing means "pages of 40"; any other value returns that many tags, unpaged.
            'limit' => 'nullable|integer|min:0|max:100',
        ];
    }
}
