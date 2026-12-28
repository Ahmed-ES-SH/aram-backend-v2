<?php

namespace App\Services\Services;

use App\Models\ServiceFormSubmissionValue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;

/**
 * The files buyers sent as answers to a service form. The database deletes the answers of a
 * deleted page, form or field by itself, so the paths are read first and the files are deleted
 * once the rows are gone.
 */
class SubmittedFiles
{
    /**
     * @param  Builder  $fields  the form fields that are about to be deleted
     * @return list<string> paths on the public disk
     */
    public function ofFields(Builder $fields): array
    {
        // An answer in text can hold anything, so only a path in the submission's own folder counts.
        return ServiceFormSubmissionValue::whereIn('field_id', $fields->select('id'))
            ->get(['submission_id', 'value'])
            ->filter(fn (ServiceFormSubmissionValue $answer) => dirname((string) $answer->value) === "form_submissions/{$answer->submission_id}")
            ->pluck('value')
            ->all();
    }

    /**
     * @param  list<string>  $paths
     */
    public function delete(array $paths): void
    {
        Storage::disk('public')->delete($paths);
    }
}
