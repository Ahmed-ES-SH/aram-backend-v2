<?php

namespace App\Http\Requests\Blog;

use App\Http\Requests\BaseFormRequest;
use App\Http\Requests\Blog\Concerns\TakesArticleFromRoute;
use App\Support\Auth\AccountAccess;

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
            'content' => 'required|string|max:255',
            'parent_id' => 'nullable|exists:article_comments,id',
            'article_id' => 'required|exists:articles,id',
        ];
    }
}
