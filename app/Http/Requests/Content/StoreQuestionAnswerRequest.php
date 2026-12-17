<?php

namespace App\Http\Requests\Content;

use App\Http\Requests\BaseFormRequest;

use Illuminate\Foundation\Http\FormRequest;

class StoreQuestionAnswerRequest extends BaseFormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'question' => "required|string",
            'answer' => "required|string",
            'user_id' => "nullable|exists:users,id",
            'is_visible' => "nullable|boolean", // تحديد النوع كـ boolean
        ];
    }
}
