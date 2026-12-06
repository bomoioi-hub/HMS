<?php

namespace Tests\Unit\Accounting;

use App\Services\Accounting\Money;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_rupiah_dikonversi_ke_sen_tanpa_bergeser_karena_pembulatan_float(): void
    {
        $this->assertSame(123456, Money::toCents('1234.56'));
        $this->assertSame(29, Money::toCents('0.29'));
        $this->assertSame(30, Money::toCents('0.10') + Money::toCents('0.20'));
    }

    public function test_sen_diformat_dua_desimal_dengan_titik(): void
    {
        $this->assertSame('1234.56', Money::fromCents(123456));
        $this->assertSame('0.00', Money::fromCents(0));
    }

    public function test_kuantitas_dikonversi_ke_seperseribu_dan_kembali(): void
    {
        $this->assertSame(1, Money::toMilli('0.001'));
        $this->assertSame(2500, Money::toMilli('2.5'));
        $this->assertSame('2.500', Money::fromMilli(2500));
    }

    public function test_tampilan_memakai_pemisah_ribuan_dan_koma_desimal(): void
    {
        $this->assertSame('1.250.000,00', Money::display('1250000.00'));
        $this->assertSame('0,50', Money::display('0.5'));
    }
}
