<?php

namespace App\Http\Controllers\Organizations;

use App\Http\Controllers\Controller;
use App\Models\OrganizationTermsCondition;
use App\Support\Http\ApiResponse;

class OrganizationTermsConditionController extends Controller
{
    use ApiResponse;

    public function index()
    {
        try {
            $points = OrganizationTermsCondition::all();

            return $this->successResponse($points, 200);
        } catch (\Exception $e) {
            return $this->errorResponse('Faild Error', ['message' => $e->getMessage()], 500);
        }
    }
}
