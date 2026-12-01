<?php

namespace App\Http\Resources\Registry;

use App\Http\Resources\ApiCollection;

class SiteCollection extends ApiCollection
{
    public $collects = SiteResource::class;
}
