<?php

namespace App\Http\Requests\Blog\Concerns;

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
}
