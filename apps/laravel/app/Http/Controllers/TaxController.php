<?php

namespace App\Http\Controllers;

use App\Services\PhilippineTaxService;
use Illuminate\Http\Request;

class TaxController extends Controller
{
    public function __invoke(Request $request, PhilippineTaxService $service)
    {
        $data = $request->validate(['gross' => 'required|numeric|min:1|max:10000000', 'basic' => 'required|numeric|min:1|lte:gross',
            'exempt' => 'sometimes|numeric|min:0|lte:gross', 'sss_basis' => 'sometimes|numeric|min:1|max:10000000',
            'pagibig_basis' => 'sometimes|numeric|min:1|max:10000000', 'union_dues' => 'sometimes|numeric|min:0|lte:gross',
            'other_deductions' => 'sometimes|numeric|min:0|lte:gross', 'annual_benefits' => 'sometimes|numeric|min:0|max:10000000']);

        return response()->json($service->calculate($data));
    }
}
