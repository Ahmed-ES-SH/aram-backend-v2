<?php

namespace App\Http\Requests\Blog;

use App\Http\Requests\BaseFormRequest;
use App\Support\Auth\AccountAccess;

class StoreArticleComment extends BaseFormRequest
{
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
            'parent_id' => 'nullable|exists:article_comments,id', // الحقل اختياري لكن إذا أُرسل يجب أن يكون معرفًا صالحًا
            'article_id' => 'required|exists:articles,id',
        ];
    }
}
