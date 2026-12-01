<?php

namespace App\Trace\Assurance\Contracts;

use App\Trace\Assurance\LineageSnapshot;

/**
 * A destination profile version: its published contract, the requirements a batch must meet
 * and the document it issues when they are all met.
 */
interface ProfileDefinition
{
    public function slug(): string;

    public function name(): string;

    public function version(): string;

    public function description(): string;

    /**
     * @return array{identity: string, minimum_data: string, rules: array<int, string>, output: string, submission: string}
     */
    public function contract(): array;

    /**
     * @return array<int, Requirement>
     */
    public function requirements(): array;

    public function documentType(): string;

    public function documentLabel(): string;

    /**
     * Prefix of issued document numbers, e.g. DMC for DMC-2026-000814.
     */
    public function numberPrefix(): string;

    /**
     * The labelled lines printed on the document.
     *
     * @return array<int, array{label: string, value: string, mono?: bool}>
     */
    public function documentFields(LineageSnapshot $snapshot): array;
}
