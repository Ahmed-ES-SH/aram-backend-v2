<?php

namespace App\Http\Requests\Marketing;

use App\Http\Requests\BaseFormRequest;

class ListActivitiesByTypeRequest extends BaseFormRequest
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
            'promoter_id' => 'required|integer|exists:promoters,promoter_id',
            'promoter_type' => 'required|in:user,organization',
            'activity_type' => 'required|in:signup,purchase,visit',
        ];
    }
}
