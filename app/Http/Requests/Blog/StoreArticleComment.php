<?php

namespace App\Http\Requests\Blog;

use App\Http\Requests\BaseFormRequest;
use App\Http\Requests\Blog\Concerns\TakesArticleFromRoute;
use App\Models\ArticleComment;
use App\Support\Auth\AccountAccess;
use Illuminate\Validation\Rule;

class StoreArticleComment extends BaseFormRequest
{
    use TakesArticleFromRoute;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return AccountAccess::type($this->user()) === 'user';
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'content' => 'required|string|max:'.ArticleComment::MAX_LENGTH,
            // A reply belongs under a comment of the same article.
            'parent_id' => ['nullable', Rule::exists('article_comments', 'id')->where('article_id', $this->input('article_id'))],
            'article_id' => ['required', $this->visibleArticle()],
        ];
    }
}
