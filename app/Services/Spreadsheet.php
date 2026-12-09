<?php

namespace App\Services;

/**
 * Values on their way to being pasted into a spreadsheet.
 */
class Spreadsheet
{
    /**
     * Keep a spreadsheet from treating recorded text as a formula.
     */
    public static function cell(string|int|null $value): string
    {
        $text = preg_replace('/[\t\r\n]+/', ' ', (string) $value);

        return preg_match('/^[=+\-@]/', $text) === 1 ? "'".$text : $text;
    }
}
