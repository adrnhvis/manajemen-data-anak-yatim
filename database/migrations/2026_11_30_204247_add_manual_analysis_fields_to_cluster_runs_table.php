<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cluster_runs', function (Blueprint $table) {
            // Nullable agar run dari perintah clustering:run yang lama tetap valid.
            $table->foreignUlid('user_id')->nullable()->after('id')->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('random_seed')->nullable()->after('min_applications');
            $table->string('algorithm_version', 40)->nullable()->after('random_seed');
            $table->json('feature_configuration')->nullable()->after('algorithm_version');
            $table->index(['is_simulation', 'period_year', 'min_applications']);
        });
    }

    public function down(): void
    {
        Schema::table('cluster_runs', function (Blueprint $table) {
            $table->dropIndex(['is_simulation', 'period_year', 'min_applications']);
            $table->dropForeign(['user_id']);
            $table->dropColumn(['user_id', 'random_seed', 'algorithm_version', 'feature_configuration']);
        });
    }
};
