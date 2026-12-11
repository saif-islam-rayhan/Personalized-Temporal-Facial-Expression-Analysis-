<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analyses', function (Blueprint $table) {
            $table->id();
            $table->string('uuid')->unique();
            $table->string('original_filename')->nullable();
            $table->string('video_path');
            $table->string('status')->default('pending'); // pending|running|done|failed
            $table->string('clip_class')->nullable();
            $table->string('baseline_mode')->default('personal');
            $table->float('baseline_seconds')->default(8);
            $table->string('smooth')->default('moving_average');
            $table->float('tau')->nullable();
            $table->unsignedInteger('segment_count')->nullable();
            $table->json('result_json')->nullable();
            $table->string('timeline_path')->nullable();
            $table->string('result_path')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analyses');
    }
};
