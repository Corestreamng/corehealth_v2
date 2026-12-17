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
    protected FingerprintMatcherInterface $primary;

    protected FingerprintMatcherInterface $fallback;

    public function __construct(?FingerprintMatcherInterface $primary = null, ?FingerprintMatcherInterface $fallback = null)
    {
        $this->primary = $primary ?? new ZktecoFfiMatcher(
            (string) config('attendance.fingerprint.library_path', ''),
            (int) config('attendance.confidence_threshold', 60)
        );
        $this->fallback = $fallback ?? new SimpleFingerprintMatcher();
    }

    public function usingNativeSdk(): bool
    {
        return $this->primary->isAvailable();
    }

    /**
     * @return array{passed: bool, confidence: int}
     */
    public function match(string $storedTemplate, string $sample): array
    {
        if ($this->primary->isAvailable()) {
            try {
                return $this->primary->match($storedTemplate, $sample);
            } catch (Throwable $e) {
                Log::warning('Fingerprint primary matcher failed, using fallback: ' . $e->getMessage());
            }
        }

        return $this->fallback->match($storedTemplate, $sample);
    }
}
