<?php

namespace App\Services\Print;

/** This server cannot make a PDF: no Chromium, or it would not start. The message is safe to show staff. */
class PdfUnavailable extends \RuntimeException
{
}
