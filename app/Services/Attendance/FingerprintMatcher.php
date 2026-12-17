<?php

namespace App\Services\Attendance;

use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Chooses the fingerprint matcher: ZKTeco SDK via FFI when configured and
 * available, otherwise the deterministic fallback.
 */
class FingerprintMatcher
{
    protected ZktecoFfiMatcher $primary;

    protected SimpleFingerprintMatcher $fallback;

    public function __construct(?ZktecoFfiMatcher $primary = null, ?SimpleFingerprintMatcher $fallback = null)
    {
        $this->primary = $primary ?? new ZktecoFfiMatcher(
            (string) config('attendance.fingerprint.library_path', ''),
            (int) config('attendance.confidence_threshold', 60),
            (string) config('attendance.fingerprint.algorithm_library_path', '')
        );
        $this->fallback = $fallback ?? new SimpleFingerprintMatcher();
    }

    public function usingNativeSdk(): bool
    {
        return $this->primary->isAvailable();
    }

    /**
     * @return array{sdk_mode: string, sdk_version: string, library_path: string}
     */
    public function sdkInfo(): array
    {
        return [
            'sdk_mode' => $this->usingNativeSdk() ? 'native_zkfinger10' : 'fallback',
            'sdk_version' => (string) config('attendance.fingerprint.sdk_version', '10.0'),
            'library_path' => $this->usingNativeSdk() ? $this->primary->libraryPath() : '',
        ];
    }

    /**
     * @return array{passed: bool, confidence: int}
     */
    public function match(string $storedTemplate, string $sample): array
    {
        if ($this->isV2Template($storedTemplate) || $this->isV2Template($sample)) {
            return $this->fallback->match($storedTemplate, $sample);
        }

        if ($this->primary->isAvailable()) {
            try {
                return $this->primary->match($storedTemplate, $sample);
            } catch (Throwable $e) {
                Log::warning('Fingerprint primary matcher failed, using fallback: ' . $e->getMessage());
            }
        }

        return $this->fallback->match($storedTemplate, $sample);
    }

    public function isV2Template(string $template): bool
    {
        return $this->fallback->isV2Template($template);
    }

    /**
     * Match one stored template using either the client-extracted template or a matching
     * feature extraction from raw grayscale (ensuring WebUSB V2 and native SDK interoperability).
     *
     * @return array{passed: bool, confidence: int, sample_resolved: bool}
     */
    public function matchWithOptionalGrayscale(
        string $storedTemplate,
        string $sample = '',
        ?string $rawGrayscale = null,
        int $width = 0,
        int $height = 0
    ): array {
        $resolvedSample = trim($sample);
        $hasGrayscale = $rawGrayscale !== null && $rawGrayscale !== '' && $width > 0 && $height > 0;

        if ($this->isV2Template($storedTemplate)) {
            if (!$this->isV2Template($resolvedSample) && $hasGrayscale) {
                $extracted = $this->fallback->extractFromGrayscale($rawGrayscale, $width, $height);
                if ($extracted !== null) {
                    $resolvedSample = $extracted['template'];
                }
            }
            if ($resolvedSample === '') {
                return ['passed' => false, 'confidence' => 0, 'sample_resolved' => false];
            }

            return $this->fallback->match($storedTemplate, $resolvedSample) + ['sample_resolved' => true];
        }

        if (($resolvedSample === '' || $this->isV2Template($resolvedSample)) && $hasGrayscale) {
            $extracted = $this->extractFromGrayscale($rawGrayscale, $width, $height);
            if ($extracted !== null) {
                $resolvedSample = $extracted['template'];
            }
        }

        if ($resolvedSample === '') {
            return ['passed' => false, 'confidence' => 0, 'sample_resolved' => false];
        }

        return $this->match($storedTemplate, $resolvedSample) + ['sample_resolved' => true];
    }

    /**
     * @param  array<int, string>  $templatesByStaffId
     * @return array{matched: bool, staff_id: int|null, confidence: int}
     */
    public function identify(array $templatesByStaffId, string $sample): array
    {
        return $this->identifyWithOptionalGrayscale($templatesByStaffId, $sample);
    }

