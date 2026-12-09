<?php

namespace App\Support;

/**
 * (2026-11-30, Andrew) Gumagawa ng MP4 slide video mula sa slideshow cards.
 * Ginagamit: CLI (php artisan tinker / direct) at controller.
 * Walang DB write. Gumagamit ng GD para gumuhit ng slide PNG, ffmpeg para sa MP4.
 */
class ProductionQueueVideo
{
    /** @var string */
    private $work;

    public function __construct()
    {
        // (2026-11-30) Ang web process ay www-data; tiyaking may folder at permission.
        $base = storage_path('app/prodq-video');
        if (!is_dir($base)) {
            @mkdir($base, 0775, true);
            @chmod($base, 0775);
        }
        $this->work = $base . '/' . uniqid('job', true);
        if (!@mkdir($this->work, 0775, true) && !is_dir($this->work)) {
            throw new \RuntimeException('Hindi magawa ang working folder: ' . $this->work);
        }
        @chmod($this->work, 0775);
    }

    public function cleanup(): void
    {
        if (is_dir($this->work)) {
            foreach ((array) glob($this->work . '/*') as $f) {
                @unlink($f);
            }
            @rmdir($this->work);
        }
    }

    /**
     * @param array $slides  array of array of card arrays
     * @param int   $per     cards per slide (5 or 9)
     * @param int   $seconds seconds per slide
     * @return string path ng MP4
     */
    public function render(array $slides, int $per, int $seconds): string
    {
        $W = 1920;
        $H = 1080;
        $font = '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf';
        $fontReg = '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf';

        $cols = 3;
        $rows = $per <= 6 ? 2 : 3;
        if ($per === 5) {
            $cols = 3;
            $rows = 2;
        }

        $idx = 0;
        $listFile = $this->work . '/list.txt';
        $fp = fopen($listFile, 'w');

        foreach ($slides as $si => $slide) {
            $canvas = imagecreatetruecolor($W, $H);
            imagefill($canvas, 0, 0, imagecolorallocate($canvas, 11, 17, 32)); // #0b1120

            // Header
            $white = imagecolorallocate($canvas, 248, 250, 252);
            $muted = imagecolorallocate($canvas, 148, 163, 184);
            @imagettftext($canvas, 18, 0, 34, 46, $white, $font, 'PRODUCTION QUEUE - TV');
            $meta = count($slide) . ' cards  ·  slide ' . ($si + 1) . '/' . count($slides);
            @imagettftext($canvas, 13, 0, 34, 72, $muted, $fontReg, $meta);
            @imagettftext($canvas, 13, 0, $W - 230, 72, $muted, $fontReg, date('M j, Y g:i A'));

            $top = 92;
            $pad = 14;
            $gap = 12;
            $availW = $W - ($pad * 2);
            $availH = $H - $top - $pad;
            $cardW = (int) floor(($availW - ($gap * ($cols - 1))) / $cols);
            $cardH = (int) floor(($availH - ($gap * ($rows - 1))) / $rows);

            $i = 0;
            foreach ($slide as $c) {
                // 5 per slide: huling card, gitnang column
                $col = $i % $cols;
                $row = (int) floor($i / $cols);
                if ($per === 5 && $i === 4) {
                    $col = 1;
                    $row = 1;
                }
                $x = $pad + $col * ($cardW + $gap);
                $y = $top + $row * ($cardH + $gap);

                $this->drawCard($canvas, $x, $y, $cardW, $cardH, $c, $font, $fontReg);
                $i++;
            }

            $png = $this->work . '/slide_' . sprintf('%03d', $idx) . '.png';
            imagepng($canvas, $png, 6);
            imagedestroy($canvas);

            fwrite($fp, "file '" . $png . "'\n");
            fwrite($fp, 'duration ' . $seconds . "\n");
            $idx++;
        }

        // ffmpeg concat trick: ulitin ang huling frame para tumagal
        if ($idx > 0) {
            fwrite($fp, "file '" . $this->work . '/slide_' . sprintf('%03d', $idx - 1) . ".png'\n");
        }
        fclose($fp);

        $out = storage_path('app/prodq-video/production-queue-' . $per . 'up-' . date('Ymd-Hi') . '-' . substr(md5(uniqid('', true)), 0, 6) . '.mp4');

        $cmd = sprintf(
            'ffmpeg -y -hide_banner -loglevel error -f concat -safe 0 -i %s -vf %s -c:v libx264 -pix_fmt yuv420p -r 25 -movflags +faststart %s 2>&1',
            escapeshellarg($listFile),
            escapeshellarg('scale=1920:1080:force_original_aspect_ratio=decrease,pad=1920:1080:(ow-iw)/2:(oh-ih)/2:color=0x0b1120'),
            escapeshellarg($out)
        );
        exec($cmd, $o, $rc);

        if ($rc !== 0 || !is_file($out)) {
            throw new \RuntimeException('ffmpeg failed: ' . implode("\n", array_slice($o, 0, 5)));
        }

        return $out;
    }

