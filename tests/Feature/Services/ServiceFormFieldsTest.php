<?php

use App\Models\ServiceForm;
use App\Models\ServiceFormField;
use App\Models\ServiceFormSubmission;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/*
 * Service forms: what a page save keeps of its form, how answers are checked against each
 * field's settings, and which submitted files a delete removes.
 */

beforeEach(fn () => Storage::fake('public'));

function formAdmin(): Tests\TestCase
{
    return actingAsAccount(User::factory()->create(['role' => 'admin']));
}

function formWithField(array $field): ServiceFormField
{
    $form = ServiceForm::create(['service_page_id' => servicePage()->id, 'name_ar' => 'نموذج', 'name_en' => 'Form', 'is_active' => true]);

    return $form->fields()->create($field + ['field_key' => 'answer', 'field_type' => 'short_text', 'label_ar' => 'جواب', 'label_en' => 'Answer', 'order' => 0]);
}

function savePageForm(ServiceFormField $field, array $form): TestResponse
{
    return formAdmin()->putJson("/api/dashboard/service-pages/{$field->form->service_page_id}", ['form' => $form]);
}

/** The field as the page editor sends it back. */
function editorField(ServiceFormField $field, array $changes = []): array
{
    return $changes + [
        'name' => $field->field_key, 'type' => $field->field_type, 'required' => $field->is_required, 'order' => $field->order,
        'label' => ['ar' => $field->label_ar, 'en' => $field->label_en], 'placeholder' => ['ar' => $field->placeholder_ar, 'en' => $field->placeholder_en],
    ];
}

function answer(ServiceFormField $field, mixed $value, ?User $user = null): TestResponse
{
    return actingAsAccount($user ?? User::factory()->create())
        ->post("/api/service-forms/{$field->service_form_id}/submissions", ['fields' => [$field->field_key => $value]], ['Accept' => 'application/json']);
}

/** A Word file as LibreOffice can write it: its content reads as a plain zip. */
function wordFileReadAsZip(string $name): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'docx');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);
    foreach (['_rels/.rels', 'docProps/app.xml', 'word/document.xml', '[Content_Types].xml'] as $part) {
        $zip->addFromString($part, '<?xml version="1.0"?><part/>');
    }
    $zip->close();

    return new UploadedFile($path, $name, null, null, true);
}

/** A real image under another name; a fake upload would report the type its name suggests. */
function imageNamed(string $name): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'png');
    imagepng(imagecreatetruecolor(1, 1), $path);

    return new UploadedFile($path, $name, null, null, true);
}

describe('saving the page', function () {
    it('changes nothing when the form is sent back as it was read', function () {
        $field = formWithField([
            'field_type' => 'radio', 'is_required' => true, 'placeholder_ar' => 'اختر', 'placeholder_en' => 'Choose',
            'options' => ['choices' => [['value' => 'a', 'label_ar' => 'أ', 'label_en' => 'A']], 'width' => 'half', 'rows' => 2, 'accept' => null],
            'validation_rules' => ['max_length' => 5], 'visibility_logic' => ['depends_on' => 'other', 'condition' => 'not_empty'],
        ]);
        $read = fn () => formAdmin()->getJson("/api/dashboard/service-pages/{$field->form->service_page_id}")->assertOk()->json('data');
        $before = $read();

        savePageForm($field, ['title' => ['ar' => 'نموذج', 'en' => 'Form'], 'fields' => [editorField($field)]])->assertOk();

        $volatile = ['updated_at' => 0, 'version' => 0];
        $after = $read();
        expect(array_diff_key($after['form']['fields'][0], $volatile))->toEqual(array_diff_key($before['form']['fields'][0], $volatile))
            ->and(array_diff_key($after, ['form' => 0] + $volatile))->toEqual(array_diff_key($before, ['form' => 0] + $volatile));
    });

    it('takes the settings the editor sends over the saved ones', function () {
        $field = formWithField(['field_type' => 'file_upload', 'options' => ['choices' => [], 'accept' => '.pdf'], 'validation_rules' => ['mime_types' => ['application/pdf'], 'file_size_kb' => 100]]);

        savePageForm($field, ['fields' => [editorField($field, ['required' => true, 'accept' => 'image/*', 'width' => 'half'])]])->assertOk();

        expect($field->fresh())
            ->is_required->toBeTrue()
            ->options->toMatchArray(['accept' => 'image/*', 'width' => 'half'])
            ->validation_rules->toEqual(['mime_types' => ['image/jpeg', 'image/png', 'image/jpg', 'image/webp'], 'file_size_kb' => 100]);
    });

    it('drops the saved rules when the field gets another type', function () {
        $field = formWithField(['validation_rules' => ['max_length' => 5]]);

        savePageForm($field, ['fields' => [editorField($field, ['type' => 'number'])]])->assertOk();

        expect($field->fresh())->field_type->toBe('number')->validation_rules->toBeNull();
    });

    it('keeps the fields when only the form\'s title is sent, and deletes them for an empty list', function () {
        $field = formWithField([]);

        savePageForm($field, ['title' => ['en' => 'Brief']])->assertOk();
        expect($field->form->fresh())->name_en->toBe('Brief')->fields->toHaveCount(1);

        savePageForm($field, ['fields' => []])->assertOk();
        expect($field->form->fresh()->fields)->toHaveCount(0);
    });
});

