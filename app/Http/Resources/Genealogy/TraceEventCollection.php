<?php

namespace App\Http\Resources\Genealogy;

use Toneflix\ResourceModifier\Services\Json\ResourceCollection;

class TraceEventCollection extends ResourceCollection
{
    public $collects = TraceEventResource::class;
}
