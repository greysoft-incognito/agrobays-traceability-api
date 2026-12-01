<?php

namespace App\Http\Controllers\Registry;

use App\Core\Registry\Models\CommodityType;
use App\Enums\HttpStatus;
use App\Helpers\Provider;
use App\Http\Controllers\Controller;
use App\Http\Resources\Registry\CommodityTypeCollection;
use Illuminate\Http\Request;

class CommodityController extends Controller
{
    /**
     * Commodity types configured for the tenant.
     */
    public function index(Request $request)
    {
        $commodities = CommodityType::query()->orderBy('key')->paginate($this->perPage($request));

        return Provider::response()->success(new CommodityTypeCollection($commodities), HttpStatus::OK, [
            'message' => HttpStatus::message(HttpStatus::OK),
        ]);
    }
}
