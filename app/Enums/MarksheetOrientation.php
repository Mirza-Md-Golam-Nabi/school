<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Which way a marksheet PDF page is printed. The value is mpdf's orientation.
 */
enum MarksheetOrientation: string implements HasLabel
{
    case Portrait = 'P';
    case Landscape = 'L';

    public function getLabel(): string
    {
        return match ($this) {
            self::Portrait => 'Portrait (খাড়া)',
            self::Landscape => 'Landscape (আড়াআড়ি)',
        };
    }
}
