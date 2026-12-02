<?php

namespace App\Http\Requests\Registry;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCommodityRequest extends FormRequest
{
    public const STAGES = ['origin', 'production', 'harvest', 'aggregation', 'storage', 'processing', 'distribution', 'buyer'];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $creating = $this->isMethod('post');

        return [
            'key' => [$creating ? 'required' : 'prohibited', 'string', 'regex:/^[a-z][a-z0-9_-]{0,31}$/', Rule::unique('commodity_types', 'key')],
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:80'],
            /** Counting unit, such as kg or crate. Fixed once batches use it. */
            'unit' => [$creating ? 'required' : 'prohibited', 'string', 'max:16'],
            'pieces_per_unit' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'piece_name' => ['nullable', 'required_with:pieces_per_unit', 'string', 'max:32'],
            'grades' => ['sometimes', 'array', 'max:20'],
            'grades.*' => ['string', 'max:32', 'distinct'],
            'stages' => [$creating ? 'required' : 'sometimes', 'array', 'min:1'],
            'stages.*' => [Rule::in(self::STAGES), 'distinct'],
        ];
    }
}
