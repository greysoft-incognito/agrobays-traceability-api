<?php

namespace App\Http\Controllers\Auth;

use App\Enums\HttpStatus;
use App\Helpers\Provider;
use App\Http\Controllers\Controller;
use App\Http\Resources\RegistrationStatusResource;
use App\Http\Resources\UserResource;
use App\Models\User;
use Carbon\Carbon;
use DeviceDetector\DeviceDetector;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class RegisteredUserController extends Controller
{
    /**
     * Say whether sign-ups are open, so clients only offer sign-up when it works.
     *
     * @unauthenticated
     */
    public function status(): RegistrationStatusResource
    {
        return new RegistrationStatusResource(['open' => (bool) Provider::config('registration_open', false)]);
    }

    /**
     * Handle an incoming registration request.
     *
     *
     * @throws ValidationException
     */
    public function store(Request $request)
    {
        if (! Provider::config('registration_open', false)) {
            throw new AccessDeniedHttpException(__('Sign-ups are closed. Ask a workspace admin to add you.'));
        }

        $this->validate($request, [
            'name' => ['required_without:firstname', 'string', 'max:255'],
            'email' => ['required_without:phone', 'string', 'email', 'max:255', 'unique:users,email'],
            'phone' => 'required_without:email|string|max:255|unique:users,phone',
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'firstname' => ['nullable', 'string', 'max:255'],
            'lastname' => ['nullable', 'string', 'max:255'],
        ], [
            'name.required_without' => 'Please enter your fullname.',
        ], [
            'email' => 'Email Address',
            'phone' => 'Phone Number',
        ]);

        $user = $this->createUser($request);

        return $this->setUserData($request, $user);
    }

    /**
     * Create a new user based on the provided data.
     *
     * @return User
     */
    public function createUser(Request $request)
    {
        $firstname = str($request->get('name'))->explode(' ')->first(null, $request->firstname);
        $lastname = str($request->get('name'))->explode(' ')->last(fn ($n) => $n !== $firstname, $request->lastname);

        $user = User::create([
            'role' => 'user',
            'type' => $request->get('type', 'default'),
            'email' => $request->get('email'),
            'phone' => $request->get('phone'),
            'password' => $request->get('password'),
            'lastname' => $request->get('lastname', $lastname ?? ''),
            'firstname' => $request->get('firstname', $firstname),
            'email_verified_at' => ! Provider::config('verify_email', false) ? now() : null,
            'phone_verified_at' => ! Provider::config('verify_phone', false) ? now() : null,
        ]);

        return $user;
    }

    public function setUserData(Request $request, User $user)
    {
        event(new Registered($user));

        $dev = new DeviceDetector($request->userAgent());

        $device = $dev->getBrandName()
            ? ($dev->getBrandName().$dev->getDeviceName())
            : $request->userAgent();

        $user->save();

        $token = $user->createToken($device, ['user:access'])->plainTextToken;

        return $this->preflight($token);
    }

    /**
     * Log the newly registered user in.
     *
     * @param  string  $token
     * @return UserResource
     */
    public function preflight($token)
    {
        [$id, $user_token] = explode('|', $token, 2);

        $token_data = DB::table('personal_access_tokens')->where('token', hash('sha256', $user_token))->first();

        $user_id = $token_data->tokenable_id;

        Auth::loginUsingId($user_id);

        /** @var User $user */
        $user = Auth::user();

        /** @var Carbon */
        $datetime = $user->last_attempt ?? now()->subSeconds(Provider::config('token_lifespan', 30) + 1);
        $dateAdd = $datetime->addSeconds(Provider::config('token_lifespan', 30));

        return (new UserResource($user))
            ->additional([

                'token' => $token,
                'time_left' => $dateAdd->shortAbsoluteDiffForHumans(),
                'try_at' => $dateAdd->toDateTimeLocalString(),
            ])
            ->respond(HttpStatus::CREATED, __('Registration was successful'));
    }
}
