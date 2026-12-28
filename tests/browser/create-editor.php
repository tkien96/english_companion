<?php

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
abort_unless(app()->environment('testing') && getenv('COMPANION_TEST_STORAGE'), 500);
App\Models\User::factory()->create([
    'email' => 'editor@example.test', 'password' => Illuminate\Support\Facades\Hash::make('browser-fixture-only'),
    'editor' => true,
]);
