<?php

namespace App\Http\Resources\Registry;

use Toneflix\ResourceModifier\Services\Json\ResourceCollection;

class FactCollection extends ResourceCollection
{
    public $collects = FactResource::class;
}
