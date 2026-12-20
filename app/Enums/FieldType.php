<?php

namespace App\Enums;

enum FieldType: string
{
    case Date = 'date';
    case Currency = 'currency';
    case Text = 'text';

    public static function fromPlaceholder(string $name): self
    {
        if (str_ends_with($name, '_date')) {
            return self::Date;
        }

        if (str_ends_with($name, '_amount') || str_ends_with($name, '_rent')) {
            return self::Currency;
        }

        return self::Text;
    }
}
