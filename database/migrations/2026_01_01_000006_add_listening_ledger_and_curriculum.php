<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Wall-clock intervals already counted, in epoch milliseconds.
        Schema::create('listening_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->uuid('event');
            $table->unsignedBigInteger('started');
            $table->unsignedBigInteger('ended');
            $table->unique(['user_id', 'event']);
            $table->index(['user_id', 'ended']);
        });
        Schema::create('listening_groups', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained();
            $table->date('day');
            $table->string('category', 30);
            $table->unsignedBigInteger('played')->default(0);
            $table->primary(['user_id', 'day', 'category']);
        });
        Schema::table('knowledge', fn (Blueprint $table) => $table->timestamp('archived_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('knowledge', fn (Blueprint $table) => $table->dropColumn('archived_at'));
        Schema::dropIfExists('listening_groups');
        Schema::dropIfExists('listening_events');
    }
};
