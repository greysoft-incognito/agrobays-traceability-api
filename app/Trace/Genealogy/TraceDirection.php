<?php

namespace App\Trace\Genealogy;

enum TraceDirection: string
{
    case BACKWARD = 'backward';
    case FORWARD = 'forward';
}
