<?php

namespace App\Http\Requests\Content;

use App\Models\VariableData;
use App\Support\Helpers\UploadRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class UpdateVariableDataRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Every file is checked here, before the first one is saved.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [
            'id' => 'required|integer|exists:variable_data,id',
            'limit' => 'nullable|integer|min:1|max:'.VariableData::CONTENT_COLUMN_COUNT,
        ];

        foreach ($this->fileColumns() as $column) {
            $rules[$column] = $this->isVideo($column) ? UploadRules::video() : UploadRules::image();
        }

        return $rules;
    }

    /**
     * @return list<string> the columns that `limit` allows
     */
    public function columns(): array
    {
        return VariableData::contentColumnNames((int) ($this->input('limit') ?? VariableData::CONTENT_COLUMN_COUNT));
    }

    /**
     * A file that failed to upload counts too, so that its rule refuses it. Taken for a missing
     * value, it would empty the column.
     *
     * @return list<string> the columns sent as a file
     */
    public function fileColumns(): array
    {
        return array_values(array_filter($this->columns(), fn (string $column) => $this->file($column) instanceof UploadedFile));
    }

    public function isVideo(string $column): bool
    {
        $file = $this->file($column);

        return $file?->isValid() && str_starts_with((string) $file->getMimeType(), 'video/');
    }
}
