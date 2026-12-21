<?php

namespace Tests\Unit;

use App\Support\ContractValueFormatter;
use App\Support\SpanishNumber;
use Tests\TestCase;

class ContractValueFormatterTest extends TestCase
{
    public function test_it_formats_dates_and_currency_in_spanish(): void
    {
        $formatter = new ContractValueFormatter;

        $this->assertSame('15 de enero de 2026', $formatter->format('start_date', '2026-01-15'));
        $this->assertSame(
            '$10,000.00 (diez mil pesos 00/100 M.N.)',
            $formatter->format('monthly_rent', 10000),
        );
        $this->assertSame('Ana Pérez', $formatter->format('client_name', 'Ana Pérez'));
        $this->assertSame('veintiuno', SpanishNumber::toWords(21));
        $this->assertSame('ciento uno', SpanishNumber::toWords(101));
    }
}
