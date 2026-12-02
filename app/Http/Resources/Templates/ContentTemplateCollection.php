<?php

namespace App\Http\Resources\Templates;

use App\Http\Resources\ApiCollection;

class ContentTemplateCollection extends ApiCollection
{
    public $collects = ContentTemplateResource::class;
}
