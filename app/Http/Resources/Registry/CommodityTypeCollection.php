<?php

namespace App\Http\Resources\Registry;

use Toneflix\ResourceModifier\Services\Json\ResourceCollection;

class CommodityTypeCollection extends ResourceCollection
{
    public $collects = CommodityTypeResource::class;
}
