<?php

namespace App\Http\Resources\Genealogy;

use App\Http\Resources\ApiCollection;

class BatchCollection extends ApiCollection
{
    public $collects = BatchResource::class;
}
