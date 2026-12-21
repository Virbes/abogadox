<?php

namespace App\Support;

class GenderField
{
    /**
     * @param  array<string, mixed>  $field
     */
    public static function isGender(array $field): bool
    {
        return ($field['type'] ?? 'text') === 'gender';
    }

    /**
     * @param  array<string, mixed>  $field
     */
    public static function maleText(array $field): string
    {
        return trim((string) ($field['male_text'] ?? ''));
    }

    /**
     * @param  array<string, mixed>  $field
     */
    public static function femaleText(array $field): string
    {
        return trim((string) ($field['female_text'] ?? ''));
    }

    /**
     * @param  array<string, mixed>  $field
     */
    public static function resolve(array $field, string $value): ?string
    {
        $normalized = mb_strtolower(trim($value));

        if ($normalized === '') {
            return null;
        }

        $male = self::maleText($field);
        $female = self::femaleText($field);

        if ($normalized === mb_strtolower($male) || $normalized === 'hombre') {
            return $male !== '' ? $male : null;
        }

        if ($normalized === mb_strtolower($female) || $normalized === 'mujer') {
            return $female !== '' ? $female : null;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $field
     */
    public static function invalidMessage(array $field): string
    {
        $label = trim((string) ($field['label'] ?? 'Este campo'));
        $male = self::maleText($field);
        $female = self::femaleText($field);

        return $label.' debe ser '.$male.' o '.$female.'.';
    }
}
