<?php

namespace App\Support;

class Money
{
    /**
     * Format integer centavos for logs and messages, e.g. 150050 => "₱1,500.50".
     */
    public static function peso(int $centavos): string
    {
        return '₱'.number_format($centavos / 100, 2);
    }

    /**
     * Plain decimal pesos for exports and APIs, e.g. 150050 => "1500.50".
     */
    public static function decimal(int $centavos): string
    {
        return number_format($centavos / 100, 2, '.', '');
    }
}
