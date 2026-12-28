<?php

namespace App\Http\Requests\Content;

use App\Http\Requests\BaseFormRequest;

class UpdateSocialAccountsRequest extends BaseFormRequest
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
            'whatsapp_number' => ['nullable', 'string', 'regex:/^\+?[0-9]{7,16}$/'], // رقم هاتف بصيغة صحيحة
            'gmail_account' => ['nullable', 'email', 'max:255', 'ends_with:@gmail.com'], // يجب أن يكون بريد Gmail
            'official_account' => ['nullable', 'string', 'max:255'], // يجب أن يكون رابط URL
            'facebook_account' => ['nullable', 'string', 'max:255'], // يجب أن يكون رابط URL
            'x_account' => ['nullable', 'string', 'max:255'], // X (تويتر سابقًا)
            'youtube_account' => ['nullable', 'string', 'max:255'], // رابط يوتيوب
            'instgram_account' => ['nullable', 'string', 'max:255'], // رابط انستجرام
            'snapchat_account' => ['nullable', 'string', 'max:255'], // رابط سناب شات
            'tiktok_account' => ['nullable', 'string', 'max:255'], // رابط سناب شات
            'official_state' => ['sometimes', 'boolean'],
            'gmail_state' => ['sometimes', 'boolean'],
            'facebook_state' => ['sometimes', 'boolean'],
            'x_state' => ['sometimes', 'boolean'],
            'youtube_state' => ['sometimes', 'boolean'],
            'instgram_state' => ['sometimes', 'boolean'],
            'snapchat_state' => ['sometimes', 'boolean'],
            'tiktok_state' => ['sometimes', 'boolean'],
        ];
    }
}
