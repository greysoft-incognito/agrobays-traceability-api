<?php

namespace App\Http\Resources\Workspace;

use Toneflix\ResourceModifier\Services\Json\ResourceCollection;

class AccessLogCollection extends ResourceCollection
{
    public $collects = AccessLogResource::class;
}
