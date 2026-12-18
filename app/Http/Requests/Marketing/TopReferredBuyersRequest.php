<?php

namespace App\Http\Requests\Marketing;

use App\Http\Requests\BaseFormRequest;

class TopReferredBuyersRequest extends BaseFormRequest
{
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
            // The promoter's account id.
            'promoter_id' => 'required|integer',
            'promoter_type' => 'required|in:user,organization',
        ];
    }
}