describe('answers', function () {
    it('checks the file types an admin listed', function (array $types, Closure $file, bool $accepted) {
        $field = formWithField(['field_type' => 'file_upload', 'validation_rules' => ['mime_types' => $types]]);

        answer($field, $file())->assertStatus($accepted ? 201 : 422);
    })->with([
        'Word' => [['application/vnd.openxmlformats-officedocument.wordprocessingml.document'], fn () => wordFileReadAsZip('brief.docx'), true],
        'Word, by extension' => [['.docx'], fn () => wordFileReadAsZip('brief.docx'), true],
        'a zip where Word is asked for' => [['application/vnd.openxmlformats-officedocument.wordprocessingml.document'], fn () => wordFileReadAsZip('brief.zip'), false],
        'a Word file where PDF is asked for' => [['application/pdf'], fn () => wordFileReadAsZip('brief.docx'), false],
        'image/jpg' => [['image/jpg'], fn () => UploadedFile::fake()->image('photo.jpg'), true],
        'any image' => [['image/*'], fn () => UploadedFile::fake()->image('photo.png'), true],
        'an image where PDF is asked for' => [['application/pdf'], fn () => imageNamed('scan.pdf'), false],
    ]);

    it('saves a Word file under its own extension', function () {
        $field = formWithField(['field_type' => 'file_upload', 'validation_rules' => ['mime_types' => ['docx']]]);

        expect(answer($field, wordFileReadAsZip('brief.docx'))->assertCreated()->json('data.values.0.value'))->toEndWith('.docx');
    });

    it('checks a pattern as the admin typed it', function (string $pattern, string $right, string $wrong) {
        $field = formWithField(['validation_rules' => ['pattern' => $pattern]]);

        answer($field, $right)->assertCreated();
        answer($field, $wrong)->assertUnprocessable();
    })->with([
        'a slash' => ['^a/b$', 'a/b', 'a-b'],
        'an escaped slash' => ['^a\/b$', 'a/b', 'a-b'],
        'an escaped backslash before a slash' => ['^a\\\\/b$', 'a\\/b', 'a/b'],
        'a pipe and a comma' => ['^(a|b),c$', 'b,c', 'c'],
        'Arabic letters' => ['^[ء-ي]+$', 'سلام', 'salam'],
    ]);

    it('takes a choice with a comma or a quote', function (string $type) {
        $field = formWithField(['field_type' => $type, 'options' => ['choices' => [['value' => 'Red, blue'], ['value' => 'the "big" one']]]]);

        answer($field, 'Red, blue')->assertCreated();
        answer($field, 'the "big" one')->assertCreated();
        answer($field, 'Red')->assertUnprocessable();
    })->with(['dropdown', 'radio']);

    it('leaves the form open when a saved pattern does not compile', function () {
        answer(formWithField(['validation_rules' => ['pattern' => '[']]), 'anything')->assertCreated();
    });
});

