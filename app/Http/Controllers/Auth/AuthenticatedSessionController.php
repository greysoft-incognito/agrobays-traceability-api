<?php

namespace App\Http\Controllers\Auth;

use App\Enums\HttpStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Resources\AuthSessionResource;
use App\Http\Resources\DeviceTokenCollection;
use App\Http\Resources\MessageResource;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Validation\ValidationException;

class AuthenticatedSessionController extends Controller
{
    /**
     * Sign in with email and password and receive an API token.
     */
    public function store(LoginRequest $request)
    {
        $user = $request->authenticate() ?? $request->user();

        return $this->setUserData($request, $user);
    }

    public function setUserData(Request|LoginRequest $request, User $user)
    {
        $device = $request->userAgent();
        $user->tokens()->where('name', $device)->delete();
        $token = $user->createToken($device, ['user:access'], now()->addHours($request->boolean('remember') ? 8766 : 4));

        $user->save();

        return (new AuthSessionResource((object) ['token' => $token, 'user' => $user]))
            ->respond(HttpStatus::ACCEPTED, __('Login was successful'));
    }

    /**
     * The signed-in user in the active tenant.
     */
    public function me(Request $request)
    {
        return new UserResource($request->user());
    }

    public function getTokens(Request $request)
    {
        $tokens = $request->user()->tokens()
            ->get();

        return (new DeviceTokenCollection($tokens))->respond(HttpStatus::OK, __('Tokens retrieved successfully'));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request)
    {
        $request->user()->update([
            'last_seen' => now(),
        ]);

        $request->user()->currentAccessToken()->delete();

        return (new MessageResource)->respond(HttpStatus::ACCEPTED, __('You have been successfully logged out'));
    }

    /**
     * Destroy all selected authenticated sessions.
     */
    public function destroyTokens(Request $request)
    {
        $request->validate([
            'token_ids' => 'required|array',
        ], [
            'token_ids.required' => __('Please select at least one device to logout'),
        ]);

        $tokens = $request->user()->tokens()
            ->whereIn('id', $request->token_ids)
            ->whereNot('id', $request->user()->currentAccessToken()->id)
            ->get();

        $names = [];

        if ($tokens->count() > 0) {
            $names = $tokens->pluck('name')->map(function ($name) {
                $dev = new DeviceDetector($name);
                $dev->parse();
                $os = $dev->getOs();

                $osname = $os['name'] ?? 'Unknown Device';
                $osversion = $os['version'] ?? '0.00';

                return collect([$dev->getBrandName(), $osname, "(v{$osversion})"])->implode(' ');
            })->implode(', ');

            $tokens->each->delete();
        } else {
            throw ValidationException::withMessages(['tokens' => __('You are no longer logged in on any of the selected devices')]);
        }

        return (new MessageResource)->respond(HttpStatus::ACCEPTED, __('You have been successfully logged out of :0', [$names]));
    }

    /**
     * Authenticate the request for channel access.
     */
    public function broadcastingAuth(Request $request)
    {
        return Broadcast::auth($request);
    }
}
