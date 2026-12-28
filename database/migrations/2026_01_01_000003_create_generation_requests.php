<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('revisions', fn (Blueprint $table) => $table->timestamp('reviewed_at')->nullable());
        Schema::create('generation_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('revision_id')->nullable()->constrained();
            $table->foreignId('segment_id')->nullable()->constrained();
            $table->string('kind');
            $table->string('provider');
            $table->string('status');
            $table->string('fingerprint', 64);
            $table->json('payload');
            $table->unsignedInteger('characters');
            $table->timestamp('requested_at');
            $table->timestamp('finished_at')->nullable();
            $table->unique(['user_id', 'fingerprint']);
            $table->index(['user_id', 'requested_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('generation_requests');
        Schema::table('revisions', fn (Blueprint $table) => $table->dropColumn('reviewed_at'));
    }
};
