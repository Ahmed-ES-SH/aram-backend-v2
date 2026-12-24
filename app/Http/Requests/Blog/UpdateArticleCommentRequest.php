<?php

namespace App\Http\Requests\Blog;

use App\Http\Requests\BaseFormRequest;
use App\Models\ArticleComment;
use App\Support\Auth\AccountAccess;

class UpdateArticleCommentRequest extends BaseFormRequest
{
    /**
     * Only the comment's author can edit it.
     */
    public function authorize(): bool
    {
        // Comments belong to user accounts, so an organization with the same id is not the author.
        return AccountAccess::owns($this->user(), 'user', $this->route('comment')->user_id);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'content' => 'required|string|max:'.ArticleComment::MAX_LENGTH,
        ];
    }
}
