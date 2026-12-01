<?php

namespace App\Http\Resources\Registry;

use App\Http\Resources\ApiCollection;

class ActorCollection extends ApiCollection
{
    public $collects = ActorResource::class;
}
