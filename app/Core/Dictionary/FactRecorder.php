<?php

namespace App\Core\Dictionary;

use App\Core\Dictionary\Enums\FactSubject;
use App\Core\Dictionary\Models\DictionaryKey;
use App\Core\Dictionary\Models\Fact;
use App\Core\Registry\Models\Actor;
use App\Core\Registry\Models\Origin;
use Illuminate\Validation\ValidationException;

/**
 * Records facts after checking them against the tenant's data dictionary.
 */
class FactRecorder
{
    /**
     * @param  array{key: string, value: mixed, unit?: ?string, evidence_file_id?: ?int}  $fact
     */
    public function record(FactSubject $subject, string $subjectId, array $fact, ?int $recordedBy = null, ?string $eventId = null): Fact
    {
        $definition = DictionaryKey::where('key', $fact['key'])->first();

        $this->ensure($definition !== null, 'key', __('Unknown data dictionary key :key.', ['key' => $fact['key']]));
        $this->ensure($definition->appliesTo($subject->value), 'key', __(':key cannot be recorded on a :subject.', ['key' => $fact['key'], 'subject' => $subject->value]));
        $this->ensure($definition->accepts($fact['value'] ?? null), 'value', __('The value does not match the :type type of :key.', ['type' => $definition->value_type->value, 'key' => $fact['key']]));
        $this->ensure($this->subjectExists($subject, $subjectId), 'subject_id', __('The :subject does not exist.', ['subject' => $subject->value]));

        return Fact::create([
            'subject_type' => $subject,
            'subject_id' => $subjectId,
            'key' => $definition->key,
            'value' => $fact['value'],
            'unit' => $fact['unit'] ?? $definition->unit,
            'evidence_file_id' => $fact['evidence_file_id'] ?? null,
            'recorded_by' => $recordedBy,
            'event_id' => $eventId,
        ]);
    }

    protected function subjectExists(FactSubject $subject, string $id): bool
    {
        return match ($subject) {
            FactSubject::ACTOR => Actor::whereKey($id)->exists(),
            FactSubject::ORIGIN => Origin::withoutGlobalScope('geojson')->whereKey($id)->exists(),
            FactSubject::BATCH => false,
        };
    }

    protected function ensure(bool $condition, string $field, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }
}
