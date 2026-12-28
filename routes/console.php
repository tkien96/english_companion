<?php

use App\Models\User;
use App\Services\LessonProduction;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;

Artisan::command('companion:user {email} {--editor}', function () {
    $password = $this->secret('Mật khẩu (ít nhất 12 ký tự)');
    if (strlen($password ?? '') < 12 || ! filter_var($this->argument('email'), FILTER_VALIDATE_EMAIL)) {
        $this->error('Email hoặc mật khẩu không hợp lệ.');

        return 1;
    }
    $user = new User;
    $user->forceFill(['name' => 'Kiên', 'email' => $this->argument('email'),
        'password' => Hash::make($password), 'editor' => $this->option('editor')])->save();

    return 0;
});

Artisan::command('lessons:produce', fn (LessonProduction $production) => $production->work())
    ->purpose('Create the lessons requested on the roadmap');
