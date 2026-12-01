<?php

namespace App\Http\Resources\Assurance;

use Toneflix\ResourceModifier\Services\Json\ResourceCollection;

class ProfileCollection extends ResourceCollection
{
    public $collects = ProfileResource::class;
}
