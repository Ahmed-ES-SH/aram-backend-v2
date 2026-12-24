<?php

namespace App\Http\Controllers\Content;

use App\Http\Controllers\Controller;
use App\Http\Requests\Content\UpdateVariableDataRequest;
use App\Http\Resources\Content\MainSectionResource;
use App\Models\VariableData;
use App\Services\Media\ImageService;
use App\Support\Http\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class VariableDataController extends Controller
{
    use ApiResponse;

    private const IMAGE_FOLDER = 'images/variablesData';

    private const VIDEO_FOLDER = 'videos/variablesData';

    protected $imageservice;

    public function __construct(ImageService $imageService)
    {
        $this->imageservice = $imageService;
    }

    /**
     * Update one block of editable site data.
     *
     * Admin only. Send `id` and the `column_N` fields to change, 1 to 30 (`limit` lowers the last one read).
     * A column is text, a list or an object, or an image or video file, which is saved and its link stored.
     */
    public function updateVariablesData(UpdateVariableDataRequest $request)
    {
        $model = VariableData::findOrFail($request->integer('id'));
        $files = $request->fileColumns();
        $sent = array_filter($request->columns(), fn (string $column) => $request->has($column));

        $model->update(VariableData::encodeColumns($request->only(array_diff($sent, $files))));

        foreach ($files as $column) {
            [$folder, $otherFolder] = $request->isVideo($column) ? [self::VIDEO_FOLDER, self::IMAGE_FOLDER] : [self::IMAGE_FOLDER, self::VIDEO_FOLDER];

            // The uploader deletes the old file from the new file's folder only; a video can replace an image.
            $this->imageservice->deleteStored([$model->getAttribute($column)], $otherFolder);
            $this->imageservice->ImageUploaderwithvariable($request, $model, $folder, $column);
        }

        return $this->successResponse(Arr::only($model->decodedColumns(), $sent), 200);
    }

    /**
     * Show one block of editable site data.
     *
     * Send `id`; `limit` (1 to 100) caps the columns, and there are 30 at most. Empty columns are left out.
     *
     * @unauthenticated
     */
    public function getVariablesData(Request $request)
    {
        $request->validate([
            'id' => 'required|exists:variable_data,id',
            'limit' => 'nullable|integer|min:1|max:100',
        ]);

        $columns = VariableData::findOrFail($request->id)
            ->decodedColumns((int) ($request->input('limit') ?? VariableData::CONTENT_COLUMN_COUNT));

        return $this->successResponse(array_filter($columns, fn (mixed $value) => $value !== null), 200);
    }

    /**
     * Show the four main home page sections.
     *
     * @unauthenticated
     */
    public function getMainSections()
    {
        $sectionIds = [1, 2, 3, 4];
        $sections = VariableData::whereIn('id', $sectionIds)->get();

        $result = [];

        foreach ($sections as $section) {
            $resource = new MainSectionResource($section);
            $result = array_merge($result, $resource->toArray(request()));
        }

        return $this->successResponse($result, 200);
    }
}
