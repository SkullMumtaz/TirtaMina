<?php

namespace App\Support;

class CsvSanitizer
{
    public static function cell(mixed $value): mixed
    {
        if ($value === null || is_int($value) || is_float($value)) {
            return $value;
        }

        $str = (string) $value;
        if ($str === '') {
            return '';
        }

        if (preg_match('/^[=+\-@\t\r]/', $str) === 1 && ! is_numeric($str)) {
            return "'".$str;
        }

        return $str;
    }
}
