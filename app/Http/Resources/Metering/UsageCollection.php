<?php

namespace App\Http\Resources\Metering;

use App\Http\Resources\ApiCollection;

class UsageCollection extends ApiCollection
{
    public $collects = UsageResource::class;
}
