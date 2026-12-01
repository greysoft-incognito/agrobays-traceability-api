<?php

namespace App\Http\Resources\Genealogy;

use Toneflix\ResourceModifier\Services\Json\ResourceCollection;

class EventCollection extends ResourceCollection
{
    public $collects = EventResource::class;
}
