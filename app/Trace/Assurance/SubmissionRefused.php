<?php

namespace App\Trace\Assurance;

use RuntimeException;

/**
 * An authority refused a filing or a status check, with the reason it gave.
 */
class SubmissionRefused extends RuntimeException {}
