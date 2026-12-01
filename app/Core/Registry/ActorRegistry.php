<?php

namespace App\Core\Registry;

use App\Core\Registry\Enums\ActorType;
use App\Core\Registry\Models\Actor;
use App\Core\Support\CodeSequence;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Registers actors with a code, a public pseudonym and their encrypted identity.
 */
class ActorRegistry
{
    protected const PSEUDONYM_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function __construct(protected CodeSequence $codes) {}

    /**
     * @param  array{type: string, roles?: array<int, string>, legal_name: string, phone?: ?string, documents?: ?array, user_id?: ?int, site_id?: ?string}  $data
     */
    public function register(array $data): Actor
    {
        return DB::transaction(function () use ($data) {
            $type = ActorType::from($data['type']);

            $actor = Actor::create([
                'code' => $this->codes->next(Actor::CODE_PREFIX),
                'type' => $type,
                'roles' => array_values(array_unique($data['roles'] ?? [$type->value])),
                'pseudonym' => $this->pseudonym($type),
                'user_id' => $data['user_id'] ?? null,
                'site_id' => $data['site_id'] ?? null,
            ]);

            $actor->identity()->create([
                'legal_name' => $data['legal_name'],
                'phone' => $data['phone'] ?? null,
                'documents' => $data['documents'] ?? null,
            ]);

            return $actor->load('identity');
        });
    }

    protected function pseudonym(ActorType $type): string
    {
        do {
            $suffix = collect(range(1, 5))
                ->map(fn () => self::PSEUDONYM_ALPHABET[random_int(0, strlen(self::PSEUDONYM_ALPHABET) - 1)])
                ->implode('');
            $pseudonym = Str::of($type->label())->append(' ', $suffix)->toString();
        } while (Actor::where('pseudonym', $pseudonym)->exists());

        return $pseudonym;
    }
}
