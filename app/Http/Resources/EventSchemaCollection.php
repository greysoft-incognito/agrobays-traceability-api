<?php

namespace App\Http\Resources;

use Toneflix\ResourceModifier\Services\Json\ResourceCollection;

class EventSchemaCollection extends ResourceCollection
{
    public $collects = EventSchemaResource::class;
}
