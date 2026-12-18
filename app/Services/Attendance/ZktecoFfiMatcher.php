<?php

namespace App\Services\Attendance;

use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * ZKTeco ZKFinger SDK (libzkfp.so / libzkfinger10.so) matcher & template extractor via PHP FFI.
 *
 * Uses ZKFPM_DBInit/DBAdd/DBMatch/DBIdentify/DBMerge for matching and 3-step template merging,
 * and BIOKEY_EXTRACT_GRAYSCALEDATA (libzkfinger10.so) or ZKFPM_ExtractFromImage to extract
 * ZKFinger10 templates from raw 8-bit grayscale frames captured over WebUSB.
 *
 * If loading or any FFI call fails, FingerprintMatcher falls back to SimpleFingerprintMatcher.
 */
class ZktecoFfiMatcher implements FingerprintMatcherInterface
{
    protected string $libraryPath;

    protected string $algorithmLibraryPath;

    protected int $threshold;

    public function __construct(string $libraryPath = '', int $threshold = 60, string $algorithmLibraryPath = '')
    {
        $this->libraryPath = $this->resolveLibraryPath($libraryPath);
        $this->algorithmLibraryPath = $this->resolveAlgorithmPath($algorithmLibraryPath, $this->libraryPath);
        $this->threshold = $threshold;
    }

    public function isAvailable(): bool
    {
        return class_exists(\FFI::class)
            && $this->libraryPath !== ''
            && is_file($this->libraryPath);
    }

    public function canExtractFromImage(): bool
    {
        return class_exists(\FFI::class)
            && $this->algorithmLibraryPath !== ''
            && is_file($this->algorithmLibraryPath);
    }

    public function libraryPath(): string
    {
        return $this->libraryPath;
    }

    /**
     * @return array{passed: bool, confidence: int}
     */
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
            $ffi = $this->zkfpFfi();
            $hDB = $ffi->ZKFPM_DBInit();
            if ($hDB === null) {
                throw new \RuntimeException('ZKFPM_DBInit returned null handle.');
            }

            try {
                $len1 = strlen($template1);
                $buf1 = \FFI::new("unsigned char[$len1]");
                \FFI::memcpy($buf1, $template1, $len1);

                $len2 = strlen($template2);
                $buf2 = \FFI::new("unsigned char[$len2]");
                \FFI::memcpy($buf2, $template2, $len2);

                $score = (int) $ffi->ZKFPM_DBMatch($hDB, $buf1, $len1, $buf2, $len2);
            } finally {
                $ffi->ZKFPM_DBFree($hDB);
            }

            $confidence = max(0, min(100, $score));