describe('field settings', function () {
    it('refuses a new pattern that does not compile', function () {
        $field = formWithField([]);
        $new = ['field_key' => 'code', 'field_type' => 'short_text', 'label_ar' => 'رمز', 'label_en' => 'Code'];

        formAdmin()->postJson("/api/dashboard/service-forms/{$field->service_form_id}/fields", [...$new, 'validation_rules' => ['pattern' => '[']])
            ->assertJsonValidationErrorFor('validation_rules.pattern');
        formAdmin()->putJson("/api/dashboard/service-form-fields/{$field->id}", ['validation_rules' => ['pattern' => '[']])
            ->assertJsonValidationErrorFor('validation_rules.pattern');
        formAdmin()->postJson("/api/dashboard/service-forms/{$field->service_form_id}/fields", [...$new, 'validation_rules' => ['pattern' => '^a/b$']])->assertCreated();
    });

    it('keeps a field with an old bad pattern, and unknown rules, editable', function () {
        $rules = ['pattern' => '[', 'help_text' => 'Any'];
        $field = formWithField(['validation_rules' => $rules]);

        formAdmin()->putJson("/api/dashboard/service-form-fields/{$field->id}", ['label_en' => 'New', 'validation_rules' => $rules])->assertOk();

        expect($field->fresh())->label_en->toBe('New')->validation_rules->toEqual($rules);
    });

    it('answers 422 for null in a setting that must have a value', function (string $method, string $uri, array $body, string $field) {
        $saved = formWithField([]);
        $uri = strtr($uri, ['{field}' => $saved->id, '{form}' => $saved->service_form_id]);

        formAdmin()->json($method, $uri, [...$body, 'service_page_id' => $saved->form->service_page_id, $field => null])->assertJsonValidationErrorFor($field);
    })->with([
        'new form' => ['POST', '/api/dashboard/service-forms', ['name_ar' => 'أ', 'name_en' => 'A'], 'is_active'],
        'form' => ['PUT', '/api/dashboard/service-forms/{form}', [], 'is_active'],
        'new field' => ['POST', '/api/dashboard/service-forms/{form}/fields', ['field_key' => 'b', 'field_type' => 'number', 'label_ar' => 'أ', 'label_en' => 'A'], 'is_required'],
        'field, required' => ['PUT', '/api/dashboard/service-form-fields/{field}', [], 'is_required'],
        'field, order' => ['PUT', '/api/dashboard/service-form-fields/{field}', [], 'order'],
    ]);
});

it('deletes the submitted files with their page, form or field', function (Closure $delete) {
    $field = formWithField(['field_type' => 'image_upload']);
    $text = $field->form->fields()->create(['field_key' => 'note', 'field_type' => 'short_text', 'label_ar' => 'أ', 'label_en' => 'A', 'order' => 1]);
    $path = answer($field, UploadedFile::fake()->image('id.png'))->assertCreated()->json('data.values.0.value');
    // Another submission's text answer names a file that isn't its own.
    Storage::disk('public')->put('form_submissions/999/other.png', 'x');
    ServiceFormSubmission::latest('id')->first()->values()->create(['field_id' => $text->id, 'value' => 'form_submissions/999/other.png']);
    Storage::disk('public')->assertExists($path);

    $delete($field)->assertOk();

    Storage::disk('public')->assertMissing($path);
    Storage::disk('public')->assertExists('form_submissions/999/other.png');
})->with([
    'page' => [fn (ServiceFormField $field) => formAdmin()->deleteJson("/api/dashboard/service-pages/{$field->form->service_page_id}")],
    'form' => [fn (ServiceFormField $field) => formAdmin()->deleteJson("/api/dashboard/service-forms/{$field->service_form_id}")],
    'field' => [fn (ServiceFormField $field) => formAdmin()->deleteJson("/api/dashboard/service-form-fields/{$field->id}")],
    'page save without the field' => [fn (ServiceFormField $field) => savePageForm($field, ['fields' => []])],
]);
