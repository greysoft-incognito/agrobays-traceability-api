<?php

namespace App\Http\Resources\Workspace;

use App\Http\Resources\ApiCollection;

class WorkspaceCollection extends ApiCollection
{
    public $collects = WorkspaceResource::class;
}
