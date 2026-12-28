<?php

namespace App\Support\Http;

use Illuminate\Support\Facades\Log;

trait ApiResponse
{
    private const SERVER_ERROR_MESSAGE = 'Something went wrong. Please try again later.';

    // success response for successful data founded
    protected function successResponse($data, $status = 200, $message = 'Data Founded Successfully')
    {
        return response()->json([
            'data' => $data,
            'message' => $message,
        ], $status);
    }

    // The page links keep the request's filters, so page 2 is page 2 of the same list. They are
    // added here, after any cache was read, so one visitor's query never reaches another.
    protected function paginationResponse($data, $status = 200, $message = '')
    {
        $data->withQueryString();

        return response()->json([
            'data' => $data->items(),
            'pagination' => [
                'total' => $data->total(),
                'per_page' => $data->perPage(),
                'current_page' => $data->currentPage(),
                'last_page' => $data->lastPage(),
                'next_page_url' => $data->nextPageUrl(),
                'prev_page_url' => $data->previousPageUrl(),
            ],
            'message' => $message,
        ], $status);
    }

    // success response for no content
    protected function noContentResponse()
    {
        return response()->json(null, 404);
    }

    // success response for no model founded
    protected function notFoundResponse($message = 'Resource not found')
    {
        return response()->json([
            'status' => false,
            'message' => $message,
        ], 404);
    }

    // error response for failed request
    /**
     * A 4xx answer carries the given message. A server error (5xx, or a status that is not an
     * HTTP error code, such as an exception's code) is logged and answered with a fixed
     * message, because exception messages can show tables, queries and file paths.
     */
    protected function errorResponse($message, $status = 500)
    {
        $status = (int) $status;

        if ($status < 400 || $status > 599) {
            $status = 500;
        }

        if ($status >= 500) {
            Log::error('Request failed with a server error.', ['status' => $status, 'error' => $message]);
            $message = self::SERVER_ERROR_MESSAGE;
        }

        return response()->json([
            'message' => $message,
        ], $status);
    }
}
