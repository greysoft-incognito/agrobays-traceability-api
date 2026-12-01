<?php

namespace App\Support\Pdf;

/**
 * A small PDF 1.4 writer for text documents: the standard Helvetica and Courier fonts, filled
 * rectangles, lines and JPEG images on A4 pages. Coordinates are points from the top-left corner.
 */
class PdfDocument
{
    public const A4_WIDTH = 595.28;

    public const A4_HEIGHT = 841.89;

    protected const FONTS = [
        'regular' => ['F1', 'Helvetica'],
        'bold' => ['F2', 'Helvetica-Bold'],
        'mono' => ['F3', 'Courier'],
    ];

    /**
     * @var array<int, string>
     */
    protected array $pages = [];

    protected string $current = '';

    /**
     * @var list<array{data: string, width: int, height: int, colors: string}>
     */
    protected array $images = [];

    public function __construct(protected string $title = '', public readonly float $width = self::A4_WIDTH, public readonly float $height = self::A4_HEIGHT)
    {
        $this->addPage();
    }

    public function addPage(): static
    {
        if ($this->current !== '') {
            $this->pages[] = $this->current;
        }

        $this->current = "\n";

        return $this;
    }

    /**
     * @param  array{0: float, 1: float, 2: float}  $color  RGB from 0 to 1
     */
    public function text(float $x, float $y, string $text, string $font = 'regular', float $size = 10, array $color = [0, 0, 0]): static
    {
        [$name] = self::FONTS[$font];

        $this->current .= sprintf(
            "BT %s rg /%s %s Tf %s %s Td (%s) Tj ET\n",
            $this->color($color),
            $name,
            $this->number($size),
            $this->number($x),
            $this->number($this->height - $y - $size),
            $this->escape($this->encode($text)),
        );

        return $this;
    }

    /**
     * @param  array{0: float, 1: float, 2: float}  $color
     */
    public function rect(float $x, float $y, float $width, float $height, array $color): static
    {
        $this->current .= sprintf(
            "%s rg %s %s %s %s re f\n",
            $this->color($color),
            $this->number($x),
            $this->number($this->height - $y - $height),
            $this->number($width),
            $this->number($height),
        );

        return $this;
    }

    /**
     * @param  array{0: float, 1: float, 2: float}  $color
     */
    public function line(float $x1, float $y1, float $x2, float $y2, array $color = [0, 0, 0], float $thickness = 0.5): static
    {
        $this->current .= sprintf(
            "%s RG %s w %s %s m %s %s l S\n",
            $this->color($color),
            $this->number($thickness),
            $this->number($x1),
            $this->number($this->height - $y1),
            $this->number($x2),
            $this->number($this->height - $y2),
        );

        return $this;
    }

    /**
     * Draws a JPEG scaled to fit inside the box, keeping its proportions, from the box's top-left.
     * Returns the width it took.
     */
    public function jpeg(float $x, float $y, float $maxWidth, float $maxHeight, string $jpeg): float
    {
        $info = @getimagesizefromstring($jpeg);

        if (! $info || $info[2] !== IMAGETYPE_JPEG) {
            return 0;
        }

        [$pixelWidth, $pixelHeight] = $info;
        $scale = min($maxWidth / $pixelWidth, $maxHeight / $pixelHeight);
        $width = $pixelWidth * $scale;
        $height = $pixelHeight * $scale;

        $this->images[] = [
            'data' => $jpeg,
            'width' => $pixelWidth,
            'height' => $pixelHeight,
            'colors' => ($info['channels'] ?? 3) === 1 ? 'DeviceGray' : (($info['channels'] ?? 3) === 4 ? 'DeviceCMYK' : 'DeviceRGB'),
        ];

        $this->current .= sprintf(
            "q %s 0 0 %s %s %s cm /Im%d Do Q\n",
            $this->number($width),
            $this->number($height),
            $this->number($x),
            $this->number($this->height - $y - $height),
            count($this->images),
        );

        return $width;
    }

