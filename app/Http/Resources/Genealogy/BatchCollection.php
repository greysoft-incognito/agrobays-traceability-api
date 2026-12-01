<?php

namespace App\Http\Resources\Genealogy;

use Toneflix\ResourceModifier\Services\Json\ResourceCollection;

class BatchCollection extends ResourceCollection
{
    public $collects = BatchResource::class;
}
