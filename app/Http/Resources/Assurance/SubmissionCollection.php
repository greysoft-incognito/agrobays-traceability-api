<?php

namespace App\Http\Resources\Assurance;

use App\Http\Resources\ApiCollection;

class SubmissionCollection extends ApiCollection
{
    public $collects = SubmissionResource::class;
}
