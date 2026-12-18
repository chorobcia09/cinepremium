<?php

namespace App\Contracts\Llm;

/**
 * Fragment strumieniowanej odpowiedzi modelu (odpowiedź_AI = tekst_odpowiedzi + 0{rekomendowany_seans}):
 * albo kolejny kawałek tekstu, albo rekomendacja seansu z uzasadnieniem (FR-AI-04).
 * Interpretację formatu dostawcy (np. wywołanie narzędzia) robi adapter, serwis dostaje już uporządkowane fragmenty.
 */
final readonly class LlmChunk
{
    private function __construct(
        public ?string $text,
        public ?int $screeningId,
        public ?string $reason,
    ) {}

    public static function text(string $text): self
    {
        return new self($text, null, null);
    }

    public static function recommendation(int $screeningId, string $reason): self
    {
        return new self(null, $screeningId, $reason);
    }

    public function isText(): bool
    {
        return $this->text !== null;
    }
}
