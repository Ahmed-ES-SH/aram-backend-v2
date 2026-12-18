<?php

namespace App\Http\Requests\Marketing;

use App\Http\Requests\BaseFormRequest;

class ListCouponsRequest extends BaseFormRequest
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
            // Free text matched against the code, title and description.
            'query' => 'nullable|string|max:255',
            'type' => 'nullable|in:user,organization,general',
            'benefit_type' => 'nullable|in:percentage,fixed,free_card',
            // Older name of benefit_type, still read by the list.
            'benefitType' => 'nullable|in:percentage,fixed,free_card',
            'status' => 'nullable|in:active,inactive,expired',
            // One category id, or several separated by commas.
            'category_id' => 'nullable|string|max:255',
            'dateFrom' => 'nullable|date',
            'dateTo' => 'nullable|date',
        ];
    }
}
