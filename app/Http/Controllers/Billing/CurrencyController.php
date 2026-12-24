<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\StoreCurrencyRequest;
use App\Http\Requests\Billing\UpdateCurrencyRequest;
use App\Models\Currency;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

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
     * Admin only. The code must be unique. Making it the default replaces the previous default.
     */
    public function store(StoreCurrencyRequest $request): JsonResponse
    {
        return $this->successResponse($this->save(new Currency, $request->validated()), 201);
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
     * Admin only. Send only the fields to change; the code must stay unique. Making it the
     * default replaces the previous default.
     */
    public function update(UpdateCurrencyRequest $request, Currency $currency): JsonResponse
    {
        return $this->successResponse($this->save($currency, $request->validated()));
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

    /**
     * @param  array<string, mixed>  $data
     */
    private function save(Currency $currency, array $data): Currency
    {
        DB::transaction(function () use ($currency, $data) {
            if ($data['is_default'] ?? false) {
                Currency::where('is_default', true)->update(['is_default' => false]);
            }

            $currency->fill($data)->save();
        });

        return $currency->refresh();
    }
}
