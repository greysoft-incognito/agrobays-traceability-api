<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * An admin's replacements for a content template's defaults. Text fields hold the text, image
 * fields the path of the stored file.
 *
 * @property int $id
 * @property string $key
 * @property array<string, string> $fields
 * @property int|null $updated_by
 * @property Carbon $updated_at
 */
class ContentTemplate extends Model
{
    protected $fillable = ['key', 'fields', 'updated_by'];

    protected $attributes = ['fields' => '{}'];

    protected function casts(): array
    {
        return ['fields' => 'array'];
    }
}
