<?php

namespace App\Http\Controllers;

use App\Models\District;
use App\Models\Province;

class LocationController extends Controller
{
    public function provinces()
    {
        return response()->json(
            Province::query()->orderBy('name_en')->get(['id', 'code', 'name_en', 'name_km'])
        );
    }

    public function districts(Province $province)
    {
        return response()->json(
            $province->districts()->orderBy('name_en')->get(['id', 'code', 'name_en', 'name_km'])
        );
    }

    public function communes(District $district)
    {
        return response()->json(
            $district->communes()->orderBy('name_en')->get(['id', 'code', 'name_en', 'name_km'])
        );
    }
}
