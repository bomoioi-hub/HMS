<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Pelanggaran aturan bisnis yang aman ditampilkan langsung kepada pengguna
 * (misalnya kamar sudah terpesan, transisi status tidak diizinkan).
 */
class BusinessRuleException extends RuntimeException
{
}
