<?php

return [
    /*
     * ZKTeco / ZKFinger fingerprint template matching.
     *
     * When the ZKFinger SDK native library (libzkfp.so) is present, set
     * ZKFINGER_LIBRARY_PATH to its absolute path and the FFI matcher is used.
     * Without the library the matcher falls back to constant-time template
     * comparison (fine for development and tests, not for production capture).
     */
    'fingerprint' => [
        'library_path' => env('ZKFINGER_LIBRARY_PATH', ''),
        'algorithm_library_path' => env('ZKFINGER_ALGO_LIBRARY_PATH', ''),
        'sdk_version' => env('ZKFINGER_SDK_VERSION', '10.0'),
    ],

    /*
     * Minimum confidence (0-100) for a fingerprint match to pass.
     */
    'confidence_threshold' => (int) env('ATTENDANCE_FINGERPRINT_THRESHOLD', 60),
];
