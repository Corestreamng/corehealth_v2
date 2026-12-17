<?php

namespace App\Services\Attendance;

/**
 * Pure-PHP deterministic fallback & WebUSB grayscale matcher used when ZKTeco
 * native FFI matching/extraction is unavailable (for example, when WebUSB in
 * the browser exclusively claims the USB interface).
 *
 * - Legacy / raw SDK test templates match by constant-time SHA-256 equality.
 * - WebUSB grayscale captures (`WEBUSB_FP_V2:`) extract a centroid-aligned
 *   16x20 ridge-density & orientation map and match with shift-tolerant
 *   Pearson correlation (handling real-world finger placement variance).
 */
class SimpleFingerprintMatcher implements FingerprintMatcherInterface
{
    private const V2_PREFIX = 'WEBUSB_FP_V2:';

    private const GRID_W = 16;

    private const GRID_H = 20;

    private const CELL_W = 15;

    private const CELL_H = 15;

    public function isAvailable(): bool
    {
        return true;
    }

    public function isV2Template(string $template): bool
    {
        $raw = base64_decode($template, true);

        return $raw !== false && str_starts_with($raw, self::V2_PREFIX);
    }

    public function match(string $storedTemplate, string $sample): array
    {
        if ($sample === '') {
            return ['passed' => false, 'confidence' => 0];
        }

        if (hash_equals(hash('sha256', $storedTemplate), hash('sha256', $sample))) {
            return ['passed' => true, 'confidence' => 100];
        }

        $a = $this->decodeV2($storedTemplate);
        $b = $this->decodeV2($sample);
        if ($a !== null && $b !== null) {
            $confidence = $this->correlateGrids($a, $b);

            return [
                'passed' => $confidence >= (int) config('attendance.confidence_threshold', 60),
                'confidence' => $confidence,
            ];
        }

        return ['passed' => false, 'confidence' => 0];
    }

    /**
     * @param  array<int, string>  $templatesByStaffId
     * @return array{matched: bool, staff_id: int|null, confidence: int}
     */
    public function identify(array $templatesByStaffId, string $sample): array
    {
        $bestStaffId = null;
        $bestConfidence = 0;

        foreach ($templatesByStaffId as $staffId => $stored) {
            $res = $this->match($stored, $sample);
            if ($res['confidence'] > $bestConfidence) {
                $bestConfidence = $res['confidence'];
                $bestStaffId = (int) $staffId;
            }
        }

        $threshold = (int) config('attendance.confidence_threshold', 60);
        if ($bestStaffId !== null && $bestConfidence >= $threshold) {
            return ['matched' => true, 'staff_id' => $bestStaffId, 'confidence' => $bestConfidence];
        }

        return ['matched' => false, 'staff_id' => null, 'confidence' => $bestConfidence];
    }

    public function mergeTemplates(string $t1, string $t2, string $t3): ?string
    {
        foreach ([$t1, $t2, $t3] as $tpl) {
            if (trim($tpl) === '') {
                return null;
            }
        }

        $g1 = $this->decodeV2($t1);
        $g2 = $this->decodeV2($t2);
        $g3 = $this->decodeV2($t3);
        if ($g1 === null || $g2 === null || $g3 === null) {
            return $t1;
        }

        // Verify the 3 scans come from a consistent finger before averaging
        $s12 = $this->correlateGrids($g1, $g2);
        $s13 = $this->correlateGrids($g1, $g3);
        $s23 = $this->correlateGrids($g2, $g3);
        if (min($s12, $s13, $s23) < 40) {
            return null;
        }

        $cells = self::GRID_W * self::GRID_H;
        $mergedDark = [];
        $mergedOrient = [];
        $mergedContrast = [];

        for ($i = 0; $i < $cells; $i++) {
            $mergedDark[$i] = (int) round(($g1['dark'][$i] + $g2['dark'][$i] + $g3['dark'][$i]) / 3);
            $mergedOrient[$i] = (int) round(($g1['orient'][$i] + $g2['orient'][$i] + $g3['orient'][$i]) / 3);
            $mergedContrast[$i] = (int) round(($g1['contrast'][$i] + $g2['contrast'][$i] + $g3['contrast'][$i]) / 3);
        }

        return $this->encodeV2($mergedDark, $mergedOrient, $mergedContrast);
    }

