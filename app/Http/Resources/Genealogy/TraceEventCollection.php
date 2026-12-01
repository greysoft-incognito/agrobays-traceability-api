<?php

namespace App\Http\Resources\Genealogy;

use App\Http\Resources\ApiCollection;

class TraceEventCollection extends ApiCollection
{
    public $collects = TraceEventResource::class;
}
