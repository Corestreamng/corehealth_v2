<?php

namespace App\Services\Attendance;

use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * ZKTeco ZKFinger SDK (libzkfp.so) matcher through PHP FFI.
 *
 * Uses the SDK's in-memory database (ZKFPM_DBInit/DBAdd/DBMatch/DBFree) to compare
 * two fingerprint templates. The SDK expects templates in its proprietary format
 * (as captured by ZKFPM_AcquireFingerprint or ZKFPM_DBAdd).
 *
 * Configure the absolute path of the native library with ZKFINGER_LIBRARY_PATH, e.g.:
 *   ZKFINGER_LIBRARY_PATH=/tmp/opencode/zk-sdk/SDK/lib-x64/libzkfp.so
 *
 * Verify the C signatures against the exact SDK build deployed (header libzkfp.h).
 * If loading or any call fails, FingerprintMatcher falls back to SimpleFingerprintMatcher.
 *
 * See docs_archive/ATTENDANCE_CLOCKING_MODULE_PLAN.md §9.4.
 */
class ZktecoFfiMatcher implements FingerprintMatcherInterface
{
    protected string $libraryPath;

    protected int $threshold;

    public function __construct(string $libraryPath, int $threshold = 60)
    {
        $this->libraryPath = $libraryPath;
        $this->threshold = $threshold;
    }

    public function isAvailable(): bool
    {
        return class_exists(\FFI::class)
            && $this->libraryPath !== ''
            && is_file($this->libraryPath);
    }

    public function match(string $storedTemplate, string $sample): array
    {
        if (!$this->isAvailable()) {
            throw new \RuntimeException('ZKFinger library is not available.');
        }

        $template1 = base64_decode($storedTemplate, true);
        $template2 = base64_decode($sample, true);
        if ($template1 === false || $template2 === false || $template1 === '' || $template2 === '') {
            return ['passed' => false, 'confidence' => 0];
        }

        try {
            $ffi = \FFI::cdef(
                <<<'C'
                // Database cache handle (opaque)
                typedef void* HANDLE;

                int ZKFPM_Init(void);
                int ZKFPM_Terminate(void);
                HANDLE ZKFPM_DBInit(void);
                int ZKFPM_DBFree(HANDLE hDBCache);
                int ZKFPM_DBAdd(HANDLE hDBCache, unsigned int fid, unsigned char* fpTemplate, unsigned int cbTemplate);
                int ZKFPM_DBMatch(HANDLE hDBCache, unsigned char* template1, unsigned int cbTemplate1, unsigned char* template2, unsigned int cbTemplate2);
                C,
                $this->libraryPath
            );

            if ($ffi->ZKFPM_Init() !== 0) {
                throw new \RuntimeException('ZKFPM_Init failed.');
            }

            try {
                $hDB = $ffi->ZKFPM_DBInit();
                if ($hDB == 0) {
                    throw new \RuntimeException('ZKFPM_DBInit returned null handle.');
                }

                try {
                    // Add stored template as FID=1
                    $len1 = strlen($template1);
                    $buf1 = \FFI::new("unsigned char[$len1]");
                    \FFI::memcpy($buf1, $template1, $len1);
                    if ($ffi->ZKFPM_DBAdd($hDB, 1, $buf1, $len1) !== 0) {
                        throw new \RuntimeException('ZKFPM_DBAdd failed for stored template.');
                    }

                    // Match sample against stored
                    $len2 = strlen($template2);
                    $buf2 = \FFI::new("unsigned char[$len2]");
                    \FFI::memcpy($buf2, $template2, $len2);

                    // SDK returns score in return value (0-100 typical), negative on error
                    $score = (int) $ffi->ZKFPM_DBMatch($hDB, $buf1, $len1, $buf2, $len2);
                } finally {
                    $ffi->ZKFPM_DBFree($hDB);
                }
            } finally {
                $ffi->ZKFPM_Terminate();
            }

            $confidence = max(0, min(100, $score));

            return ['passed' => $confidence >= $this->threshold, 'confidence' => $confidence];
        } catch (Throwable $e) {
            Log::warning('ZKTeco FFI fingerprint match failed: ' . $e->getMessage());

            throw $e;
        }
    }
}