    /**
     * @return array{template: string, quality: int}|null
     */
    public function extractFromGrayscale(string $rawGrayscale, int $width, int $height): ?array
    {
        if ($width <= 0 || $height <= 0 || strlen($rawGrayscale) < ($width * $height)) {
            return null;
        }

        $pixels = unpack('C*', substr($rawGrayscale, 0, $width * $height));
        if (!$pixels) {
            return null;
        }

        // Find ink centroid so slight shifts on the platen align cleanly
        $sumX = 0.0;
        $sumY = 0.0;
        $inkW = 0.0;
        $meanSum = 0.0;

        for ($y = 0; $y < $height; $y += 2) {
            $rowBase = $y * $width;
            for ($x = 0; $x < $width; $x += 2) {
                $v = $pixels[$rowBase + $x + 1];
                $meanSum += $v;
                if ($v < 175) {
                    $w = 175 - $v;
                    $sumX += $x * $w;
                    $sumY += $y * $w;
                    $inkW += $w;
                }
            }
        }

        $roiW = self::GRID_W * self::CELL_W;
        $roiH = self::GRID_H * self::CELL_H;
        $cx = $inkW > 0 ? ($sumX / $inkW) : ($width / 2.0);
        $cy = $inkW > 0 ? ($sumY / $inkW) : ($height / 2.0);

        $startX = (int) max(1, min($width - $roiW - 2, round($cx - ($roiW / 2.0))));
        $startY = (int) max(1, min($height - $roiH - 2, round($cy - ($roiH / 2.0))));

        $dark = [];
        $orient = [];
        $contrast = [];
        $activeCells = 0;

        for ($gy = 0; $gy < self::GRID_H; $gy++) {
            $py0 = $startY + $gy * self::CELL_H;
            for ($gx = 0; $gx < self::GRID_W; $gx++) {
                $px0 = $startX + $gx * self::CELL_W;
                $sumV = 0.0;
                $sumDiffX = 0.0;
                $sumDiffY = 0.0;
                $minV = 255;
                $maxV = 0;
                $n = 0;

                for ($dy = 0; $dy < self::CELL_H; $dy += 2) {
                    $r = ($py0 + $dy) * $width;
                    $rNext = ($py0 + $dy + 1) * $width;
                    for ($dx = 0; $dx < self::CELL_W; $dx += 2) {
                        $idx = $r + $px0 + $dx + 1;
                        $v = $pixels[$idx];
                        $vx = $pixels[$idx + 1];
                        $vy = $pixels[$rNext + $px0 + $dx + 1];

                        $sumV += $v;
                        $sumDiffX += abs($vx - $v);
                        $sumDiffY += abs($vy - $v);
                        if ($v < $minV) {
                            $minV = $v;
                        }
                        if ($v > $maxV) {
                            $maxV = $v;
                        }
                        $n++;
                    }
                }

                $avg = $n > 0 ? ($sumV / $n) : 255.0;
                $span = $maxV - $minV;
                $dVal = (int) max(0, min(255, round(255.0 - $avg)));
                $gradTotal = $sumDiffX + $sumDiffY;
                $oVal = $gradTotal > 1.0
                    ? (int) max(0, min(255, round(128.0 + 127.0 * (($sumDiffX - $sumDiffY) / $gradTotal))))
                    : 128;

                $dark[] = $dVal;
                $orient[] = $oVal;
                $contrast[] = (int) max(0, min(255, $span));
                if ($span >= 45 && $dVal >= 35) {
                    $activeCells++;
                }
            }
        }

        $quality = (int) max(35, min(98, round(($activeCells / (self::GRID_W * self::GRID_H)) * 130)));

        return [
            'template' => $this->encodeV2($dark, $orient, $contrast),
            'quality' => $quality,
        ];
    }

    /**
     * @param  array<int, int>  $dark
     * @param  array<int, int>  $orient
     * @param  array<int, int>  $contrast
     */
    private function encodeV2(array $dark, array $orient, array $contrast): string
    {
        $packed = pack('C*', ...$dark, ...$orient, ...$contrast);

        return base64_encode(self::V2_PREFIX . $packed);
    }

