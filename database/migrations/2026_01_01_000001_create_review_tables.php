<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('knowledge', function (Blueprint $table) {
            $table->id();
            $table->foreignId('segment_id')->constrained();
            $table->string('kind');
            $table->string('term')->unique();
            $table->text('meaning');
            $table->text('example');
        });
        Schema::create('review_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('knowledge_id')->constrained('knowledge');
            $table->integer('stage')->default(-1);
            $table->date('due');
            $table->unique(['user_id', 'knowledge_id']);
            $table->index(['user_id', 'due']);
        });
        Schema::create('review_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('review_item_id')->constrained();
            $table->uuid('event');
            $table->string('rating');
            $table->timestamp('reviewed_at');
            $table->date('next_due');
            $table->unique(['review_item_id', 'event']);
        });
        Schema::create('daily_plans', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained();
            $table->date('day');
            $table->foreignId('lesson_id')->constrained();
            $table->unsignedInteger('position');
            $table->string('activity');
            $table->unsignedBigInteger('duration');
            $table->primary(['user_id', 'day', 'lesson_id']);
        });
    }

    public function down(): void
    {
        foreach (['daily_plans', 'review_attempts', 'review_items', 'knowledge'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
