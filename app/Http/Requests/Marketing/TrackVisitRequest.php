<?php

namespace App\Http\Requests\Marketing;

use App\Http\Requests\BaseFormRequest;

class TrackVisitRequest extends BaseFormRequest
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
            'ref_code' => 'required|string|exists:promoters,referral_code',
        ];
    }
}
