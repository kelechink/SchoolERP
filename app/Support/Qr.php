<?php

namespace App\Support;

use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Writer;

class Qr
{
    /** PNG data URI, for PDFs. */
    public static function dataUri(string $text, int $size = 180): string
    {
        $png = (new Writer(new GDLibRenderer($size, 2)))->writeString($text);

        return 'data:image/png;base64,'.base64_encode($png);
    }
}
