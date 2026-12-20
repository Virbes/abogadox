<?php

namespace App\Support;

readonly class HighlightedTemplate
{
    /**
     * @param  list<HighlightCandidate>  $candidates
     * @param  list<string>  $placeholders
     * @param  list<array{part: string, paragraphs: list<array{segments: list<array{text: string, candidate_id: string|null}>}>}>  $preview
     */
    public function __construct(
        public array $candidates,
        public array $placeholders,
        public array $preview,
    ) {}

    public function hasHighlights(): bool
    {
        return $this->candidates !== [];
    }

    /**
     * @return list<array{id: string, text: string, occurrences: int, suggested_action: string, locations: list<array{part: string, paragraph: int, runs: list<int>}>}>
     */
    public function candidateArrays(): array
    {
        return array_map(
            fn (HighlightCandidate $candidate): array => $candidate->toArray(),
            $this->candidates,
        );
    }
}
