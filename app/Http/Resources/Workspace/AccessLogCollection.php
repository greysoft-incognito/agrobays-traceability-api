<?php

namespace App\Http\Resources\Workspace;

use App\Http\Resources\ApiCollection;

class AccessLogCollection extends ApiCollection
{
    public $collects = AccessLogResource::class;
}
