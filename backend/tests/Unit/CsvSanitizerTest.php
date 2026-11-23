<?php

namespace Tests\Unit;

use App\Support\CsvSanitizer;
use PHPUnit\Framework\TestCase;

class CsvSanitizerTest extends TestCase
{
    public function test_escapes_spreadsheet_formula_prefixes_while_preserving_numbers(): void
    {
        $this->assertSame("'=CMD|' /C calc'!A0", CsvSanitizer::cell("=CMD|' /C calc'!A0"));
        $this->assertSame("'+1+1", CsvSanitizer::cell('+1+1'));
        $this->assertSame("'-cmd", CsvSanitizer::cell('-cmd'));
        $this->assertSame("'@SUM(A1:A2)", CsvSanitizer::cell('@SUM(A1:A2)'));
        $this->assertSame("'\t=1", CsvSanitizer::cell("\t=1"));
        $this->assertSame("'\r=1", CsvSanitizer::cell("\r=1"));

        $this->assertSame(-2.5, CsvSanitizer::cell(-2.5));
        $this->assertSame('-2.5', CsvSanitizer::cell('-2.5'));
        $this->assertSame(7.2, CsvSanitizer::cell(7.2));
        $this->assertSame('2026-11-14 08:00:00', CsvSanitizer::cell('2026-11-14 08:00:00'));
        $this->assertNull(CsvSanitizer::cell(null));
    }
}
