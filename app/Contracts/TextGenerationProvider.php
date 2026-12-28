<?php

namespace App\Contracts;

interface TextGenerationProvider
{
    /** Return a structured draft for validation and editorial review. */
    public function generate(array $specification, string $idempotencyKey): array;
}
