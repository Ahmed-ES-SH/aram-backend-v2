<?php

namespace App\Http\Requests\Marketing;

class UpdateNewsletterRequest extends StoreNewsletterRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['subject' => 'sometimes|required|string|max:255'] + parent::rules();
    }
}