    /**
     * @return array{dark: array<int, int>, orient: array<int, int>, contrast: array<int, int>}|null
     */
    private function decodeV2(string $b64): ?array
    {
        $raw = base64_decode($b64, true);
        if ($raw === false || !str_starts_with($raw, self::V2_PREFIX)) {
            return null;
        }

        $payload = substr($raw, strlen(self::V2_PREFIX));
        $cells = self::GRID_W * self::GRID_H;
        if (strlen($payload) !== $cells * 3) {
            return null;
        }

        $bytes = array_values(unpack('C*', $payload) ?: []);
        if (count($bytes) !== $cells * 3) {
            return null;
        }

        return [
            'dark' => array_slice($bytes, 0, $cells),
            'orient' => array_slice($bytes, $cells, $cells),
            'contrast' => array_slice($bytes, $cells * 2, $cells),
        ];
    }

    /**
     * @param  array{dark: array<int, int>, orient: array<int, int>, contrast: array<int, int>}  $a
     * @param  array{dark: array<int, int>, orient: array<int, int>, contrast: array<int, int>}  $b
     */
    private function correlateGrids(array $a, array $b): int
    {
        $best = 0.0;

        for ($sy = -2; $sy <= 2; $sy++) {
            for ($sx = -2; $sx <= 2; $sx++) {
                $score = $this->correlateShifted($a, $b, $sx, $sy);
                if ($score > $best) {
                    $best = $score;
                }
            }
        }

        return (int) max(0, min(100, round($best * 100)));
    }

    /**
     * @param  array{dark: array<int, int>, orient: array<int, int>, contrast: array<int, int>}  $a
     * @param  array{dark: array<int, int>, orient: array<int, int>, contrast: array<int, int>}  $b
     */
    private function correlateShifted(array $a, array $b, int $sx, int $sy): float
    {
        $pairsDarkA = [];
        $pairsDarkB = [];
        $pairsOrA = [];
        $pairsOrB = [];
        $pairsConA = [];
        $pairsConB = [];

        for ($y = 0; $y < self::GRID_H; $y++) {
            $by = $y + $sy;
            if ($by < 0 || $by >= self::GRID_H) {
                continue;
            }
            for ($x = 0; $x < self::GRID_W; $x++) {
                $bx = $x + $sx;
                if ($bx < 0 || $bx >= self::GRID_W) {
                    continue;
                }
                $ia = $y * self::GRID_W + $x;
                $ib = $by * self::GRID_W + $bx;
                $pairsDarkA[] = (float) $a['dark'][$ia];
                $pairsDarkB[] = (float) $b['dark'][$ib];
                $pairsOrA[] = (float) $a['orient'][$ia];
                $pairsOrB[] = (float) $b['orient'][$ib];
                $pairsConA[] = (float) $a['contrast'][$ia];
                $pairsConB[] = (float) $b['contrast'][$ib];
            }
        }

        if (count($pairsDarkA) < 80) {
            return 0.0;
        }

        $rDark = $this->pearsonOrFlatSimilarity($pairsDarkA, $pairsDarkB);
        $rOr = $this->pearsonOrFlatSimilarity($pairsOrA, $pairsOrB);
        $rCon = $this->pearsonOrFlatSimilarity($pairsConA, $pairsConB);

        return max(0.0, ($rOr * 0.45) + ($rDark * 0.35) + ($rCon * 0.20));
    }

    /**
     * @param  array<int, float>  $xs
     * @param  array<int, float>  $ys
     */
    private function pearsonOrFlatSimilarity(array $xs, array $ys): float
    {
        $n = count($xs);
        $mx = array_sum($xs) / $n;
        $my = array_sum($ys) / $n;

        $num = 0.0;
        $denX = 0.0;
        $denY = 0.0;
        $absDiff = 0.0;

        for ($i = 0; $i < $n; $i++) {
            $dx = $xs[$i] - $mx;
            $dy = $ys[$i] - $my;
            $num += $dx * $dy;
            $denX += $dx * $dx;
            $denY += $dy * $dy;
            $absDiff += abs($xs[$i] - $ys[$i]);
        }

        if ($denX < 1e-6 && $denY < 1e-6) {
            return max(0.0, 1.0 - ($absDiff / ($n * 255.0)));
        }
        if ($denX < 1e-6 || $denY < 1e-6) {
            return 0.0;
        }

        $r = $num / sqrt($denX * $denY);

        return max(0.0, min(1.0, ($r + 0.15) / 1.15));
    }
}
