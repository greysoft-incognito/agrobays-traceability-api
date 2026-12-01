<?php

namespace App\Http\Resources\Registry;

use Toneflix\ResourceModifier\Services\Json\ResourceCollection;

class OriginCollection extends ResourceCollection
{
    public $collects = OriginResource::class;
}
