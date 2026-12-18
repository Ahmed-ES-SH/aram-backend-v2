<?php

namespace App\Http\Requests\Blog;

use App\Http\Requests\BaseFormRequest;

class UpdateArticleCommentRequest extends BaseFormRequest
{
    /**
     * Only the comment's author can edit it.
     */
    public function authorize(): bool
    {
        return $this->route('comment')->user_id === $this->user()->id;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'content' => 'required|string|max:500',
        ];
    }
}
