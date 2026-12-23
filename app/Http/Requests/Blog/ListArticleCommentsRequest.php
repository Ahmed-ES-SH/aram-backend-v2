<?php

namespace App\Http\Requests\Blog;

use App\Http\Requests\BaseFormRequest;
use App\Http\Requests\Blog\Concerns\TakesArticleFromRoute;

class ListArticleCommentsRequest extends BaseFormRequest
{
    use TakesArticleFromRoute;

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
            'article_id' => ['required', 'integer', $this->visibleArticle()],
        ];
    }
}
