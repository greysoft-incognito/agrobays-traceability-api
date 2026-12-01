<?php

namespace App\Trace\Assurance\Contracts;

use App\Trace\Assurance\LineageSnapshot;

/**
 * A profile whose document carries a structured data package beside its printed fields, such as
 * a due-diligence GeoJSON or a sortable records file. The package is stored in the document
 * content, so the content hash covers it, and every extra format is rendered from that content.
 */
interface IssuesPackage
{
    /**
     * The package stored under `package` in the document content.
     */
    public function package(LineageSnapshot $snapshot): array;

    /**
     * Extra download formats, keyed by format with their content type, e.g. ['geojson' => 'application/geo+json'].
     *
     * @return array<string, string>
     */
    public function packageFormats(): array;

    /**
     * The document content rendered in one of the package formats.
     */
    public function renderPackage(array $content, string $format): string;
}
