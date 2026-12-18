<?php

namespace App\Http\Controllers\Users;

use App\Http\Controllers\Controller;
use App\Http\Requests\Users\StoreTodoRequest;
use App\Http\Requests\Users\UpdateTodoRequest;
use App\Models\Todo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The signed-in account's own to-do list. Another account's todo answers 404.
 */
class TodoController extends Controller
{
    /**
     * List my todos.
     *
     * High priority first, then medium, then low; newest first within a priority.
     */
    public function index(Request $request): JsonResponse
    {
        $todos = Todo::where('user_id', $request->user()->id)
            ->orderByRaw("FIELD(priority, 'high', 'medium', 'low')")
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json(['status' => true, 'data' => $todos]);
    }

    /**
     * Add a todo.
     *
     * Priority defaults to `medium`.
     */
    public function store(StoreTodoRequest $request): JsonResponse
    {
        $todo = Todo::create([
            ...$request->validated(),
            'user_id' => $request->user()->id,
            'priority' => $request->validated('priority') ?? 'medium',
            'is_completed' => false,
        ]);

        return response()->json([
            'status' => true,
            'message' => 'Todo created successfully',
            'data' => $todo,
        ], 201);
    }

    /**
     * Get a todo.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $todo = $this->findOwnTodo($request, $id);

        if ($todo === null) {
            return $this->todoNotFound();
        }

        return response()->json(['status' => true, 'data' => $todo]);
    }

    /**
     * Update a todo.
     */
    public function update(UpdateTodoRequest $request, int $id): JsonResponse
    {
        $todo = $this->findOwnTodo($request, $id);

        if ($todo === null) {
            return $this->todoNotFound();
        }

        $todo->update($request->validated());

        return response()->json([
            'status' => true,
            'message' => 'Todo updated successfully',
            'data' => $todo,
        ]);
    }

    /**
     * Delete a todo.
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $todo = $this->findOwnTodo($request, $id);

        if ($todo === null) {
            return $this->todoNotFound();
        }

        $todo->delete();

        return response()->json(['status' => true, 'message' => 'Todo deleted successfully']);
    }

    private function findOwnTodo(Request $request, int $id): ?Todo
    {
        return Todo::where('user_id', $request->user()->id)->find($id);
    }

    private function todoNotFound(): JsonResponse
    {
        return response()->json(['status' => false, 'message' => 'Todo not found'], 404);
    }
}
