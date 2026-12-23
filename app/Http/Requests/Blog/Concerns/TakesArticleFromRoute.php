<?php

namespace App\Http\Requests\Blog\Concerns;

use App\Support\Auth\AccountAccess;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * The new article URLs carry the article in the path; the old ones send it as
 * `article_id` in the body. This puts the path's article into `article_id`, so one
 * set of rules serves both until the old URLs go.
 */
trait TakesArticleFromRoute
{
    protected function prepareForValidation(): void
    {
        if ($this->route('article') !== null) {
            $this->merge(['article_id' => $this->route('article')]);
        }
    }

    /**
     * The article must exist, and be published unless the caller is an admin, so comments on
     * drafts and archived articles can be neither read nor written.
     */
    protected function visibleArticle(): Exists
    {
        $rule = Rule::exists('articles', 'id');

        return AccountAccess::isAdmin($this->user('sanctum')) ? $rule : $rule->where('status', 'published');
    }
}
