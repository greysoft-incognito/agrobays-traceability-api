<?php

namespace App\Http\Resources\Registry;

use App\Http\Resources\ApiCollection;

class FactCollection extends ApiCollection
{
    public $collects = FactResource::class;
}
