<?php

namespace App\Services\Attendance;

/**
 * Deterministic fallback matcher used when the ZKFinger native library is not
 * installed. It only declares a match when the capture equals the enrolled
 * template (constant-time), which is enough for tests and development flows.
 */
class SimpleFingerprintMatcher implements FingerprintMatcherInterface
{
    public function isAvailable(): bool
    {
        return true;
    }

    public function match(string $storedTemplate, string $sample): array
    {
        $passed = $sample !== '' && hash_equals(
            hash('sha256', $storedTemplate),
            hash('sha256', $sample)
        );

        return ['passed' => $passed, 'confidence' => $passed ? 100 : 0];
    }
}
