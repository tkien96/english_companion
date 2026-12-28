<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Counts listening time and coverage. Call inside a transaction that holds the user's playback row lock.
 */
class ListeningLog
{
    public const MAX_SLICE = 15000;

    /** Records one playback slice. Repeated events and overlapping wall-clock time are counted once. */
    public function record(object $user, string $event, object $segment, int $start, int $end, int $from, int $to): void
    {
        if ($start >= $end || DB::table('listening_events')->where(['user_id' => $user->id, 'event' => $event])->exists()) {
            return;
        }
        $timezone = json_decode($user->preferences ?? '{}', true)['timezone'] ?? 'Asia/Ho_Chi_Minh';
        foreach ($this->uncounted($user->id, $start, $end) as [$gapStart, $gapEnd]) {
            $this->logDays($user->id, $segment->category, $gapStart, $gapEnd, $timezone);
        }
        DB::table('listening_events')->insert([
            'user_id' => $user->id, 'event' => $event, 'started' => $start, 'ended' => $end,
        ]);
        $from = min($segment->duration, $from);
        $to = min($segment->duration, $to, $from + 2 * ($end - $start) + 500);
        if ($to > $from) {
            $this->cover($user->id, $segment->id, $from, $to);
        }
    }

    private function uncounted(int $user, int $start, int $end): array
    {
        $gaps = [];
        // Slices are at most MAX_SLICE long, which bounds the indexed range.
        $counted = DB::table('listening_events')->where('user_id', $user)
            ->where('ended', '>', $start)->where('ended', '<', $end + self::MAX_SLICE)
            ->where('started', '<', $end)->orderBy('started')->get(['started', 'ended']);
        foreach ($counted as $slice) {
            if ($slice->started > $start) {
                $gaps[] = [$start, (int) $slice->started];
            }
            $start = max($start, (int) $slice->ended);
        }
        if ($start < $end) {
            $gaps[] = [$start, $end];
        }

        return $gaps;
    }

    private function cover(int $user, int $segment, int $from, int $to): void
    {
        $key = ['user_id' => $user, 'segment_id' => $segment];
        $ranges = json_decode(DB::table('coverage')->where($key)->value('ranges') ?? '[]', true);
        $ranges[] = [$from, $to];
        sort($ranges);
        $merged = [];
        foreach ($ranges as [$start, $end]) {
            $last = count($merged) - 1;
            if ($last >= 0 && $start <= $merged[$last][1]) {
                $merged[$last][1] = max($merged[$last][1], $end);
            } else {
                $merged[] = [$start, $end];
            }
        }
        DB::table('coverage')->updateOrInsert($key, ['ranges' => json_encode($merged)]);
    }

    private function logDays(int $user, string $category, int $start, int $end, string $timezone): void
    {
        while ($start < $end) {
            $date = CarbonImmutable::createFromTimestampMs($start, $timezone);
            $boundary = min($end, $date->startOfDay()->addDay()->getTimestampMs());
            $key = ['user_id' => $user, 'day' => $date->toDateString()];
            foreach (['listening_days' => $key, 'listening_groups' => $key + ['category' => $category]] as $table => $row) {
                DB::table($table)->insertOrIgnore($row + ['played' => 0]);
                DB::table($table)->where($row)->increment('played', $boundary - $start);
            }
            $start = $boundary;
        }
    }
}
