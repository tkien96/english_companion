<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('editor')->default(false);
            $table->json('preferences')->nullable();
        });
        Schema::create('weeks', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('objective');
        });
        Schema::create('lessons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('week_id')->constrained();
            $table->unsignedTinyInteger('day');
            $table->string('title');
            $table->text('objective');
            $table->string('category');
        });
        Schema::create('revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lesson_id')->constrained();
            $table->timestamp('published_at')->nullable();
        });
        Schema::create('segments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('revision_id')->constrained();
            $table->unsignedInteger('position');
            $table->string('type');
            $table->string('language');
            $table->text('spoken');
            $table->text('translation')->nullable();
            $table->string('path')->nullable();
            $table->unsignedInteger('duration')->nullable();
        });
        Schema::create('playback', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained();
            $table->uuid('token')->nullable();
            $table->unsignedBigInteger('sequence')->default(0);
            $table->foreignId('segment_id')->nullable()->constrained();
            $table->unsignedInteger('offset')->default(0);
            $table->unsignedBigInteger('accounted_until')->default(0);
        });
        Schema::create('listening_days', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained();
            $table->date('day');
            $table->unsignedBigInteger('played')->default(0);
            $table->primary(['user_id', 'day']);
        });
        Schema::create('coverage', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained();
            $table->foreignId('segment_id')->constrained();
            $table->json('ranges');
            $table->primary(['user_id', 'segment_id']);
        });
        Schema::create('queue_items', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained();
            $table->foreignId('lesson_id')->constrained();
            $table->unsignedInteger('position');
            $table->primary(['user_id', 'lesson_id']);
        });
    }

    public function down(): void
    {
        foreach (['queue_items', 'coverage', 'listening_days', 'playback', 'segments', 'revisions', 'lessons', 'weeks'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['editor', 'preferences']));
    }
};
