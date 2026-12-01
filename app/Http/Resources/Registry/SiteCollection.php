<?php

namespace App\Http\Resources\Registry;

use Toneflix\ResourceModifier\Services\Json\ResourceCollection;

class SiteCollection extends ResourceCollection
{
    public $collects = SiteResource::class;
}
