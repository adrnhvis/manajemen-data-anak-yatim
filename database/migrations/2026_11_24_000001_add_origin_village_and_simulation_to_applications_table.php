<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->foreignUlid('origin_village_id')
                ->nullable()
                ->constrained('villages')
                ->nullOnDelete();
            $table->boolean('is_simulation')->default(false);
            $table->index(['is_simulation', 'period_year', 'status']);
            $table->index(['origin_village_id', 'status']);
        });

        $this->backfillOriginVillageIds();
    }

    public function down(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->dropIndex(['is_simulation', 'period_year', 'status']);
            $table->dropIndex(['origin_village_id', 'status']);
            $table->dropForeign(['origin_village_id']);
            $table->dropColumn(['origin_village_id', 'is_simulation']);
        });
    }

    private function backfillOriginVillageIds(): void
    {
        $lastApplicationId = null;

        while (true) {
            $query = DB::table('applications')
                ->join('children', 'children.id', '=', 'applications.child_id')
                ->join('addresses', 'addresses.id', '=', 'children.address_id')
                ->whereNull('applications.origin_village_id')
                ->whereNotNull('addresses.village_id');

            if ($lastApplicationId !== null) {
                $query->where('applications.id', '>', $lastApplicationId);
            }

            $applications = $query
                ->orderBy('applications.id')
                ->limit(500)
                ->get(['applications.id', 'addresses.village_id']);

            if ($applications->isEmpty()) {
                break;
            }

            foreach ($applications->groupBy('village_id') as $villageId => $batch) {
                DB::table('applications')
                    ->whereIn('id', $batch->pluck('id'))
                    ->whereNull('origin_village_id')
                    ->update(['origin_village_id' => $villageId]);
            }

            $lastApplicationId = $applications->last()->id;
        }
    }
};
