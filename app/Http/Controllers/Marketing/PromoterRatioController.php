<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Marketing\UpdatePromoterRatiosRequest;
use App\Models\PromoterRatio;
use App\Support\Http\ApiResponse;

class PromoterRatioController extends Controller
{
    use ApiResponse;

    /**
     * Show the commission ratios paid to promoters.
     *
     * `signup_ratio` is paid when a referred member verifies their email, and `purchase_ratio`
     * for each paid purchase. `visit_ratio` and `service_ratio` are stored but pay nothing.
     */
    public function show()
    {
        return $this->successResponse(PromoterRatio::findOrFail(1), 200);
    }

    /**
     * Change the commission ratios paid to promoters.
     */
    public function update(UpdatePromoterRatiosRequest $request)
    {
        $ratios = PromoterRatio::findOrFail(1);
        $ratios->update($request->validated());

        return $this->successResponse($ratios, 200);
    }
}
