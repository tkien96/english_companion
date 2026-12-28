<?php

return [
    // Bind a vetted adapter to the matching contract in a service provider to enable generation.
    'daily_generation_characters' => (int) env('COMPANION_DAILY_GENERATION_CHARACTERS', 50000),
    // Local voices for the roadmap's lesson button. See tools/speech.
    'speech' => [
        'python' => env('COMPANION_SPEECH_PYTHON', storage_path('app/private/tts/venv/'.(PHP_OS_FAMILY === 'Windows' ? 'Scripts/python.exe' : 'bin/python'))),
        'voices' => env('COMPANION_SPEECH_VOICES', storage_path('app/private/tts/voices')),
    ],
];
