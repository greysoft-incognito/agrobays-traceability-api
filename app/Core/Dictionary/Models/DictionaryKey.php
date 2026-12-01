<?php

namespace App\Core\Dictionary\Models;

use App\Core\Dictionary\Enums\ValueType;
use App\Core\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * A fact a tenant can record, such as `hygiene.shell_clean`. Destination-specific fields are
 * dictionary keys owned by their profile, never core columns. Field forms are built from these.
 *
 * @property string $key
 * @property string $label
 * @property string $group
 * @property ValueType $value_type
 * @property string|null $unit
 * @property Collection $options
 * @property Collection $subjects
 * @property string $owner
 */
class DictionaryKey extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const CORE_OWNER = 'core';

    protected $fillable = ['key', 'label', 'group', 'value_type', 'unit', 'options', 'subjects', 'owner', 'help'];

    protected $attributes = [
        'group' => 'general',
        'options' => '[]',
        'subjects' => '[]',
        'owner' => self::CORE_OWNER,
    ];

    protected function casts(): array
    {
        return [
            'value_type' => ValueType::class,
            'options' => 'collection',
            'subjects' => 'collection',
        ];
    }

    public function accepts(mixed $value): bool
    {
        return $this->value_type->accepts($value, $this->options->all());
    }

    public function appliesTo(string $subject): bool
    {
        return $this->subjects->contains($subject);
    }
}
