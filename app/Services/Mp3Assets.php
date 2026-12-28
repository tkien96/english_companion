<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Mp3Assets
{
    public function store(string $source): array
    {
        $disk = Storage::disk('local');
        $info = (new \getID3)->analyze($source);
        $duration = (int) round(($info['playtime_seconds'] ?? 0) * 1000);
        if (($info['audio']['dataformat'] ?? null) !== 'mp3' || $duration < 100
            || filesize($source) > 20 * 1024 * 1024 || ! empty($info['error'])) {
            throw ValidationException::withMessages(['audio' => 'Không đọc được dữ liệu MP3 hợp lệ.']);
        }
        $path = 'audio/'.Str::uuid().'.mp3';
        $stream = fopen($source, 'rb');
        try {
            abort_unless($disk->put($path, $stream), 500);
        } finally {
            fclose($stream);
        }

        return ['path' => $path, 'duration' => $duration, 'silence_ms' => null];
    }
}
