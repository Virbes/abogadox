<?php

namespace App\Support;

class SpanishNumber
{
    /**
     * @var array<int, string>
     */
    private const UNITS = [
        0 => 'cero',
        1 => 'uno',
        2 => 'dos',
        3 => 'tres',
        4 => 'cuatro',
        5 => 'cinco',
        6 => 'seis',
        7 => 'siete',
        8 => 'ocho',
        9 => 'nueve',
        10 => 'diez',
        11 => 'once',
        12 => 'doce',
        13 => 'trece',
        14 => 'catorce',
        15 => 'quince',
        16 => 'dieciséis',
        17 => 'diecisiete',
        18 => 'dieciocho',
        19 => 'diecinueve',
        20 => 'veinte',
        21 => 'veintiuno',
        22 => 'veintidós',
        23 => 'veintitrés',
        24 => 'veinticuatro',
        25 => 'veinticinco',
        26 => 'veintiséis',
        27 => 'veintisiete',
        28 => 'veintiocho',
        29 => 'veintinueve',
    ];

    /**
     * @var array<int, string>
     */
    private const TENS = [
        3 => 'treinta',
        4 => 'cuarenta',
        5 => 'cincuenta',
        6 => 'sesenta',
        7 => 'setenta',
        8 => 'ochenta',
        9 => 'noventa',
    ];

    /**
     * @var array<int, string>
     */
    private const HUNDREDS = [
        1 => 'ciento',
        2 => 'doscientos',
        3 => 'trescientos',
        4 => 'cuatrocientos',
        5 => 'quinientos',
        6 => 'seiscientos',
        7 => 'setecientos',
        8 => 'ochocientos',
        9 => 'novecientos',
    ];

    public static function toWords(int $number): string
    {
        if ($number < 0) {
            return 'menos '.self::toWords(abs($number));
        }

        if ($number < 30) {
            return self::UNITS[$number];
        }

        if ($number < 100) {
            $ten = intdiv($number, 10);
            $unit = $number % 10;

            return $unit === 0
                ? self::TENS[$ten]
                : self::TENS[$ten].' y '.self::UNITS[$unit];
        }

        if ($number === 100) {
            return 'cien';
        }

        if ($number < 1000) {
            $hundred = intdiv($number, 100);
            $rest = $number % 100;

            return $rest === 0
                ? ($hundred === 1 ? 'cien' : self::HUNDREDS[$hundred])
                : self::HUNDREDS[$hundred].' '.self::toWords($rest);
        }

        if ($number < 1_000_000) {
            $thousands = intdiv($number, 1000);
            $rest = $number % 1000;
            $prefix = $thousands === 1 ? 'mil' : self::toWords($thousands).' mil';

            return $rest === 0 ? $prefix : $prefix.' '.self::toWords($rest);
        }

        $millions = intdiv($number, 1_000_000);
        $rest = $number % 1_000_000;
        $prefix = $millions === 1 ? 'un millón' : self::toWords($millions).' millones';

        return $rest === 0 ? $prefix : $prefix.' '.self::toWords($rest);
    }
}