    public function textWidth(string $text, string $font = 'regular', float $size = 10): float
    {
        $encoded = $this->encode($text);

        if ($font === 'mono') {
            return strlen($encoded) * 0.6 * $size;
        }

        return array_sum(array_map(fn (string $char) => FontMetrics::width($char, $font === 'bold'), str_split($encoded))) * $size / 1000;
    }

    /**
     * Break text into lines no wider than $maxWidth, at spaces where possible.
     *
     * @return array<int, string>
     */
    public function wrap(string $text, float $maxWidth, string $font = 'regular', float $size = 10): array
    {
        $lines = [];
        $line = '';

        foreach (preg_split('/\s+/u', trim($text)) as $word) {
            $candidate = $line === '' ? $word : "{$line} {$word}";

            if ($line !== '' && $this->textWidth($candidate, $font, $size) > $maxWidth) {
                $lines[] = $line;
                $candidate = $word;
            }

            $line = $candidate;
        }

        return [...$lines, $line];
    }

    public function output(): string
    {
        $pages = [...$this->pages, $this->current];
        $fonts = array_values(self::FONTS);
        $fontStart = 3;
        $imageStart = $fontStart + count($fonts);
        $pageStart = $imageStart + count($this->images);
        $infoId = $pageStart + count($pages) * 2;

        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => sprintf('<< /Type /Pages /Count %d /Kids [%s] >>', count($pages), implode(' ', array_map(fn ($i) => ($pageStart + $i * 2).' 0 R', array_keys($pages)))),
        ];

        foreach ($fonts as $index => [, $base]) {
            $objects[$fontStart + $index] = "<< /Type /Font /Subtype /Type1 /BaseFont /{$base} /Encoding /WinAnsiEncoding >>";
        }

        foreach ($this->images as $index => $image) {
            $objects[$imageStart + $index] = sprintf(
                "<< /Type /XObject /Subtype /Image /Width %d /Height %d /ColorSpace /%s /BitsPerComponent 8 /Filter /DCTDecode /Length %d >>\nstream\n%s\nendstream",
                $image['width'],
                $image['height'],
                $image['colors'],
                strlen($image['data']),
                $image['data'],
            );
        }

        $fontRefs = implode(' ', array_map(fn ($index, $font) => "/{$font[0]} ".($fontStart + $index).' 0 R', array_keys($fonts), $fonts));
        $imageRefs = implode(' ', array_map(fn ($index) => '/Im'.($index + 1).' '.($imageStart + $index).' 0 R', array_keys($this->images)));
        $resources = $imageRefs === '' ? "<< /Font << {$fontRefs} >> >>" : "<< /Font << {$fontRefs} >> /XObject << {$imageRefs} >> >>";

        foreach ($pages as $index => $content) {
            $pageId = $pageStart + $index * 2;
            $objects[$pageId] = sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %s %s] /Resources %s /Contents %d 0 R >>',
                $this->number($this->width),
                $this->number($this->height),
                $resources,
                $pageId + 1,
            );
            $objects[$pageId + 1] = sprintf("<< /Length %d >>\nstream\n%s\nendstream", strlen($content), $content);
        }

        $objects[$infoId] = sprintf('<< /Title (%s) /Producer (Agrobays Traceability) >>', $this->escape($this->encode($this->title)));

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];

        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= sprintf("xref\n0 %d\n0000000000 65535 f \n", count($objects) + 1);

        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf.sprintf("trailer\n<< /Size %d /Root 1 0 R /Info %d 0 R >>\nstartxref\n%d\n%%%%EOF\n", count($objects) + 1, $infoId, $xref);
    }

    protected function encode(string $text): string
    {
        return mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
    }

    protected function escape(string $text): string
    {
        return strtr($text, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => '', "\n" => ' ']);
    }

    protected function color(array $color): string
    {
        return implode(' ', array_map(fn ($part) => $this->number($part), $color));
    }

    protected function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.') ?: '0';
    }
}
