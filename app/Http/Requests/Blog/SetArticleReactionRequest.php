<?php

namespace App\Http\Requests\Blog;

use App\Services\Blog\ArticleReactionService;
use Illuminate\Validation\Rule;

/**
 * A reaction needs an article the caller can read; taking one back works on any article.
 */
class SetArticleReactionRequest extends ArticleReactionRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'article_id' => ['required', 'integer', $this->visibleArticle()],
            'interaction_type' => ['required', Rule::in(ArticleReactionService::types())],
        ];
    }
}
