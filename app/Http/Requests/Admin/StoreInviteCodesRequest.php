<?php

namespace App\Http\Requests\Admin;

class StoreInviteCodesRequest extends StoreSignupInvitesRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'count' => ['required', 'integer', 'min:1', 'max:'.$this->maxPerRequest()],
            'max_uses' => ['required', 'integer', 'min:1', 'max:100000'],
        ];
    }
}
