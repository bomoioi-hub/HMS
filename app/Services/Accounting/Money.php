<?php

namespace App\Services\Accounting;

/**
 * Aritmetika rupiah dalam satuan sen berbentuk integer, sehingga penjumlahan jurnal tidak bergeser karena pembulatan float.
 */
final class Money
{
    public static function toCents(string|int|float $amount): int
    {
        return (int) round((float) $amount * 100);
    }

    public static function fromCents(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    /** Kuantitas dengan tiga desimal dikonversi ke satuan seperseribu agar penjumlahan stok tetap eksak. */
    public static function toMilli(string|int|float $quantity): int
    {
        return (int) round((float) $quantity * 1000);
    }

    public static function fromMilli(int $milli): string
    {
        return number_format($milli / 1000, 3, '.', '');
    }

    /** Format tampilan Indonesia, misalnya 1.250.000,00. */
    public static function display(string $amount): string
    {
        return number_format((float) $amount, 2, ',', '.');
    }
}
