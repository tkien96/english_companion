<?php

namespace App\Services;

use InvalidArgumentException;

/** Builds a day's script from the prepared content in resources/scripts/roadmap.txt. */
class RoadmapScripts
{
    private ?array $weeks = null;

    public function has(int $week): bool
    {
        return isset($this->weeks()[$week]);
    }

    public function build(object $week, int $day, string $description): array
    {
        $content = $this->weeks()[$week->id] ?? throw new InvalidArgumentException('No prepared content for week '.$week->id.'.');
        ['P' => $patterns, 'S' => $situations, 'D' => $dialogues] = $content;
        // Week 1 has a separate topic for each of its first five days.
        $lessons = count($patterns) > 10 ? array_chunk($patterns, 5) : [];
        $segments = match (true) {
            $day <= count($lessons) => $this->learn($lessons[$day - 1]),
            $day === 1 => $this->learn(array_slice($patterns, 0, 5)),
            $day === 2 => $this->learn(array_slice($patterns, 5)),
            $day === 3 => array_merge(...array_map(fn ($item) => [
                $this->vietnamese('explanation', 'Tình huống: '.$item[0]), ...$this->sentence($item[1], $item[2]), ...$this->shadow($item[1]),
            ], $situations)),
            $day === 4, $day === 6 && ! $situations => array_merge(...array_map(fn ($item) => [
                ...$this->sentence($item[0], $item[1], 'dialogue'), $this->english($item[0], 'dialogue'),
            ], $dialogues)),
            $day === 5 => array_merge(...array_map($this->recall(...), $patterns)),
            $day === 6 => array_merge(...array_map(fn ($item) => $this->sentence($item[1], $item[2]), $situations),
                ...array_map(fn ($item) => $this->sentence($item[0], $item[1], 'dialogue'), $dialogues)),
            default => array_merge(...array_map(fn ($item) => $this->sentence($item[0], $item[1]), $patterns),
                ...array_map($this->recall(...), [$patterns[1], $patterns[4], $patterns[7]])),
        };

        $guide = $day <= 3 || $day <= count($lessons)
            ? [$this->vietnamese('explanation', 'Với mỗi câu, bạn nghe tiếng Anh, nghe nghĩa, nghe lại, rồi nói theo thành tiếng trong khoảng lặng.')] : [];

        return [
            'week_id' => $week->id, 'day' => $day, 'title' => mb_substr($week->title.' · '.$description, 0, 180), 'objective' => $week->objective,
            'category' => match (true) {
                $day === 7 => 'review',
                $day === 6, $day === 4 && ! $lessons => 'conversation',
                $day === 5 && ! $lessons => 'recall',
                in_array($week->id, [2, 5, 6, 8, 10], true) => 'it',
                default => 'office',
            },
            'segments' => [$this->vietnamese('intro', "Tuần {$week->id}, ngày {$day}. ".rtrim($description, '.').'. '.$week->objective), ...$guide, ...$segments],
        ];
    }

    private function learn(array $patterns): array
    {
        $segments = array_map(fn ($item) => [
            ...$this->sentence($item[0], $item[1]), $this->vietnamese('explanation', 'Cách dùng: '.$item[2]), ...$this->shadow($item[0]),
        ], $patterns);

        return array_merge(...$segments, ...array_map($this->recall(...), array_slice($patterns, 0, 2)));
    }

    /** An English line followed by its translation, read aloud as a separate segment. */
    private function sentence(string $english, string $translation, string $type = 'sentence'): array
    {
        $lead = $type === 'dialogue' ? 'Nội dung hội thoại: ' : 'Nghĩa là: ';

        return [$this->english($english, $type) + ['translation' => $translation], $this->vietnamese('explanation', $lead.$translation)];
    }

    /** The line once more, then a pause long enough to say it aloud. */
    private function shadow(string $english): array
    {
        return [$this->english($english), ['type' => 'silence', 'language' => 'vi-VN', 'pause' => self::shadowPause($english)]];
    }

    public static function shadowPause(string $english): int
    {
        return min(8000, max(3000, 1500 + 500 * count(explode(' ', $english))));
    }

    private function recall(array $item): array
    {
        return [$this->vietnamese('recall_question', 'Hãy nói bằng tiếng Anh: '.$item[1]),
            ['type' => 'silence', 'language' => 'vi-VN', 'pause' => 5000], $this->english($item[0], 'recall_answer')];
    }

    private function english(string $spoken, string $type = 'sentence'): array
    {
        return ['type' => $type, 'language' => 'en-US', 'spoken' => $spoken];
    }

    private function vietnamese(string $type, string $spoken): array
    {
        return ['type' => $type, 'language' => 'vi-VN', 'spoken' => $spoken];
    }

    private function weeks(): array
    {
        if ($this->weeks !== null) {
            return $this->weeks;
        }
        $this->weeks = [];
        $week = 0;
        foreach (file(resource_path('scripts/roadmap.txt'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            if (str_starts_with($line, '== ')) {
                $this->weeks[$week = (int) substr($line, 3)] = ['P' => [], 'S' => [], 'D' => []];
            } elseif ($line[0] !== '#') {
                $this->weeks[$week][$line[0]][] = array_map(trim(...), explode('|', substr($line, 2)));
            }
        }

        return $this->weeks;
    }
}
