<?php

namespace App\Http\Requests\Services;

use App\Models\ServiceFormField;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateServiceFormFieldRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $field = $this->route('serviceFormField');

        return [
            'field_key' => [
                'sometimes',
                'string',
                'max:100',
                'regex:/^[a-z][a-z0-9_]*$/',
                Rule::unique('service_form_fields')->where('service_form_id', $field?->service_form_id)->ignore($field),
            ],
            'field_type' => ['sometimes', 'string', Rule::in(ServiceFormField::FIELD_TYPES)],
            'label_ar' => 'sometimes|string|max:255',
            'label_en' => 'sometimes|string|max:255',
            'placeholder_ar' => 'nullable|string|max:255',
            'placeholder_en' => 'nullable|string|max:255',
            'options' => 'nullable|array',
            'options.choices' => 'nullable|array',
            'options.choices.*.value' => 'required_with:options.choices|string',
            'options.choices.*.label_ar' => 'required_with:options.choices|string',
            'options.choices.*.label_en' => 'required_with:options.choices|string',
            'validation_rules' => 'nullable|array',
            'order' => 'sometimes|integer|min:0',
            'visibility_logic' => 'nullable|array',
            'is_required' => 'sometimes|boolean',
        ];
    }

    /**
     * Refuse a new pattern that does not compile. It is checked here because a rule for one key of
     * `validation_rules` would drop the keys that have none.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            $pattern = $this->input('validation_rules.pattern');
            $saved = $this->route('serviceFormField')->validation_rules['pattern'] ?? null;

            if ($pattern !== null && $pattern !== $saved && ! (is_string($pattern) && ServiceFormField::isUsablePattern($pattern))) {
                $validator->errors()->add('validation_rules.pattern', __('validation.regex', ['attribute' => 'pattern']));
            }
        }];
    }

    public function messages(): array
    {
        return [
            'field_key.regex' => 'Field key must start with a letter and contain only lowercase letters, numbers, and underscores',
            'field_key.unique' => 'Field key already exists in this form',
            'field_type.in' => 'Invalid field type',
        ];
    }
}
