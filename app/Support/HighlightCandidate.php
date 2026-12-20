<?php

namespace App\Support;

readonly class HighlightCandidate
{
    /**
     * @param  list<array{part: string, paragraph: int, runs: list<int>}>  $locations
     */
    public function __construct(
        public string $id,
        public string $text,
        public int $occurrences,
        public array $locations,
    ) {}

    public function suggestedAction(): string
    {
        if (preg_match('/^[\s\-]+$/', $this->text) === 1) {
            return 'fixed';
        }

        return 'field';
    }

    /**
     * @return array{id: string, text: string, occurrences: int, suggested_action: string, locations: list<array{part: string, paragraph: int, runs: list<int>}>}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'text' => $this->text,
            'occurrences' => $this->occurrences,
            'suggested_action' => $this->suggestedAction(),
            'locations' => $this->locations,
        ];
    }
}
