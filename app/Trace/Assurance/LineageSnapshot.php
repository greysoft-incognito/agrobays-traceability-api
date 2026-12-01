<?php

namespace App\Trace\Assurance;

use App\Core\Support\CanonicalJson;

/**
 * A frozen, plain-data copy of everything upstream of one batch that a profile may judge:
 * batches with their shares, links, origins, responsible actors and the consistency flags
 * raised on the events that made or drew from them.
 *
 * @phpstan-type BatchData array{code: string, kind: string, commodity: string|null, grade: string|null, quantity: float, unit: string, amount: string, pieces: string|null, produced_at: string, share: float, origin: string|null, collected_on: string|null, site: string|null}
 * @phpstan-type LinkData array{from: string, to: string, kind: string, quantity: float, unit: string}
 * @phpstan-type OriginData array{code: string, name: string, kind: string, site: string|null, latitude: float|null, longitude: float|null, accuracy_m: float|null, actor: string|null}
 * @phpstan-type ActorData array{code: string, name: string, pseudonym: string, status: string, verified_at: string|null, registered_at: string}
 * @phpstan-type FlagData array{event_id: string, type: string, flag: string, detail: string, subject: string}
 */
final class LineageSnapshot
{
    /**
     * @param  array<string, BatchData>  $batches
     * @param  array<int, LinkData>  $links
     * @param  array<string, OriginData>  $origins
     * @param  array<string, ActorData>  $actors
     * @param  array<int, FlagData>  $flags
     */
    public function __construct(
        public readonly string $root,
        public readonly array $batches,
        public readonly array $links,
        public readonly array $origins,
        public readonly array $actors,
        public readonly array $flags,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self($data['root'], $data['batches'], $data['links'], $data['origins'], $data['actors'], $data['flags']);
    }

    public function toArray(): array
    {
        return [
            'root' => $this->root,
            'batches' => $this->batches,
            'links' => $this->links,
            'origins' => $this->origins,
            'actors' => $this->actors,
            'flags' => $this->flags,
        ];
    }

    public function hash(): string
    {
        return CanonicalJson::hash($this->toArray());
    }

    /**
     * @return BatchData
     */
    public function rootBatch(): array
    {
        return $this->batches[$this->root];
    }

    /**
     * Upstream batches of one kind, oldest first.
     *
     * @return array<int, BatchData>
     */
    public function ofKind(string $kind): array
    {
        return collect($this->batches)
            ->filter(fn (array $batch) => $batch['kind'] === $kind && $batch['code'] !== $this->root)
            ->sortBy('produced_at')
            ->values()
            ->all();
    }

    /**
     * The harvest that accounts for the largest share of the root.
     *
     * @return BatchData|null
     */
    public function mainHarvest(): ?array
    {
        return collect($this->ofKind('harvest'))->sortByDesc('share')->first();
    }

    /**
     * @return OriginData|null
     */
    public function origin(?string $code): ?array
    {
        return $code ? $this->origins[$code] ?? null : null;
    }

    /**
     * @return ActorData|null
     */
    public function actorOf(?array $origin): ?array
    {
        return $origin && $origin['actor'] ? $this->actors[$origin['actor']] ?? null : null;
    }

    /**
     * Code chain from the main harvest down to the root, e.g. H-0412 → AG-0188 → G-0412-A → AB-2291.
     *
     * @return array<int, string>
     */
    public function mainPath(): array
    {
        $parents = collect($this->links)->groupBy('to');
        $path = [$this->root];
        $code = $this->root;

        while ($inputs = $parents->get($code)) {
            $code = $inputs->sortByDesc(fn (array $link) => $this->batches[$link['from']]['share'] ?? 0)->first()['from'];

            if (in_array($code, $path, true)) {
                break;
            }

            array_unshift($path, $code);
        }

        return $path;
    }
}
