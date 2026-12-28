<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\Process\Process;

/** Reads lines aloud on this machine with tools/speech/speak.py. */
class LocalSpeech
{
    public function ready(): bool
    {
        return is_file(config('companion.speech.python')) && is_dir(config('companion.speech.voices'));
    }

    /**
     * @param  array  $lines  each with id, language and spoken
     * @param  callable(int, string): void  $done  receives the line ID and its MP3 path, which is removed afterwards
     */
    public function speak(array $lines, callable $done): void
    {
        $directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'companion-speech-'.bin2hex(random_bytes(6));
        File::makeDirectory($directory);
        try {
            $process = new Process([config('companion.speech.python'), base_path('tools/speech/speak.py'),
                config('companion.speech.voices'), $directory], input: json_encode($lines, JSON_THROW_ON_ERROR), timeout: 1800);
            $process->start();
            $buffer = '';
            foreach ($process->getIterator(Process::ITER_SKIP_ERR) as $output) {
                $buffer .= $output;
                while (($end = strpos($buffer, "\n")) !== false) {
                    $id = (int) substr($buffer, 0, $end);
                    $buffer = substr($buffer, $end + 1);
                    $done($id, $directory.DIRECTORY_SEPARATOR.$id.'.mp3');
                }
            }
            if ($process->wait() !== 0) {
                throw new RuntimeException('Speech tool failed: '.mb_substr(trim($process->getErrorOutput()), -500));
            }
        } finally {
            File::deleteDirectory($directory);
        }
    }
}
