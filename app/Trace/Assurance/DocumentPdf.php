<?php

namespace App\Trace\Assurance;

use App\Core\Assurance\Models\Document;
use App\Support\Pdf\PdfDocument;
use App\Support\Templates\ContentTemplates;
use Carbon\CarbonImmutable;

/**
 * Lays out an issued document as a one-page PDF: header, the document's fields, the lineage it
 * certifies and the hashes that let anyone check it against the JSON package. Its wording and
 * logo come from the `certificate` content template.
 */
class DocumentPdf
{
    protected const MARGIN = 56;

    protected const LABEL_WIDTH = 150;

    protected const INK = [0.11, 0.13, 0.12];

    protected const MUTED = [0.42, 0.45, 0.43];

    protected const BRAND = [0.13, 0.42, 0.27];

    protected const RULE = [0.86, 0.88, 0.86];

    protected const LOGO_HEIGHT = 28;

    protected const LOGO_WIDTH = 120;

    public function __construct(protected ContentTemplates $templates) {}

    public function render(Document $document, string $issuer): string
    {
        $content = $document->content;
        $template = $this->templates->get('certificate');
        $pdf = new PdfDocument($content['type_label'].' '.$content['number']);
        $right = $pdf->width - self::MARGIN;

        $pdf->rect(0, 0, $pdf->width, 6, self::BRAND);

        $logo = $template->image('logo');
        $issuerX = $logo ? self::MARGIN + $pdf->jpeg(self::MARGIN, 26, self::LOGO_WIDTH, self::LOGO_HEIGHT, $logo) + 10 : self::MARGIN;

        $pdf->text($issuerX, 40, $template->text('issuer', ['workspace' => $issuer]), 'bold', 10, self::BRAND)
            ->text(self::MARGIN, 60, $content['type_label'], 'bold', 24, self::INK)
            ->text($right - $pdf->textWidth($content['number'], 'mono', 11), 44, $content['number'], 'mono', 11, self::INK)
            ->text(self::MARGIN, 94, __('Issued :date for :code', [
                'date' => CarbonImmutable::parse($content['issued_at'])->isoFormat('D MMM YYYY, HH:mm Z'),
                'code' => $content['batch_code'],
            ]), 'regular', 10, self::MUTED);

        $y = $this->fields($pdf, $content['fields'], 132);
        $y = $this->section($pdf, __('Lineage'), implode('  ›  ', $content['lineage']), $y + 12, 'mono');
        $y = $this->section($pdf, __('Content hash (SHA-256)'), $document->content_hash, $y, 'mono');
        $y = $this->section($pdf, __('Snapshot hash (SHA-256)'), $content['snapshot_hash'], $y, 'mono');
        $this->section($pdf, $template->text('verify_label'), rtrim(config('app.web_url'), '/').$content['verify_path'], $y);

        $pdf->line(self::MARGIN, $pdf->height - 64, $right, $pdf->height - 64, self::RULE);

        foreach ($pdf->wrap($template->text('footer'), $right - self::MARGIN, 'regular', 8) as $index => $line) {
            $pdf->text(self::MARGIN, $pdf->height - 54 + $index * 11, $line, 'regular', 8, self::MUTED);
        }

        return $pdf->output();
    }

    /**
     * @param  array<int, array{label: string, value: string, mono?: bool}>  $fields
     */
    protected function fields(PdfDocument $pdf, array $fields, float $y): float
    {
        $valueX = self::MARGIN + self::LABEL_WIDTH;
        $valueWidth = $pdf->width - self::MARGIN - $valueX;

        foreach ($fields as $field) {
            $font = ($field['mono'] ?? false) ? 'mono' : 'bold';
            $lines = $pdf->wrap($field['value'], $valueWidth, $font, 11);

            $pdf->line(self::MARGIN, $y, $pdf->width - self::MARGIN, $y, self::RULE)
                ->text(self::MARGIN, $y + 10, $field['label'], 'regular', 9, self::MUTED);

            foreach ($lines as $index => $line) {
                $pdf->text($valueX, $y + 9 + $index * 15, $line, $font, 11, self::INK);
            }

            $y += 16 + count($lines) * 15;
        }

        return $y;
    }

    protected function section(PdfDocument $pdf, string $title, string $body, float $y, string $font = 'regular'): float
    {
        $width = $pdf->width - self::MARGIN * 2;
        $lines = str_contains($body, ' ') ? $pdf->wrap($body, $width, $font, 9) : str_split($body, (int) floor($width / $pdf->textWidth('M', $font, 9)));

        $pdf->text(self::MARGIN, $y + 8, $title, 'bold', 9, self::MUTED);

        foreach ($lines as $index => $line) {
            $pdf->text(self::MARGIN, $y + 22 + $index * 13, $line, $font, 9, self::INK);
        }

        return $y + 30 + count($lines) * 13;
    }
}
