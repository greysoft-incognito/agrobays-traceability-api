<?php

namespace App\Http\Controllers\Registry;

use App\Core\Registry\Models\CommodityType;
use App\Enums\HttpStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Registry\StoreCommodityRequest;
use App\Http\Resources\Registry\CommodityTypeCollection;
use App\Http\Resources\Registry\CommodityTypeResource;
use Illuminate\Http\Request;

class CommodityController extends Controller
{
    /**
     * Commodity types configured for the tenant.
     */
    public function index(Request $request)
    {
        $commodities = CommodityType::query()->orderBy('key')->paginate($this->perPage($request));

        return new CommodityTypeCollection($commodities);
    }

    /**
     * Add a commodity the workspace trades.
     */
    public function store(StoreCommodityRequest $request)
    {
        $commodity = CommodityType::create($request->validated());

        return (new CommodityTypeResource($commodity))->respond(HttpStatus::CREATED, __('Commodity added.'));
    }

    /**
     * Rename a commodity or change its grades, stages or piece count. The key and unit stay fixed.
     */
    public function update(StoreCommodityRequest $request, CommodityType $commodity)
    {
        $commodity->update($request->validated());

        return (new CommodityTypeResource($commodity))->respond(HttpStatus::ACCEPTED, __('Commodity updated.'));
    }
}
