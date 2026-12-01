<?php

namespace App\Http\Resources\Registry;

use Toneflix\ResourceModifier\Services\Json\ResourceCollection;

class DictionaryKeyCollection extends ResourceCollection
{
    public $collects = DictionaryKeyResource::class;
}
