<?php

namespace Workdo\HrAdvanced\Services\Documents;

use Mpdf\Mpdf;

/**
 * Stamps a stored scan with the downloading user's name, the time and a reference, per request.
 * The stored file is never touched and no copy is kept: the caller streams the returned bytes.
 *
 * PDF: every page gets a diagonal light watermark plus a small footer line (mPDF + FPDI, so Arabic names are shaped correctly).
 * JPG/PNG: the text is tiled diagonally with GD and a bundled TrueType font; when the text holds Arabic letters the image is
 *   embedded in a one-page PDF instead (GD cannot join Arabic letters), and the result is then a PDF.
 * Other types cannot be watermarked: see isWatermarkable().
 * Limits (constants below) protect memory: bigger files are refused with a WatermarkException.
 */
class WatermarkService
{
    public const MAX_BYTES = 15 * 1024 * 1024;
    public const MAX_PDF_PAGES = 40;
    public const MAX_IMAGE_PIXELS = 25_000_000;

    /** @return 'pdf'|'png'|'jpg'|null detected from the first bytes, never from the file name */
    public static function detect(string $absolutePath): ?string
    {
        $head = (string) @file_get_contents($absolutePath, false, null, 0, 16);
        if (str_starts_with($head, '%PDF')) {
            return 'pdf';
        }
        if (str_starts_with($head, "\x89PNG\r\n\x1a\n")) {
            return 'png';
        }
        if (str_starts_with($head, "\xFF\xD8\xFF")) {
            return 'jpg';
        }

        return null;
    }

    public static function isWatermarkable(string $absolutePath): bool
    {
        return self::detect($absolutePath) !== null;
    }

    public static function stampText(string $userName, string $reference, ?\DateTimeInterface $at = null): string
    {
        return trim(preg_replace('/\s+/u', ' ', $userName)) . ' - ' . ($at ?? now())->format('d/m/Y H:i') . ' - ' . trim($reference);
    }

