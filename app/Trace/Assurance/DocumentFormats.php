<?php

namespace App\Trace\Assurance;

use App\Trace\Assurance\Contracts\IssuesPackage;
use App\Trace\Assurance\Contracts\ProfileDefinition;
use InvalidArgumentException;

/**
 * The formats an issued document downloads in: the PDF and canonical JSON every document has,
 * plus the package formats of the profile that issued it.
 */
final class DocumentFormats
{
    public const BUILT_IN = ['pdf' => 'application/pdf', 'json' => 'application/json'];

    public function __construct(public readonly ?ProfileDefinition $profile) {}

    /**
     * @return array<string, string>
     */
    public function all(): array
    {
        return [...self::BUILT_IN, ...($this->profile instanceof IssuesPackage ? $this->profile->packageFormats() : [])];
    }

    public function contentType(string $format): string
    {
        return $this->all()[$format] ?? throw new InvalidArgumentException("Unknown document format {$format}.");
    }

    /**
     * A package format rendered from the document content.
     */
    public function render(array $content, string $format): string
    {
        if (! $this->profile instanceof IssuesPackage || ! array_key_exists($format, $this->profile->packageFormats())) {
            throw new InvalidArgumentException("Unknown package format {$format}.");
        }

        return $this->profile->renderPackage($content, $format);
    }
}
