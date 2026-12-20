<?php

namespace App\Support;

use App\Enums\FieldType;
use Illuminate\Support\Carbon;

class ContractValueFormatter
{
    public function format(string $placeholder, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return match (FieldType::fromPlaceholder($placeholder)) {
            FieldType::Date => $this->formatDate((string) $value),
            FieldType::Currency => $this->formatCurrency($value),
            FieldType::Text => trim((string) $value),
        };
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    public function formatMany(array $data): array
    {
        $formatted = [];

        foreach ($data as $placeholder => $value) {
            $formatted[$placeholder] = $this->format($placeholder, $value);
        }

        return $formatted;
    }

    public function formatDate(string $value): string
    {
        $date = Carbon::parse($value);
        $date->locale('es');

        return $date->translatedFormat('j \\d\\e F \\d\\e Y');
    }

    public function formatCurrency(mixed $value): string
    {
        $amount = round((float) $value, 2);
        $integer = (int) floor($amount);
        $cents = (int) round(($amount - $integer) * 100);
        $formatted = '$'.number_format($amount, 2, '.', ',');
        $words = SpanishNumber::toWords($integer);
        $centsLabel = str_pad((string) $cents, 2, '0', STR_PAD_LEFT);

        return "{$formatted} ({$words} pesos {$centsLabel}/100 M.N.)";
    }
}
