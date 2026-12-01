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
 */
class GenealogyQuery
{
    public const MAX_DEPTH = 32;

    public function paginate(Batch $batch, TraceDirection $direction, int $perPage, int $page = 1): LengthAwarePaginator
    {
        [$sql, $bindings] = $this->walk($batch, $direction);

        $total = DB::selectOne("{$sql} select count(*) as total from reached", $bindings)->total;
        $rows = DB::select(
            "{$sql} select * from reached order by depth, share desc, batch_id limit ? offset ?",
            [...$bindings, $perPage, ($page - 1) * $perPage]
        );

        return new LengthAwarePaginator($this->steps($rows), $total, $perPage, $page, [
            'path' => LengthAwarePaginator::resolveCurrentPath(),
        ]);
    }

    /**
     * Up to $limit batches reached, nearest and largest shares first.
     *
     * @return Collection<int, TraceStep>
     */
    public function reach(Batch $batch, TraceDirection $direction, int $limit): Collection
    {
        [$sql, $bindings] = $this->walk($batch, $direction);

        return $this->steps(DB::select(
            "{$sql} select * from reached order by depth, share desc, batch_id limit ?",
            [...$bindings, $limit]
        ));
    }

    /**
     * @return array{0: string, 1: array<int, mixed>}
     */
    protected function walk(Batch $batch, TraceDirection $direction): array
    {
        $step = $direction === TraceDirection::BACKWARD
            ? 'select l.parent_id, w.depth + 1,
                    w.share * l.quantity / nullif((select sum(x.quantity) from batch_links x where x.child_id = l.child_id), 0)
                from walk w
                join batch_links l on l.child_id = w.batch_id
                where w.depth < ?'
            : 'select l.child_id, w.depth + 1, w.share * l.quantity / nullif(p.quantity, 0)
                from walk w
                join batch_links l on l.parent_id = w.batch_id
                join batches p on p.id = l.parent_id
                where w.depth < ?';

        $sql = "with recursive walk(batch_id, depth, share) as (
                select ?::uuid, 0, 1::numeric
                union all
                {$step}
            ),
            reached as (
                select batch_id, min(depth) as depth, coalesce(sum(share), 0) as share
                from walk
                where depth > 0
                group by batch_id
            )";

        return [$sql, [$batch->id, self::MAX_DEPTH]];
    }

    /**
     * @return Collection<int, TraceStep>
     */
    protected function steps(array $rows): Collection
    {
        $batches = Batch::whereIn('id', array_column($rows, 'batch_id'))->get()->keyBy('id');

        return collect($rows)
            ->filter(fn ($row) => $batches->has($row->batch_id))
            ->map(fn ($row) => new TraceStep($batches[$row->batch_id], (int) $row->depth, round((float) $row->share, 6)))
            ->values();
    }
}
