<?php

namespace App\Http\Resources\Workspace;

use App\Core\Access\Enums\AccessChannel;
use App\Core\Access\Models\AccessLog;
use App\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/**
 * @mixin AccessLog
 */
class AccessLogResource extends ApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $denied = $this->decision === 'denied';
        $phrase = $this->action->phrase($this->subject_ref, $denied);
        $who = $this->user?->fullname;

        return [
            'id' => $this->id,
            'summary' => $who ? "{$who} {$phrase}" : str($phrase)->ucfirst()->toString(),
            'action' => $this->action,
            'subject_ref' => $this->subject_ref,
            'occurred_at' => $this->occurred_at,
            'context_label' => $denied ? __('denied') : match ($this->channel) {
                AccessChannel::PUBLIC => __('public view'),
                AccessChannel::BUYER => __('buyer view'),
                AccessChannel::ADMIN => __('client admin'),
                AccessChannel::OPERATOR => __('operator'),
                AccessChannel::PRODUCER => __('producer'),
            },
            /** @var 'allowed'|'denied' */
            'decision' => $this->decision,
            'channel' => $this->channel,
        ];
    }
}
