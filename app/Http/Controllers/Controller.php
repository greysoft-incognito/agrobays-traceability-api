<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;

abstract class Controller extends BaseController
{
    use AuthorizesRequests;
    use ValidatesRequests;

    public const MAX_PER_PAGE = 100;

    /**
     * The requested page size, capped so list endpoints stay bounded.
     */
    protected function perPage(Request $request, int $default = 30): int
    {
        return max(1, min(self::MAX_PER_PAGE, $request->integer('per_page', $default)));
    }
}
