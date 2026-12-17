<?php

namespace App\Services\Attendance;

/**
 * Compares a stored staff fingerprint template with a fresh capture.
 * Implementations decide how the comparison happens (ZKTeco SDK via FFI, or a
 * deterministic fallback for installs without the native library).
 */
interface FingerprintMatcherInterface
{
    public function isAvailable(): bool;

    /**
     * @return array{passed: bool, confidence: int}
     */
    public function match(string $storedTemplate, string $sample): array;
}
