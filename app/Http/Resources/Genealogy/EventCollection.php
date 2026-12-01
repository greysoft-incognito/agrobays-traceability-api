<?php

namespace App\Http\Resources\Genealogy;

use App\Http\Resources\ApiCollection;

class EventCollection extends ApiCollection
{
    public $collects = EventResource::class;
}
