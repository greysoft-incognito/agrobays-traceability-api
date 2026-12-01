<?php

namespace App\Http\Resources\Assurance;

use App\Http\Resources\ApiCollection;

class DocumentCollection extends ApiCollection
{
    public $collects = DocumentListResource::class;
}
