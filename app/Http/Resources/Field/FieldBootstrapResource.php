<?php

namespace App\Http\Resources\Field;

use App\Http\Resources\ApiResource;
use App\Http\Resources\FieldActorResource;
use Illuminate\Http\Request;

/**
 * Everything a field device caches, built by App\Trace\Field\FieldBootstrap.
 *
 * @property array $resource
 */
class FieldBootstrapResource extends ApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = $this->resource;

        return [
            'actor' => $data['actor'] ? new FieldActorResource($data['actor']) : null,
            /** @var array{key: string, name: string, unit: string, pieces_per_unit: int|null, piece_name: string|null, grades: array<int, string>}|null */
            'commodity' => $data['commodity'],
            /** @var array<int, array{key: string, label: string, group: string, value_type: 'string'|'number'|'integer'|'boolean'|'date'|'enum'|'file', unit: string|null, options: array<int, string>, subjects: array<int, string>, help: string|null}> */
            'dictionary' => $data['dictionary'],
            /** @var array<int, array{id: string, code: string, name: string, actor_name: string|null, kind: 'point'|'polygon'|'facility', geometry: array<int, array{latitude: float, longitude: float, accuracy: float|null}>, accuracy_m: float|null, area_ha: float|null, facts: array<string, mixed>}> */
            'origins' => $data['origins'],
            /** @var array<int, array{code: string, kind: 'harvest'|'lot'|'graded'|'crate', commodity: string|null, quantity: float, unit: string, stage: string, status: 'open'|'consumed'|'dispatched', origin_id: string|null, custody: string|null, grade: string|null, parents: array<int, string>, meta: object, created_at: string, updated_at: string}> */
            'batches' => $data['batches'],
            /** @var array<int, array{id: string, kind: 'receive'|'grade'|'pack', title: string, subtitle: string, batch_code: string, due_label: string|null, position: int, done: int}> */
            'tasks' => $data['tasks'],
            /** @var array<int, array{id: string, name: string, kind: string, verified: bool}> */
            'buyers' => $data['buyers'],
            /** @var array<int, array{id: string, plate: string, driver: string}> */
            'vehicles' => $data['vehicles'],
            /** @var array<int, array{prefix: string, from: int, to: int, width: int}> */
            'label_ranges' => $data['label_ranges'],
            'cursor' => (string) $data['cursor'],
        ];
    }
}
