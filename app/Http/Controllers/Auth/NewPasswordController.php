<?php

namespace App\Http\Controllers\Auth;

use App\Enums\HttpStatus;
use App\Helpers\Provider;
use App\Helpers\Url;
use App\Http\Controllers\Controller;
use App\Http\Resources\MessageResource;
use App\Models\PasswordCodeResets;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;

class NewPasswordController extends Controller
{
    /**
     * Handle an incoming new password request.
     *
     * @return JsonResponse
     *
     * @throws ValidationException
     */
    public function store(Request $request)
    {
        $this->validate($request, [
            'code' => ['required'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        // Try the raw submitted value first: this is how a hand-entered OTP
        // is actually stored. Only fall back to treating it as a base64url
        // "code|hash" link if it isn't a known code outright -- decoding an
        // arbitrary OTP as base64 can spuriously succeed and happen to
        // contain a '|' byte, which would otherwise misclassify a valid,
        // unexpired code as an expired link purely by chance.
        $code = PasswordCodeResets::firstWhere('code', $request->code);
        $error = 'The code you provided has expired or does not exist.';

        if (! $code) {
            $decoded = Url::base64urlDecode($request->code);

            if (str($decoded)->contains('|')) {
                $decoded = str($decoded)->explode('|')->first();
                $error = 'The link you followed has expired, please request a new reset link.';
                $code = PasswordCodeResets::firstWhere('code', $decoded);
            }
        }

        // check if it has not expired: the default time is 30 seconds
        if (! $code || $code->created_at->diffInSeconds(now()) >= Provider::config('token_lifespan', 30)) {
            $code && $code->delete();

            throw ValidationException::withMessages(['code' => __($error)]);
        }

        // find user's email
        $user = User::firstWhere('email', $code->email);

        // Here we will attempt to reset the user's password.
        $user->update(['password' => $request->password]);

        // delete current code
        $code->delete();

        return (new MessageResource)->respond(HttpStatus::ACCEPTED, __('Your password has successfully been changed.'));
    }

    /**
     * Handle an incoming check password request.
     *
     * @return JsonResponse
     *
     * @throws ValidationException
     */
    public function check(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'code' => ['required'],
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        // Try the raw submitted value first: this is how a hand-entered OTP
        // is actually stored. Only fall back to treating it as a base64url
        // "code|hash" link if it isn't a known code outright -- decoding an
        // arbitrary OTP as base64 can spuriously succeed and happen to
        // contain a '|' byte, which would otherwise misclassify a valid,
        // unexpired code as an expired link purely by chance.
        $code = PasswordCodeResets::firstWhere('code', $request->code);
        $error = 'The code you provided has expired or does not exist.';

        if (! $code) {
            $decoded = Url::base64urlDecode($request->code);

            if (str($decoded)->contains('|')) {
                $decoded = str($decoded)->explode('|')->first();
                $error = 'The link you followed has expired, please request a new reset link.';
                $code = PasswordCodeResets::firstWhere('code', $decoded);
            }
        }

        // check if it has not expired: the default time is 30 seconds
        if (! $code || $code->created_at->diffInSeconds(now()) >= Provider::config('token_lifespan', 30)) {
            $code && $code->delete();

            throw ValidationException::withMessages(['code' => __($error)]);
        }

        return (new MessageResource)->respond(HttpStatus::ACCEPTED, __('Your reset code is valid, you can change your password now.'));
    }
}
