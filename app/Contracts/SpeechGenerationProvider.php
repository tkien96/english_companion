<?php

namespace App\Contracts;

interface SpeechGenerationProvider
{
    /** Write the MP3 to the supplied local staging path. */
    public function synthesize(string $text, string $language, string $voice, string $destination, string $idempotencyKey): void;
}
