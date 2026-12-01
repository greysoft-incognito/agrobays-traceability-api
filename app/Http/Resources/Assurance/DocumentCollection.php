<?php

namespace App\Http\Resources\Assurance;

use Toneflix\ResourceModifier\Services\Json\ResourceCollection;

class DocumentCollection extends ResourceCollection
{
    public $collects = DocumentListResource::class;
}
