<?php

namespace App\Trace\Assurance;

use App\Core\Support\CanonicalJson;

/**
 * A frozen, plain-data copy of everything upstream of one batch that a profile may judge:
 * batches with their shares, links, origins, responsible actors, the consistency flags raised
 * on the events that made or drew from them, those events themselves, the sites they happened
 * at and the current dictionary facts about every subject on the path.
 *
 * @phpstan-type BatchData array{code: string, kind: string, commodity: string|null, grade: string|null, quantity: float, unit: string, amount: string, pieces: string|null, produced_at: string, share: float, origin: string|null, collected_on: string|null, site: string|null}
 * @phpstan-type LinkData array{from: string, to: string, kind: string, quantity: float, unit: string}
 * @phpstan-type OriginData array{code: string, name: string, kind: string, site: string|null, latitude: float|null, longitude: float|null, accuracy_m: float|null, actor: string|null, geometry?: array|null, area_ha?: float|null}
 * @phpstan-type ActorData array{code: string, name: string, pseudonym: string, status: string, verified_at: string|null, registered_at: string}
 * @phpstan-type FlagData array{event_id: string, type: string, flag: string, detail: string, subject: string}
 * @phpstan-type EventData array{id: string, type: string, stage: string, occurred_at: string, site: string|null, batches: array<int, string>, payload: array}
 * @phpstan-type SiteData array{code: string, name: string, kind: string}
 * @phpstan-type FactData array{subject: string, ref: string, key: string, value: mixed, unit: string|null, evidence: bool, recorded_at: string}
 */
final class LineageSnapshot
{
    /**
     * @param  array<string, BatchData>  $batches
     * @param  array<int, LinkData>  $links
     * @param  array<string, OriginData>  $origins
     * @param  array<string, ActorData>  $actors
     * @param  array<int, FlagData>  $flags
     * @param  array<int, EventData>  $events
     * @param  array<string, SiteData>  $sites
     * @param  array<int, FactData>  $facts
     * @param  array<int, string>  $truncated  Parts cut at the builder's limits: batches, events, flags or facts.
     */
    public function __construct(
        public readonly string $root,
        public readonly array $batches,
        public readonly array $links,
        public readonly array $origins,
        public readonly array $actors,
        public readonly array $flags,
        public readonly array $events = [],
        public readonly array $sites = [],
        public readonly array $facts = [],
        public readonly array $truncated = [],
    ) {}

    /**
     * Snapshots stored before events, sites and facts were captured read back with those empty.
     */
    public static function fromArray(array $data): self
    {
        return new self(
            $data['root'],
            $data['batches'],
            $data['links'],
            $data['origins'],
            $data['actors'],
            $data['flags'],
            $data['events'] ?? [],
            $data['sites'] ?? [],
            $data['facts'] ?? [],
            $data['truncated'] ?? [],
        );
    }

    /**
     * `truncated` is only written when something was cut, so complete snapshots hash as before.
     */
    public function toArray(): array
    {
        $data = [
            'root' => $this->root,
            'batches' => $this->batches,
            'links' => $this->links,
            'origins' => $this->origins,
            'actors' => $this->actors,
            'flags' => $this->flags,
            'events' => $this->events,
            'sites' => $this->sites,
            'facts' => $this->facts,
        ];

        if ($this->truncated) {
            $data['truncated'] = $this->truncated;
        }

        return $data;
    }

    public function isComplete(): bool
    {
        return $this->truncated === [];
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

    /**
     * @return SiteData|null
     */
    public function site(?string $code): ?array
    {
        return $code ? $this->sites[$code] ?? null : null;
    }

    /**
     * Current events of one type, oldest first.
     *
     * @return array<int, EventData>
     */
    public function eventsOfType(string $type): array
    {
        return array_values(array_filter($this->events, fn (array $event) => $event['type'] === $type));
    }

    /**
     * Current events that made or drew from a batch, oldest first.
     *
     * @return array<int, EventData>
     */
    public function eventsOf(string $batchCode): array
    {
        return array_values(array_filter($this->events, fn (array $event) => in_array($batchCode, $event['batches'], true)));
    }

    /**
     * The current fact about a subject, e.g. fact('origin', 'ORG-0001', 'country_of_production').
     *
     * @return FactData|null
     */
    public function fact(string $subject, ?string $ref, string $key): ?array
    {
        if (! $ref) {
            return null;
        }

        foreach ($this->facts as $fact) {
            if ($fact['subject'] === $subject && $fact['ref'] === $ref && $fact['key'] === $key) {
                return $fact;
            }
        }

        return null;
    }
}
