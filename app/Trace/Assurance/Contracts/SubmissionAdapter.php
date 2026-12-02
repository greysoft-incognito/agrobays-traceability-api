<?php

namespace App\Trace\Assurance\Contracts;

use App\Trace\Assurance\SubmissionReply;

/**
 * Files documents with one authority's system. Profiles provide adapters; the core only stores
 * what they answer.
 */
interface SubmissionAdapter
{
    public function pathway(): string;

    public function label(): string;

    /**
     * Environments the authority runs, such as acceptance and production.
     *
     * @return list<string>
     */
    public function environments(): array;

    /**
     * Validation rules for a workspace's credentials.
     *
     * @return array<string, mixed>
     */
    public function credentialRules(): array;

    /**
     * Validation rules for what the operator adds when filing, such as the activity type.
     *
     * @return array<string, mixed>
     */
    public function inputRules(): array;

    /**
     * Problems with these inputs for this document, keyed by input, such as a missing net weight
     * when the batch is not counted in kilograms. Empty when it can be filed.
     *
     * @param  array<string, mixed>  $content
     * @param  array<string, mixed>  $inputs
     * @return array<string, string>
     */
    public function inputProblems(array $content, array $inputs): array;

    /**
     * Sends a document and returns the authority's id for it.
     *
     * @param  array<string, mixed>  $content  The document content.
     * @param  array<string, mixed>  $inputs
     * @param  array<string, string>  $secrets
     */
    public function submit(array $content, array $inputs, string $environment, array $secrets): SubmissionReply;

    /**
     * The authority's current answer for a filed document.
     *
     * @param  array<string, string>  $secrets
     */
    public function check(string $externalId, string $environment, array $secrets): SubmissionReply;
}
