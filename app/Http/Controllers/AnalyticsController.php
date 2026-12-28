<?php

namespace App\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AnalyticsController extends Controller
{
    private const GROUPS = ['it' => 'IT', 'office' => 'Văn phòng', 'life' => 'Đời sống',
        'conversation' => 'Hội thoại', 'review' => 'Ôn tập', 'recall' => 'Luyện phản xạ'];

    public function index(Request $request)
    {
        $filter = $request->validate(['period' => 'nullable|in:day,week,month']);
        $period = $filter['period'] ?? 'day';
        $user = $request->user();
        $settings = json_decode($user->preferences ?? '{}', true);
        $today = CarbonImmutable::today($settings['timezone'] ?? 'Asia/Ho_Chi_Minh');
        $start = match ($period) {
            'month' => $today->startOfMonth()->subMonths(5),
            'week' => $today->startOfWeek()->subWeeks(7),
            default => $today->subDays(13),
        };
        $played = [];
        for ($day = $start; $day <= $today; $day = $day->addDay()) {
            $played[$this->label($day, $period)] = 0;
        }
        foreach ($this->days($user->id)->where('day', '>=', $start->toDateString())->cursor() as $row) {
            $label = $this->label(CarbonImmutable::parse($row->day), $period);
            if (array_key_exists($label, $played)) {
                $played[$label] += $row->played;
            }
        }
        $heard = DB::table('coverage')->join('segments', 'segments.id', '=', 'coverage.segment_id')
            ->join('revisions', 'revisions.id', '=', 'segments.revision_id')
            ->where('user_id', $user->id)->distinct()->count('lesson_id');

        $totals = DB::table('listening_groups')->where('user_id', $user->id)
            ->whereBetween('day', [$start->toDateString(), $today->toDateString()])
            ->groupBy('category')->selectRaw('category, SUM(played) as played')->pluck('played', 'category');
        $groups = collect(self::GROUPS)->mapWithKeys(fn ($label, $key) => [$label => (int) ($totals[$key] ?? 0)])
            ->filter()->sortDesc();
        // Listening recorded before groups were stored has no category.
        $ungrouped = array_sum($played) - $groups->sum();
        if ($ungrouped > 0) {
            $groups['Chưa phân nhóm'] = $ungrouped;
        }

        return view('learning', ['page' => 'analytics', 'period' => $period, 'played' => $played, 'heard' => $heard, 'groups' => $groups]);
    }

    public function export(Request $request)
    {
        $id = $request->user()->id;

        return response()->streamDownload(function () use ($id) {
            $output = fopen('php://output', 'wb');
            fputcsv($output, ['local_date', 'playback_ms', ...array_map(fn ($key) => $key.'_ms', array_keys(self::GROUPS))], escape: '');
            $groups = DB::table('listening_groups')->where('user_id', $id)->get()->groupBy('day');
            foreach ($this->days($id)->cursor() as $record) {
                $byGroup = ($groups[$record->day] ?? collect())->pluck('played', 'category');
                fputcsv($output, [$record->day, $record->played, ...array_map(fn ($key) => $byGroup[$key] ?? 0, array_keys(self::GROUPS))], escape: '');
            }
            fclose($output);
        }, 'listening-history.csv', ['Content-Type' => 'text/csv; charset=utf-8', 'Cache-Control' => 'private, no-store']);
    }

    private function label(CarbonImmutable $day, string $period): string
    {
        return match ($period) {
            'month' => $day->format('Y-m'),
            'week' => $day->startOfWeek()->toDateString(),
            default => $day->toDateString(),
        };
    }

    private function days(int $user)
    {
        return DB::table('listening_days')->where('user_id', $user)->orderBy('day');
    }
}