            return ['passed' => $confidence >= $this->threshold, 'confidence' => $confidence];
        } catch (Throwable $e) {
            Log::warning('ZKTeco FFI fingerprint match failed: ' . $e->getMessage());

            throw $e;
        }
    }

    /**
     * 1:N identification against a map of [staffId => base64Template].
     *
     * @param  array<int, string>  $templatesByStaffId
     * @return array{matched: bool, staff_id: int|null, confidence: int}
     */
    public function identify(array $templatesByStaffId, string $sample): array
    {
        if (!$this->isAvailable()) {
            throw new \RuntimeException('ZKFinger library is not available.');
        }

        $sampleBin = base64_decode($sample, true);
        if ($sampleBin === false || $sampleBin === '' || empty($templatesByStaffId)) {
            return ['matched' => false, 'staff_id' => null, 'confidence' => 0];
        }

        try {
            $ffi = $this->zkfpFfi();
            $hDB = $ffi->ZKFPM_DBInit();
            if ($hDB === null) {
                throw new \RuntimeException('ZKFPM_DBInit returned null handle.');
            }

            try {
                $added = 0;
                foreach ($templatesByStaffId as $staffId => $b64) {
                    $bin = base64_decode($b64, true);
                    if ($bin === false || $bin === '') {
                        continue;
                    }
                    $len = strlen($bin);
                    $buf = \FFI::new("unsigned char[$len]");
                    \FFI::memcpy($buf, $bin, $len);
                    if ((int) $ffi->ZKFPM_DBAdd($hDB, (int) $staffId, $buf, $len) === 0) {
                        $added++;
                    }
                }

                if ($added === 0) {
                    return ['matched' => false, 'staff_id' => null, 'confidence' => 0];
                }

                $sLen = strlen($sampleBin);
                $sBuf = \FFI::new("unsigned char[$sLen]");
                \FFI::memcpy($sBuf, $sampleBin, $sLen);

                $fid = \FFI::new('unsigned int');
                $score = \FFI::new('unsigned int');
                $rc = (int) $ffi->ZKFPM_DBIdentify($hDB, $sBuf, $sLen, \FFI::addr($fid), \FFI::addr($score));
                $confidence = $rc === 0 ? max(0, min(100, (int) $score->cdata)) : 0;

                if ($rc === 0 && $confidence >= $this->threshold) {
                    return ['matched' => true, 'staff_id' => (int) $fid->cdata, 'confidence' => $confidence];
                }

                return ['matched' => false, 'staff_id' => null, 'confidence' => $confidence];
            } finally {
                $ffi->ZKFPM_DBFree($hDB);
            }
        } catch (Throwable $e) {
            Log::warning('ZKTeco FFI 1:N identify failed: ' . $e->getMessage());

            throw $e;
        }
    }

    /**
     * Merge 3 captured pre-enrollment templates into a single ZKFinger10 enrollment template.
     */
    public function mergeTemplates(string $t1, string $t2, string $t3): ?string
    {
        if (!$this->isAvailable()) {
            throw new \RuntimeException('ZKFinger library is not available.');
        }

        $b1 = base64_decode($t1, true);
        $b2 = base64_decode($t2, true);
        $b3 = base64_decode($t3, true);
        if ($b1 === false || $b2 === false || $b3 === false || $b1 === '' || $b2 === '' || $b3 === '') {
            return null;
        }

        try {
            $ffi = $this->zkfpFfi();
            $hDB = $ffi->ZKFPM_DBInit();
            if ($hDB === null) {
                throw new \RuntimeException('ZKFPM_DBInit returned null handle.');
            }

            try {
                $buf1 = $this->toCBuffer($b1);
                $buf2 = $this->toCBuffer($b2);
                $buf3 = $this->toCBuffer($b3);
                $out = \FFI::new('unsigned char[2048]');
                $outLen = \FFI::new('unsigned int');
                $outLen->cdata = 2048;

                $rc = (int) $ffi->ZKFPM_DBMerge($hDB, $buf1, $buf2, $buf3, $out, \FFI::addr($outLen));
                // Buffer is fixed at 2048 bytes; reject if merged template exceeds it
                $outLenVal = (int) $outLen->cdata;
                if ($rc !== 0 || $outLenVal <= 0 || $outLenVal > 2048) {
                    return null;
                }

                return base64_encode(\FFI::string($out, $outLenVal));
            } finally {
                $ffi->ZKFPM_DBFree($hDB);
            }
        } catch (Throwable $e) {
            Log::warning('ZKTeco FFI template merge failed: ' . $e->getMessage());

            throw $e;
        }
    }

    /**
     * Extract a ZKFinger10 template from raw 8-bit grayscale image bytes (e.g. captured via WebUSB).
     *
     * @return array{template: string, quality: int}|null
     */
    public function extractFromGrayscale(string $rawGrayscale, int $width, int $height): ?array
    {
        if (!$this->canExtractFromImage()) {
            throw new \RuntimeException('ZKFinger algorithm library is not available.');
        }

        $expected = $width * $height;
        if ($width <= 0 || $height <= 0 || strlen($rawGrayscale) < $expected) {
            return null;
        }

        try {
            $this->preloadSiblingLibraries($this->algorithmLibraryPath);
            $algo = \FFI::cdef(
                <<<'C'
                typedef void* HANDLE;
                HANDLE BIOKEY_INIT(int License, unsigned short *isize, unsigned char *Params, unsigned char *Buffer, int ImageFlag);
                int BIOKEY_CLOSE(HANDLE Handle);
                int BIOKEY_SET_PARAMETER(HANDLE Handle, int ParameterCode, int ParameterValue);
                int BIOKEY_EXTRACT_GRAYSCALEDATA(HANDLE Handle, unsigned char *PixelsBuffer, int Width, int Height, unsigned char *Template, int TemplateLength, int Purpose);
                int BIOKEY_GETLASTQUALITY(void);
                C,
                $this->algorithmLibraryPath
            );

            $algo->BIOKEY_SET_PARAMETER(null, 5007, 2);

            $isize = \FFI::new('unsigned short[22]');
            $isize[0] = $width;
            $isize[1] = $height;
            $isize[20] = $width;
            $isize[21] = $height;

            $handle = $algo->BIOKEY_INIT(0, $isize, null, null, 0x80);
            if ($handle === null) {
                throw new \RuntimeException('BIOKEY_INIT returned null handle.');
            }

            try {
                $algo->BIOKEY_SET_PARAMETER($handle, 4, 180);
                $pix = $this->toCBuffer(substr($rawGrayscale, 0, $expected));
                $tpl = \FFI::new('unsigned char[2048]');
                $len = (int) $algo->BIOKEY_EXTRACT_GRAYSCALEDATA($handle, $pix, $width, $height, $tpl, 2048, 0);
                if ($len <= 0) {
                    return null;
                }

                $quality = (int) $algo->BIOKEY_GETLASTQUALITY();

                return [
                    'template' => base64_encode(\FFI::string($tpl, $len)),
                    'quality' => max(0, min(100, $quality)),
                ];
            } finally {
                $algo->BIOKEY_CLOSE($handle);
            }
        } catch (Throwable $e) {
            Log::warning('ZKTeco FFI grayscale extraction failed: ' . $e->getMessage());

            throw $e;
        }
    }

    protected function zkfpFfi(): \FFI
    {
        $this->preloadSiblingLibraries($this->libraryPath);

        return \FFI::cdef(
            <<<'C'
            typedef void* HANDLE;
            HANDLE ZKFPM_DBInit(void);
            int ZKFPM_DBFree(HANDLE hDBCache);
            int ZKFPM_DBAdd(HANDLE hDBCache, unsigned int fid, unsigned char* fpTemplate, unsigned int cbTemplate);
            int ZKFPM_DBIdentify(HANDLE hDBCache, unsigned char* fpTemplate, unsigned int cbTemplate, unsigned int* FID, unsigned int* score);
            int ZKFPM_DBMerge(HANDLE hDBCache, unsigned char* temp1, unsigned char* temp2, unsigned char* temp3, unsigned char* regTemp, unsigned int* cbRegTemp);
            int ZKFPM_DBMatch(HANDLE hDBCache, unsigned char* template1, unsigned int cbTemplate1, unsigned char* template2, unsigned int cbTemplate2);
            C,
            $this->libraryPath
        );
    }

    protected function preloadSiblingLibraries(string $targetPath): void
    {
        $dir = dirname($targetPath);
        foreach (['libcrypto.so.0.9.8', 'libiomp5.so', 'libusb-0.1.so.4', 'libidkit.so.2', 'libzkfinger10.so', 'libsilkidcap.so'] as $lib) {
            $full = $dir . DIRECTORY_SEPARATOR . $lib;
            if (is_file($full)) {
                try {
                    \FFI::cdef('', $full);
                } catch (Throwable) {
                    // Ignore if already loaded or OS uses alternative linker path
                }
            }
        }
    }

    protected function toCBuffer(string $bytes): \FFI\CData
    {
        $len = strlen($bytes);
        $buf = \FFI::new("unsigned char[$len]");
        \FFI::memcpy($buf, $bytes, $len);

        return $buf;
    }

    protected function resolveLibraryPath(string $configured): string
    {
        $candidates = array_filter([
            $configured,
            base_path('native_clients/client_app/linux/zkfinger/libzkfp.so'),
            '/usr/local/lib/libzkfp.so',
            '/usr/lib/libzkfp.so',
        ]);

        foreach ($candidates as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return $configured;
    }

    protected function resolveAlgorithmPath(string $configured, string $libraryPath): string
    {
        $sibling = $libraryPath !== '' ? dirname($libraryPath) . '/libzkfinger10.so' : '';
        $candidates = array_filter([
            $configured,
            $sibling,
            base_path('native_clients/client_app/linux/zkfinger/libzkfinger10.so'),
            '/usr/local/lib/libzkfinger10.so',
        ]);

        foreach ($candidates as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return $configured;
    }
}
