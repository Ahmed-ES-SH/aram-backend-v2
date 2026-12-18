<?php

namespace App\Http\Requests\Blog;

use App\Http\Requests\BaseFormRequest;
use App\Http\Requests\Blog\Concerns\TakesArticleFromRoute;
use App\Support\Auth\AccountAccess;

/**
 * Names the article a user reacts to. Only user accounts can react.
 */
class ArticleReactionRequest extends BaseFormRequest
{
    use TakesArticleFromRoute;

    public function authorize(): bool
    {
        return AccountAccess::type($this->user()) === 'user';
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'article_id' => 'required|integer|exists:articles,id',
        ];
    }
}
