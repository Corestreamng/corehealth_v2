<?php

namespace App\Exceptions;

use Exception;

/**
 * Domain error raised by AttendanceService for a refused punch, adjustment or
 * terminal operation. Carries a stable machine-readable error code the API returns.
 */
class AttendanceException extends Exception
{
    public string $errorCode;

    public function __construct(string $message, string $errorCode = 'attendance_error')
    {
        parent::__construct($message);
        $this->errorCode = $errorCode;
    }
}
