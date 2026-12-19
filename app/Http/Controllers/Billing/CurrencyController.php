<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\StoreCurrencyRequest;
use App\Http\Requests\Billing\UpdateCurrencyRequest;
use App\Models\Currency;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;

class CurrencyController extends Controller
{
    use ApiResponse;

    /**
     * List all currencies.
     *
     * @unauthenticated
     */
    public function index(): JsonResponse
    {
        return $this->successResponse(Currency::all());
    }

    /**
     * Add a currency.
     *
     * Admin only. The code must be unique.
     */
    public function store(StoreCurrencyRequest $request): JsonResponse
    {
        return $this->successResponse(Currency::create($request->validated()), 201);
    }

    /**
     * Show one currency.
     *
     * Admin only.
     */
    public function show(Currency $currency): JsonResponse
    {
        return $this->successResponse($currency);
    }

    /**
     * Update a currency.
     *
     * Admin only. Send only the fields to change; the code must stay unique.
     */
    public function update(UpdateCurrencyRequest $request, Currency $currency): JsonResponse
    {
        $currency->update($request->validated());

        return $this->successResponse($currency);
    }

    /**
     * Delete a currency.
     *
     * Admin only. Returns the deleted currency.
     */
    public function destroy(Currency $currency): JsonResponse
    {
        $currency->delete();

        return $this->successResponse($currency);
    }
}
