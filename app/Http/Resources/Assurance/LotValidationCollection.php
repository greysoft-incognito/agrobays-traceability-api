<?php

namespace App\Http\Resources\Assurance;

use Toneflix\ResourceModifier\Services\Json\ResourceCollection;

class LotValidationCollection extends ResourceCollection
{
    public $collects = LotValidationResource::class;
}
