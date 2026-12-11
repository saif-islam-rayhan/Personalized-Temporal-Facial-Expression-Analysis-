<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('analyses', function (Blueprint $table) {
            $table->text('notes')->nullable()->after('error');
            $table->boolean('is_starred')->default(false)->after('notes');
            $table->unsignedInteger('duration_ms')->nullable()->after('is_starred');
            $table->string('source')->nullable()->after('duration_ms'); // upload | sample | api | admin
            $table->foreignId('user_id')->nullable()->after('source')->constrained()->nullOnDelete();
            $table->index(['status', 'created_at']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('last_login_at')->nullable()->after('is_admin');
        });

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 40);
            $table->string('subject')->nullable(); // analysis uuid, user id, ...
            $table->string('description');
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('last_login_at'));
        Schema::table('analyses', function (Blueprint $table) {
            $table->dropIndex(['status', 'created_at']);
            $table->dropConstrainedForeignId('user_id');
            $table->dropColumn(['notes', 'is_starred', 'duration_ms', 'source']);
        });
    }
};
