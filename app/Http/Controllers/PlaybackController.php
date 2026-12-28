<?php

namespace App\Http\Controllers;

use App\Services\ListeningLog;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PlaybackController extends Controller
{
    private const LEDGER_DAYS = 30;

    public function show(Request $request)
    {
        return response()->json(DB::table('playback')->where('user_id', $request->user()->id)
            ->leftJoin('segments', 'segments.id', '=', 'playback.segment_id')
            ->leftJoin('revisions', 'revisions.id', '=', 'segments.revision_id')
            ->first(['segment_id', 'offset', 'revision_id', 'lesson_id']));
    }

    public function start(Request $request)
    {
        $token = (string) Str::uuid();
        DB::table('playback')->upsert([
            'user_id' => $request->user()->id, 'token' => $token, 'sequence' => 0,
        ], ['user_id'], ['token', 'sequence']);

        return ['token' => $token];
    }

    public function save(Request $request, ListeningLog $log)
    {
        $event = $request->validate([
            'token' => 'required|uuid', 'sequence' => 'required|integer|min:1', 'event' => 'nullable|uuid',
            'segment_id' => 'required|integer', 'offset' => 'required|integer|min:0',
            'duration' => 'required|integer|min:0|max:'.ListeningLog::MAX_SLICE,
            'from' => 'nullable|integer|min:0', 'to' => 'nullable|integer|min:0', 'age' => 'nullable|integer|min:0',
        ]);
        $segment = $this->playable([$event['segment_id']])->first();
        abort_unless($segment, 404);

        return DB::transaction(function () use ($request, $event, $segment, $log) {
            $user = $request->user();
            $playback = DB::table('playback')->where('user_id', $user->id);
            $state = $playback->lockForUpdate()->first();
            abort_unless($state && $state->token === $event['token'], 409);
            if ($event['sequence'] <= $state->sequence) {
                return response()->noContent();
            }
            // Requests can wait behind a slow one, so the slice ends when the device measured it.
            $end = CarbonImmutable::now()->getTimestampMs() - min($event['age'] ?? 0, self::LEDGER_DAYS * 86400000);
            $start = max($end - $event['duration'], $state->accounted_until);
            $log->record($user, $event['event'] ?? (string) Str::uuid(), $segment, $start, $end, $event['from'] ?? 0, $event['to'] ?? 0);
            $playback->update([
                'sequence' => $event['sequence'], 'segment_id' => $event['segment_id'],
                'offset' => min($event['offset'], $segment->duration),
                'accounted_until' => $start < $end ? $end : $state->accounted_until,
            ]);

            return response()->noContent();
        }, 3);
    }

    /** Accepts slices kept on a device while it was offline or after another device took over playback. */
    public function ledger(Request $request, ListeningLog $log)
    {
        $data = $request->validate([
            'sent_at' => 'required|integer|min:0', 'slices' => 'required|array|list|max:100',
            'slices.*.event' => 'required|uuid', 'slices.*.segment_id' => 'required|integer',
            'slices.*.ended_at' => 'required|integer|min:0',
            'slices.*.duration' => 'required|integer|min:1|max:'.ListeningLog::MAX_SLICE,
            'slices.*.from' => 'nullable|integer|min:0', 'slices.*.to' => 'nullable|integer|min:0',
        ]);
        $now = CarbonImmutable::now()->getTimestampMs();
        $oldest = $now - self::LEDGER_DAYS * 86400000;
        // The device clock may be wrong, so timestamps are shifted by its difference from the server.
        $skew = $now - $data['sent_at'];
        $segments = $this->playable(array_column($data['slices'], 'segment_id'));

        DB::transaction(function () use ($request, $data, $log, $segments, $now, $oldest, $skew) {
            $user = $request->user();
            DB::table('playback')->insertOrIgnore(['user_id' => $user->id]);
            DB::table('playback')->where('user_id', $user->id)->lockForUpdate()->first();
            foreach ($data['slices'] as $slice) {
                $end = min($now, $slice['ended_at'] + $skew);
                $segment = $segments->get($slice['segment_id']);
                // Slices that can never be counted are dropped so the device does not resend them forever.
                if ($segment && $end >= $oldest) {
                    $log->record($user, $slice['event'], $segment, $end - $slice['duration'], $end, $slice['from'] ?? 0, $slice['to'] ?? 0);
                }
            }
        }, 3);

        return response()->noContent();
    }

    private function playable(array $ids)
    {
        return DB::table('segments')->join('revisions', 'revisions.id', '=', 'segments.revision_id')
            ->join('lessons', 'lessons.id', '=', 'revisions.lesson_id')
            ->whereNotNull('published_at')->where('segments.duration', '>', 0)->whereIn('segments.id', $ids)
            ->get(['segments.id', 'segments.duration', 'lessons.category'])->keyBy('id');
    }
}
