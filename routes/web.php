<?php

use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\CurriculumController;
use App\Http\Controllers\GenerationController;
use App\Http\Controllers\LearningController;
use App\Http\Controllers\PlaybackController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\ScriptController;
use App\Http\Controllers\StudioController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::view('/login', 'login')->name('login')->middleware('guest');
Route::post('/login', function (Request $request) {
    $credentials = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
    if (! Auth::attempt($credentials)) {
        return back()->withInput($request->only('email'))->withErrors(['email' => 'Thông tin đăng nhập không đúng.']);
    }
    $request->session()->regenerate();

    return redirect()->intended('/');
})->middleware(['guest', 'throttle:8,1']);

Route::middleware(['auth', 'auth.session'])->group(function () {
    Route::post('/logout', function (Request $request) {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    });
    Route::get('/', [LearningController::class, 'dashboard']);
    Route::get('/lessons', [LearningController::class, 'library']);
    Route::get('/lessons/{lesson}', [LearningController::class, 'lesson'])->whereNumber('lesson');
    Route::get('/roadmap', [LearningController::class, 'roadmap']);
    Route::get('/knowledge', [ReviewController::class, 'knowledge']);
    Route::get('/review', [ReviewController::class, 'due']);
    Route::post('/knowledge/{knowledge}/review', [ReviewController::class, 'add'])->whereNumber('knowledge');
    Route::post('/review/{item}/rate', [ReviewController::class, 'rate'])->whereNumber('item');
    Route::post('/plan', [ReviewController::class, 'plan']);
    Route::get('/analytics', [AnalyticsController::class, 'index']);
    Route::get('/analytics/export', [AnalyticsController::class, 'export']);
    Route::post('/lessons/{lesson}/favorite', [LearningController::class, 'favorite'])->whereNumber('lesson');
    Route::post('/studio/lessons/{lesson}/archive', [StudioController::class, 'archive'])->whereNumber('lesson');
    Route::post('/studio/{revision}/segments/{segment}/delete', [StudioController::class, 'deleteSegment'])->whereNumber(['revision', 'segment']);
    Route::get('/settings', [LearningController::class, 'settings']);
    Route::post('/settings', [LearningController::class, 'preferences']);
    Route::post('/settings/password', [LearningController::class, 'password'])->middleware('throttle:5,1');
    Route::get('/manifest/{lesson}', [LearningController::class, 'manifest'])->whereNumber('lesson');
    Route::get('/audio/{segment}', [LearningController::class, 'audio'])->whereNumber('segment');
    Route::get('/queue', [LearningController::class, 'queue']);
    Route::put('/queue', [LearningController::class, 'saveQueue']);
    Route::get('/progress', [PlaybackController::class, 'show']);
    Route::post('/playback', [PlaybackController::class, 'start']);
    Route::post('/progress', [PlaybackController::class, 'save'])->middleware('throttle:120,1');
    Route::post('/listening', [PlaybackController::class, 'ledger'])->middleware('throttle:60,1');
    Route::get('/manifest/recap', [ReviewController::class, 'recap']);
    Route::get('/studio/curriculum', [CurriculumController::class, 'roadmap']);
    Route::post('/studio/curriculum', [CurriculumController::class, 'saveWeek']);
    Route::post('/studio/curriculum/{week}/delete', [CurriculumController::class, 'deleteWeek'])->whereNumber('week');
    Route::get('/studio/vocabulary', [CurriculumController::class, 'vocabulary']);
    Route::post('/studio/vocabulary', [CurriculumController::class, 'saveKnowledge']);
    Route::post('/studio/vocabulary/{knowledge}/remove', [CurriculumController::class, 'removeKnowledge'])->whereNumber('knowledge');
    Route::post('/studio/vocabulary/{knowledge}/restore', [CurriculumController::class, 'restoreKnowledge'])->whereNumber('knowledge');
    Route::post('/studio/lessons/{lesson}', [StudioController::class, 'updateLesson'])->whereNumber('lesson');
    Route::post('/studio/import', [ScriptController::class, 'import']);
    Route::get('/studio/{revision}/export', [ScriptController::class, 'export'])->whereNumber('revision');
    Route::post('/studio/generate/text', [GenerationController::class, 'text'])->middleware('throttle:10,1');
    Route::post('/studio/generate/speech/{segment}', [GenerationController::class, 'speech'])->whereNumber('segment')->middleware('throttle:20,1');
    Route::post('/roadmap/{week}/lessons', [GenerationController::class, 'lessons'])->whereNumber('week')->middleware('throttle:30,1');
    Route::post('/studio/generate/{generation}/cancel', [GenerationController::class, 'cancel'])->whereNumber('generation');
    Route::post('/studio/{revision}/approve', [GenerationController::class, 'approve'])->whereNumber('revision');
    Route::get('/studio/preview/{segment}', [LearningController::class, 'previewAudio'])->whereNumber('segment');
    Route::get('/studio', [StudioController::class, 'index']);
    Route::post('/studio', [StudioController::class, 'create']);
    Route::post('/studio/{revision}/segments', [StudioController::class, 'segment'])->whereNumber('revision');
    Route::post('/studio/{revision}/publish', [StudioController::class, 'publish'])->whereNumber('revision');
    Route::post('/studio/{revision}/draft', [StudioController::class, 'cloneDraft'])->whereNumber('revision');
});