    /**
     * @return array{content: string, mime: string, extension: string}
     * @throws WatermarkException when the file is too big, unreadable or not a supported type
     */
    public function stamp(string $absolutePath, string $text): array
    {
        $type = self::detect($absolutePath);
        if ($type === null) {
            throw new WatermarkException(__('This file type cannot be watermarked.'));
        }
        if (!is_file($absolutePath) || filesize($absolutePath) > self::MAX_BYTES) {
            throw new WatermarkException(__('This file is too large to be watermarked.'));
        }
        try {
            if ($type === 'pdf') {
                return ['content' => $this->stampPdf($absolutePath, $text), 'mime' => 'application/pdf', 'extension' => 'pdf'];
            }
            if (preg_match('/\p{Arabic}/u', $text) || !function_exists('imagettftext') || !is_file($this->font())) {
                return ['content' => $this->imageAsPdf($absolutePath, $text), 'mime' => 'application/pdf', 'extension' => 'pdf'];
            }

            return ['content' => $this->stampImage($absolutePath, $type, $text), 'mime' => $type === 'png' ? 'image/png' : 'image/jpeg', 'extension' => $type];
        } catch (WatermarkException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);
            throw new WatermarkException(__('This file could not be watermarked.'));
        }
    }

    private function font(): string
    {
        return base_path('vendor/mpdf/mpdf/ttfonts/DejaVuSans.ttf');
    }

    private function newMpdf(): Mpdf
    {
        $tmp = storage_path('app/mpdf-tmp');
        if (!is_dir($tmp)) {
            @mkdir($tmp, 0775, true);
        }

        return new Mpdf([
            'mode' => 'utf-8', 'tempDir' => $tmp, 'margin_left' => 0, 'margin_right' => 0, 'margin_top' => 0, 'margin_bottom' => 0,
            'autoPageBreak' => false, 'default_font' => 'dejavusans',
        ]);
    }

    private function applyWatermark(Mpdf $mpdf, string $text): void
    {
        $mpdf->SetWatermarkText($text, 0.12);
        $mpdf->showWatermarkText = true;
    }

    private function footer(Mpdf $mpdf, string $text, float $widthMm, float $heightMm): void
    {
        $html = '<div style="font-size:7pt;color:#777777;text-align:center;">' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</div>';
        $mpdf->WriteFixedPosHTML($html, 5, max(1, $heightMm - 8), max(10, $widthMm - 10), 6);
    }

    private function stampPdf(string $path, string $text): string
    {
        $mpdf = $this->newMpdf();
        $this->applyWatermark($mpdf, $text);
        try {
            $pages = $mpdf->setSourceFile($path);
        } catch (\Throwable $e) {
            throw new WatermarkException(__('This PDF could not be read for watermarking.'));
        }
        if ($pages < 1 || $pages > self::MAX_PDF_PAGES) {
            throw new WatermarkException(__('This PDF has too many pages to be watermarked.'));
        }
        for ($i = 1; $i <= $pages; $i++) {
            $tpl = $mpdf->importPage($i);
            $size = $mpdf->getTemplateSize($tpl);
            $mpdf->AddPageByArray(['orientation' => $size['orientation'], 'newformat' => [$size['width'], $size['height']]]);
            $mpdf->useTemplate($tpl);
            $this->footer($mpdf, $text, (float) $size['width'], (float) $size['height']);
        }

        return $mpdf->Output('', 'S');
    }

    private function imageAsPdf(string $path, string $text): string
    {
        [$w, $h] = $this->imageSize($path);
        $maxW = 190.0;
        $maxH = 260.0;
        $scale = min($maxW / $w, $maxH / $h);
        $wMm = max(10.0, $w * $scale);
        $hMm = max(10.0, $h * $scale);
        $mpdf = $this->newMpdf();
        $this->applyWatermark($mpdf, $text);
        $mpdf->AddPageByArray(['orientation' => 'P', 'newformat' => [210, 297]]);
        $mpdf->Image($path, (210 - $wMm) / 2, 10, $wMm, $hMm, '', '', true, false);
        $this->footer($mpdf, $text, 210, 297);

        return $mpdf->Output('', 'S');
    }

    /** @return array{0:int,1:int} */
    private function imageSize(string $path): array
    {
        $info = @getimagesize($path);
        if (!$info || $info[0] < 1 || $info[1] < 1) {
            throw new WatermarkException(__('This image could not be read for watermarking.'));
        }
        if ($info[0] * $info[1] > self::MAX_IMAGE_PIXELS) {
            throw new WatermarkException(__('This file is too large to be watermarked.'));
        }

        return [(int) $info[0], (int) $info[1]];
    }

    private function stampImage(string $path, string $type, string $text): string
    {
        [$w, $h] = $this->imageSize($path);
        $src = $type === 'png' ? @imagecreatefrompng($path) : @imagecreatefromjpeg($path);
        if (!$src) {
            throw new WatermarkException(__('This image could not be read for watermarking.'));
        }
        imagealphablending($src, true);
        $font = $this->font();
        $size = max(10, (int) round(min($w, $h) / 28));
        $angle = 30;
        $ink = imagecolorallocatealpha($src, 120, 120, 120, 90);
        $box = imagettfbbox($size, 0, $font, $text);
        $tw = abs($box[2] - $box[0]) + $size * 3;
        $step = (int) ($size * 5);
        // diagonal tiles: rows go down, every row is shifted so the text covers the whole picture
        $diag = (int) ceil(sqrt($w * $w + $h * $h));
        for ($y = -$diag; $y < $diag * 2; $y += $step) {
            for ($x = -$diag; $x < $diag * 2; $x += $tw) {
                imagettftext($src, $size, $angle, (int) $x + (int) (($y / $step) % 2 * $tw / 2), (int) $y + $h, $ink, $font, $text);
            }
        }
        // footer band
        $band = imagecolorallocatealpha($src, 255, 255, 255, 40);
        imagefilledrectangle($src, 0, $h - $size * 2, $w, $h, $band);
        imagettftext($src, max(8, (int) ($size * 0.7)), 0, 6, $h - (int) ($size * 0.6), imagecolorallocate($src, 90, 90, 90), $font, $text);

        ob_start();
        $type === 'png' ? imagepng($src) : imagejpeg($src, null, 88);
        $out = (string) ob_get_clean();
        imagedestroy($src);

        return $out;
    }
}
