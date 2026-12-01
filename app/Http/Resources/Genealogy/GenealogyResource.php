<?php

namespace App\Http\Resources\Genealogy;

use Illuminate\Http\Request;
use Toneflix\ResourceModifier\Services\Json\JsonResource;

/**
 * A batch's backward genealogy laid out in stage columns, built by App\Trace\Genealogy\GenealogyGraph.
 *
 * @property array $resource
 */
class GenealogyResource extends JsonResource
{
    /**
     * @return array{
     *     root: string,
     *     root_label: string,
     *     view: 'full'|'buyer',
     *     traced_origins: int,
     *     stages: array<int, array{stage: string, label: string, nodes: array<int, array{code: string, stage: string, quantity: float, unit: string, title: string, lines: array<int, string>, occurred_at: string, custody_model: string|null, on_path: bool, selected: bool, share: float|null, group_count?: int}>}>,
     *     links: array<int, array{from: string, to: string, kind: 'merge'|'split'|'transform', quantity: float}>,
     *     detail: array{commodity_label: string, origin: string, location: string, producer: string, inspector: string|null, share: string},
     *     privacy_note: string,
     * }
     */
    public function toArray(Request $request): array
    {
        return $this->resource;
    }
}
