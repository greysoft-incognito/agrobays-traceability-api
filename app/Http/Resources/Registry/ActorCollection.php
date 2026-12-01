<?php

namespace App\Http\Resources\Registry;

use Toneflix\ResourceModifier\Services\Json\ResourceCollection;

class ActorCollection extends ResourceCollection
{
    public $collects = ActorResource::class;
}
