<?php

namespace App\Http\Resources\Genealogy;

use Toneflix\ResourceModifier\Services\Json\ResourceCollection;

class TraceStepCollection extends ResourceCollection
{
    public $collects = TraceStepResource::class;
}
