<?php

namespace App\Http\Resources\Workspace;

use App\Http\Resources\ApiCollection;

class MemberCollection extends ApiCollection
{
    public $collects = MemberResource::class;
}
