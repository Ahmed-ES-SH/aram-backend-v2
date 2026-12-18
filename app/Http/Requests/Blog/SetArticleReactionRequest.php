<?php

namespace App\Http\Requests\Blog;

use App\Services\Blog\ArticleReactionService;
use Illuminate\Validation\Rule;

class SetArticleReactionRequest extends ArticleReactionRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return parent::rules() + [
            'interaction_type' => ['required', Rule::in(ArticleReactionService::types())],
        ];
    }
}
