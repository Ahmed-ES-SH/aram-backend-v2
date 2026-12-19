<?php

namespace App\Http\Controllers\Content;

use App\Http\Controllers\Controller;
use App\Http\Requests\Content\StoreQuestionAnswerRequest;
use App\Models\QuestionAnswer;
use App\Support\Http\ApiResponse;

class QuestionAnswerController extends Controller
{
    use ApiResponse;

    /**
     * List every FAQ, newest first.
     *
     * Admin only. 12 per page.
     */
    public function index()
    {
        $Q_As = QuestionAnswer::orderBy('created_at', 'desc')->paginate(12);

        return $this->paginationResponse($Q_As, 200);
    }

    /**
     * List the visible FAQs, newest first.
     *
     * 12 per page.
     *
     * @unauthenticated
     */
    public function approvedQuestions()
    {
        $approvedQuestions = QuestionAnswer::where('is_visible', true)
            ->orderBy('created_at', 'desc')
            ->paginate(12);

        return $this->paginationResponse($approvedQuestions, 200);
    }

    /**
     * Add a FAQ.
     *
     * Admin only.
     */
    public function store(StoreQuestionAnswerRequest $request)
    {
        $data = $request->validated();
        $Q_A = QuestionAnswer::create($data);

        return $this->successResponse($Q_A, 201);
    }

    /**
     * Show one FAQ.
     *
     * Admin only.
     */
    public function show($id)
    {
        $Q_A = QuestionAnswer::findOrFail($id);

        return $this->successResponse($Q_A, 200);
    }

    /**
     * Update a FAQ.
     *
     * Admin only.
     */
    public function update(StoreQuestionAnswerRequest $request, $id)
    {
        $data = $request->validated();
        $Q_A = QuestionAnswer::findOrFail($id);
        $Q_A->update($data);

        return $this->successResponse($Q_A, 200);
    }

    /**
     * Delete a FAQ.
     *
     * Admin only.
     */
    public function destroy($id)
    {
        // البحث عن السجل باستخدام المعرف
        $Q_A = QuestionAnswer::findOrFail($id);
        $Q_A->delete(); // حذف السجل

        return $this->successResponse([], 200, 'Question and answer deleted successfully');
    }
}
