<?php

namespace App\Http\Requests\Admin;

class StoreEmailInvitesRequest extends StoreSignupInvitesRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'emails' => ['required', 'array', 'min:1', 'max:'.$this->maxPerRequest()],
            'emails.*' => ['required', 'string', 'email', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return ['emails.*' => 'email address'];
    }
}