    /**
     * 1:N identification across mixed V2 (WebUSB) and native SDK templates.
     *
     * @param  array<int, string>  $templatesByStaffId
     * @return array{matched: bool, staff_id: int|null, confidence: int, sample_resolved: bool, used_sample: string}
     */
    public function identifyWithOptionalGrayscale(
        array $templatesByStaffId,
        string $sample = '',
        ?string $rawGrayscale = null,
        int $width = 0,
        int $height = 0
    ): array {
        $v2Map = [];
        $nativeMap = [];
        foreach ($templatesByStaffId as $staffId => $tpl) {
            if ($this->isV2Template($tpl)) {
                $v2Map[$staffId] = $tpl;
            } else {
                $nativeMap[$staffId] = $tpl;
            }
        }

        $trimmed = trim($sample);
        $hasGrayscale = $rawGrayscale !== null && $rawGrayscale !== '' && $width > 0 && $height > 0;
        $candidates = [];

        if (!empty($nativeMap)) {
            $nativeSample = (!$this->isV2Template($trimmed) ? $trimmed : '');
            if ($nativeSample === '' && $hasGrayscale) {
                $extracted = $this->extractFromGrayscale($rawGrayscale, $width, $height);
                if ($extracted !== null && !$this->isV2Template($extracted['template'])) {
                    $nativeSample = $extracted['template'];
                }
            }
            if ($nativeSample !== '') {
                $res = ['matched' => false, 'staff_id' => null, 'confidence' => 0];
                if ($this->primary->isAvailable()) {
                    try {
                        $res = $this->primary->identify($nativeMap, $nativeSample);
                    } catch (Throwable $e) {
                        Log::warning('Fingerprint 1:N identify failed, using fallback: ' . $e->getMessage());
                        $res = $this->fallback->identify($nativeMap, $nativeSample);
                    }
                } else {
                    $res = $this->fallback->identify($nativeMap, $nativeSample);
                }
                $candidates[] = $res + ['used_sample' => $nativeSample];
            }
        }

        if (!empty($v2Map)) {
            $v2Sample = $this->isV2Template($trimmed) ? $trimmed : '';
            if ($v2Sample === '' && $hasGrayscale) {
                $extracted = $this->fallback->extractFromGrayscale($rawGrayscale, $width, $height);
                if ($extracted !== null) {
                    $v2Sample = $extracted['template'];
                }
            }
            if ($v2Sample !== '') {
                $res = $this->fallback->identify($v2Map, $v2Sample);
                $candidates[] = $res + ['used_sample' => $v2Sample];
            }
        }

        if (empty($candidates)) {
            return ['matched' => false, 'staff_id' => null, 'confidence' => 0, 'sample_resolved' => false, 'used_sample' => ''];
        }

        $best = null;
        foreach ($candidates as $cand) {
            if ($best === null || ($cand['matched'] && !$best['matched']) || ($cand['matched'] === $best['matched'] && $cand['confidence'] > $best['confidence'])) {
                $best = $cand;
            }
        }

        return $best + ['sample_resolved' => true];
    }

    public function mergeTemplates(string $t1, string $t2, string $t3): ?string
    {
        if ($this->primary->isAvailable()) {
            try {
                return $this->primary->mergeTemplates($t1, $t2, $t3);
            } catch (Throwable $e) {
                Log::warning('Fingerprint merge failed, using fallback: ' . $e->getMessage());
            }
        }

        return $this->fallback->mergeTemplates($t1, $t2, $t3);
    }

    /**
     * @return array{template: string, quality: int, sdk_mode: string}|null
     */
    public function extractFromGrayscale(string $rawGrayscale, int $width, int $height): ?array
    {
        if ($this->primary->canExtractFromImage()) {
            try {
                $res = $this->primary->extractFromGrayscale($rawGrayscale, $width, $height);
                if ($res !== null) {
                    return $res + ['sdk_mode' => 'native_zkfinger10'];
                }

                return null;
            } catch (Throwable $e) {
                Log::warning('Fingerprint grayscale extraction failed, using fallback: ' . $e->getMessage());
            }
        }

        $fb = $this->fallback->extractFromGrayscale($rawGrayscale, $width, $height);

        return $fb ? ($fb + ['sdk_mode' => 'fallback']) : null;
    }
}
