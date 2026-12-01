<?php

namespace App\Http\Controllers\Auth;

use App\Enums\HttpStatus;
use App\Helpers\Provider;
use App\Http\Controllers\Controller;
use App\Http\Resources\AuthSessionResource;
use App\Services\Auth\PhoneLogin;
use Illuminate\Http\Request;

/**
 * Phone and one-time-code sign in for field staff.
 */
class PhoneLoginController extends Controller
{
    public function __construct(protected PhoneLogin $login) {}

    /**
     * Send a sign-in code by SMS. Always answers the same way, whether or not the phone is registered.
     */
    public function request(Request $request)
    {
        $request->validate(['phone' => ['required', 'string', 'max:24']]);

        $this->login->requestCode($request->string('phone'));

        return Provider::response()->success(['data' => ['expires_in' => PhoneLogin::CODE_TTL_MINUTES * 60]], HttpStatus::ACCEPTED, [
            'message' => __('If this phone is registered, a sign-in code is on its way.'),
        ]);
    }

    /**
     * Exchange a sign-in code for a long-lived device token and the field actor.
     */
    public function verify(Request $request)
    {
        $validated = $request->validate([
            'phone' => ['required', 'string', 'max:24'],
            'code' => ['required', 'string', 'size:6'],
            'device_name' => ['required', 'string', 'max:120'],
        ]);

        $session = $this->login->verify($validated['phone'], $validated['code'], $validated['device_name']);

        return Provider::response()->success(new AuthSessionResource((object) $session), HttpStatus::ACCEPTED, [
            'message' => __('Signed in.'),
        ]);
    }
}
