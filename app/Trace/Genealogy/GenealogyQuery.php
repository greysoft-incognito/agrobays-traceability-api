<?php

namespace App\Trace\Genealogy;

use App\Core\Genealogy\Models\Batch;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Walks batch links upstream or downstream in the database and weighs each batch reached.
 *
 * Backward, a parent's share of a child is the parent's link quantity over everything that went
 * into the child. Forward, a child's share of a parent is the link quantity over the parent's
 * quantity. Shares multiply along a path and add up across paths.
 *
 * The walk moves one level at a time and adds up the shares arriving at each batch before going
 * further, so blended chains cost one query per level instead of one row per path.
 */
class GenealogyQuery
{
    public const MAX_DEPTH = 32;

    /**
     * Most batches one walk collects. The walk stops going further once it has reached this many.
     */
    public const MAX_REACHED = 20000;

    /**
     * Batch ids sent to the database per query while expanding a level.
     */
    protected const CHUNK = 1000;

    protected const SCALE = 12;

    public function paginate(Batch $batch, TraceDirection $direction, int $perPage, int $page = 1): LengthAwarePaginator
    {
        $reached = $this->walk($batch, $direction);

        return new LengthAwarePaginator(
            $this->steps($reached->forPage($page, $perPage)),
            $reached->count(),
            $perPage,
            $page,
            ['path' => LengthAwarePaginator::resolveCurrentPath()],
        );
    }

    /**
     * Up to $limit batches reached, nearest and largest shares first.
     *
     * @return Collection<int, TraceStep>
     */
    public function reach(Batch $batch, TraceDirection $direction, int $limit): Collection
    {
        return $this->steps($this->walk($batch, $direction)->take($limit));
    }

    /**
     * Every batch reached with its nearest depth and total share, nearest and largest shares first.
     *
     * @return Collection<int, array{batch_id: string, depth: int, share: float}>
     */
    protected function walk(Batch $batch, TraceDirection $direction): Collection
    {
        $reached = [];
        $frontier = [$batch->id => 1.0];

        for ($depth = 1; $depth <= self::MAX_DEPTH && $frontier && count($reached) < self::MAX_REACHED; $depth++) {
            $next = [];

            foreach (array_chunk($frontier, self::CHUNK, true) as $chunk) {
                foreach ($this->level($chunk, $direction) as $row) {
                    $next[$row->batch_id] = ($next[$row->batch_id] ?? 0.0) + (float) $row->share;
                }
            }

            foreach ($next as $id => $share) {
                $reached[$id] ??= ['batch_id' => $id, 'depth' => $depth, 'share' => 0.0];
                $reached[$id]['share'] += $share;
            }

            $frontier = $next;
        }

        return collect($reached)
            ->sort(fn (array $a, array $b) => $a['depth'] <=> $b['depth']
                ?: $b['share'] <=> $a['share']
                ?: strcmp($a['batch_id'], $b['batch_id']))
            ->take(self::MAX_REACHED)
            ->values();
    }

    /**
     * The batches one link away from the given ones, each with the share arriving over that link.
     *
     * @param  array<string, float>  $frontier  shares keyed by batch id
     * @return array<int, object{batch_id: string, share: ?string}>
     */
    protected function level(array $frontier, TraceDirection $direction): array
    {
        $sql = $direction === TraceDirection::BACKWARD
            ? 'select l.parent_id as batch_id,
                    round(sum(f.share * l.quantity / nullif(t.total, 0)), '.self::SCALE.') as share
                from unnest(?::uuid[], ?::numeric[]) as f(batch_id, share)
                join batch_links l on l.child_id = f.batch_id
                join lateral (select sum(x.quantity) as total from batch_links x where x.child_id = f.batch_id) t on true
                group by l.parent_id'
            : 'select l.child_id as batch_id,
                    round(sum(f.share * l.quantity / nullif(p.quantity, 0)), '.self::SCALE.') as share
                from unnest(?::uuid[], ?::numeric[]) as f(batch_id, share)
                join batch_links l on l.parent_id = f.batch_id
                join batches p on p.id = l.parent_id
                group by l.child_id';

        return DB::select($sql, [
            '{'.implode(',', array_keys($frontier)).'}',
            '{'.implode(',', array_map(fn (float $share) => sprintf('%.'.self::SCALE.'F', $share), $frontier)).'}',
        ]);
    }

    /**
     * @param  Collection<int, array{batch_id: string, depth: int, share: float}>  $rows
     * @return Collection<int, TraceStep>
     */
    protected function steps(Collection $rows): Collection
    {
        $batches = Batch::whereIn('id', $rows->pluck('batch_id'))->get()->keyBy('id');

        return $rows
            ->filter(fn (array $row) => $batches->has($row['batch_id']))
            ->map(fn (array $row) => new TraceStep($batches[$row['batch_id']], $row['depth'], round($row['share'], 6)))
            ->values();
    }
}
