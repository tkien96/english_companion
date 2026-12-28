<?php

return [
    // Bind a vetted adapter to the matching contract in a service provider to enable generation.
    'daily_generation_characters' => (int) env('COMPANION_DAILY_GENERATION_CHARACTERS', 50000),
];