    private function drawCard($canvas, int $x, int $y, int $w, int $h, array $c, string $font, string $fontReg): void
    {
        $late = !empty($c['days_late']);
        $infoH = 92;
        $thumbH = $h - $infoH;

        // Card bg
        $cardBg = imagecolorallocate($canvas, 255, 255, 255);
        imagefilledrectangle($canvas, $x, $y, $x + $w, $y + $h, $cardBg);

        // Late -> red border
        if ($late) {
            $red = imagecolorallocate($canvas, 220, 38, 38);
            imagesetthickness($canvas, 6);
            imagerectangle($canvas, $x + 3, $y + 3, $x + $w - 3, $y + $h - 3, $red);
            imagesetthickness($canvas, 1);
        }

        // Mockup
        $drawn = false;
        $src = (string) ($c['mockup_inline'] ?? ($c['mockup'] ?? ''));
        if ($src !== '') {
            $raw = null;
            if (str_starts_with($src, 'data:')) {
                $p = strpos($src, 'base64,');
                if ($p !== false) {
                    $raw = base64_decode(substr($src, $p + 7));
                }
            } elseif (str_starts_with($src, '/')) {
                $f = public_path($src);
                if (is_file($f)) {
                    $raw = file_get_contents($f);
                }
            }
            if ($raw) {
                $img = @imagecreatefromstring($raw);
                if ($img !== false) {
                    $iw = imagesx($img);
                    $ih = imagesy($img);
                    $pad = 8;
                    $boxW = $w - ($pad * 2);
                    $boxH = $thumbH - ($pad * 2);
                    $sc = min($boxW / max($iw, 1), $boxH / max($ih, 1));
                    $nw = max(1, (int) round($iw * $sc));
                    $nh = max(1, (int) round($ih * $sc));
                    $dx = $x + $pad + (int) (($boxW - $nw) / 2);
                    $dy = $y + $pad + (int) (($boxH - $nh) / 2);
                    imagecopyresampled($canvas, $img, $dx, $dy, 0, 0, $nw, $nh, $iw, $ih);
                    imagedestroy($img);
                    $drawn = true;
                }
            }
        }
        if (!$drawn) {
            $grey = imagecolorallocate($canvas, 203, 213, 225);
            @imagettftext($canvas, 16, 0, $x + 24, $y + (int) ($thumbH / 2), $grey, $fontReg, 'Walang mockup');
        }

        // Info block
        $infoY = $y + $thumbH;
        $dark = imagecolorallocate($canvas, 15, 23, 42);
        $teal = imagecolorallocate($canvas, 15, 118, 110);
        $slate = imagecolorallocate($canvas, 100, 116, 139);

        $proj = mb_strtoupper((string) ($c['project'] ?? ''));
        $proj = $this->fit($proj, 26);
        @imagettftext($canvas, 26, 0, $x + 14, $infoY + 26, $dark, $font, $proj);

        $fab = (string) ($c['fabric'] ?? '');
        $fab = $fab !== '' ? $this->fit($fab, 17) : 'Walang fabric';
        @imagettftext($canvas, 16, 0, $x + 14, $infoY + 50, $fab !== 'Walang fabric' ? $teal : $slate, $font, $fab);

        $line = [];
        if (!empty($c['qty'])) {
            $line[] = number_format((int) $c['qty']) . ' pcs';
        }
        $line[] = (string) ($c['agent'] ?? '');
        if (!empty($c['due'])) {
            $line[] = 'Due ' . $c['due'];
        }
        $line[] = (string) ($c['stage'] ?? '');
        $txt = $this->fit(implode('  ·  ', array_filter($line)), 15);
        @imagettftext($canvas, 14, 0, $x + 14, $infoY + 76, $slate, $fontReg, $txt);

        // Badges
        $badgeTxt = !empty($c['is_additional']) ? 'ADDITIONAL' : (string) ($c['stage'] ?? '');
        $this->pill($canvas, $x + 10, $y + 10, $badgeTxt, !empty($c['is_additional'])
            ? [124, 58, 237] : [15, 23, 42], $fontReg);

        if (!empty($c['priority'])) {
            $this->pill($canvas, $x + $w - 74, $y + 10, 'P' . $c['priority'], [220, 38, 38], $fontReg);
        }
        if ($late) {
            $this->pill($canvas, $x + $w - 130, $y + $thumbH - 34, ((int) $c['days_late']) . 'D LATE', [220, 38, 38], $fontReg);
        }
    }

    private function pill($canvas, int $x, int $y, string $text, array $rgb, string $font): void
    {
        $text = $this->fit($text, 11);
        $box = @imagettfbbox(11, 0, $font, $text);
        $tw = abs($box[2] - $box[0]);
        $th = abs($box[7] - $box[1]);
        $pad = 8;
        $w = $tw + ($pad * 2);
        $h = $th + 10;
        $col = imagecolorallocatealpha($canvas, $rgb[0], $rgb[1], $rgb[2], 10);
        imagefilledrectangle($canvas, $x, $y, $x + $w, $y + $h, $col);
        $white = imagecolorallocate($canvas, 255, 255, 255);
        @imagettftext($canvas, 11, 0, $x + $pad, $y + $h - 6, $white, $font, $text);
    }

    private function fit(string $text, int $px): string
    {
        $max = (int) (1920 / 3 - 60);
        while ($text !== '' && @imagettfbbox($px, 0, '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf', $text)[2] > $max) {
            $text = mb_substr($text, 0, -1);
            $text = rtrim($text) . '…';
            if (mb_strlen($text) < 4) {
                break;
            }
        }
        return $text;
    }
}
