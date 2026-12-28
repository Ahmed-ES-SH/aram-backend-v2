<?php

namespace App\Http\Requests\Marketing;

use App\Support\Helpers\UploadRules;

class UpdateNewsletterRequest extends StoreNewsletterRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $images = [];

        foreach (self::imageFields() as $field) {
            $images[$field] = UploadRules::newImage($this->input($field));
        }

        return ['subject' => 'sometimes|required|string|max:255'] + $images + parent::rules();
    }
}
