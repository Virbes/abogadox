<?php

namespace App\Support;

use App\Enums\FieldType;

readonly class TemplateInspection
{
    /**
     * @param  list<string>  $placeholders
     * @param  list<string>  $splitPlaceholders
     * @param  list<array{name: string, type: FieldType}>  $fields
     */
    public function __construct(
        public array $placeholders,
        public array $splitPlaceholders,
        public array $fields,
    ) {}

    public function hasSplitPlaceholders(): bool
    {
        return $this->splitPlaceholders !== [];
    }
}
