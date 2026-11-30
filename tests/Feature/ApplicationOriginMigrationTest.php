<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class ApplicationOriginMigrationTest extends TestCase
{
    public function test_application_model_allows_origin_and_casts_simulation_flag(): void
    {
        $villageId = (string) Str::ulid();
        $application = new Application([
            'origin_village_id' => $villageId,
            'is_simulation' => 1,
        ]);

        $this->assertSame($villageId, $application->origin_village_id);
        $this->assertTrue($application->is_simulation);
    }

    public function test_migration_backfills_origin_village_and_defaults_simulation_to_false(): void
    {
        $migrationPath = 'database/migrations/2026_11_24_000001_add_origin_village_and_simulation_to_applications_table.php';
        $migrationName = pathinfo($migrationPath, PATHINFO_FILENAME);

        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $initialBatch = DB::table('migrations')->where('migration', $migrationName)->value('batch');
        $this->assertNotNull($initialBatch);
        $this->assertSame(0, Artisan::call('migrate:rollback', [
            '--path' => $migrationPath,
            '--batch' => $initialBatch,
            '--force' => true,
        ]));

        $legacy = $this->createLegacyApplication();
        $additionalApplications = [];
        $createdAt = now();

        foreach (range(2027, 2526) as $periodYear) {
            $additionalApplications[] = [
                'id' => (string) Str::ulid(),
                'child_id' => $legacy['child_id'],
                'period_year' => $periodYear,
                'status' => 'verified',
                'created_by' => $legacy['user_id'],
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ];
        }

        foreach (array_chunk($additionalApplications, 100) as $batch) {
            DB::table('applications')->insert($batch);
        }

        $this->assertSame(0, Artisan::call('migrate', [
            '--path' => $migrationPath,
            '--force' => true,
        ]));

        $application = DB::table('applications')->where('id', $legacy['application_id'])->first();

        $this->assertSame($legacy['village_id'], $application->origin_village_id);
        $this->assertFalse((bool) $application->is_simulation);
        $this->assertSame(501, DB::table('applications')->where('origin_village_id', $legacy['village_id'])->count());

        $newApplicationId = (string) Str::ulid();
        DB::table('applications')->insert([
            'id' => $newApplicationId,
            'child_id' => $legacy['child_id'],
            'period_year' => 2527,
            'status' => 'draft',
            'created_by' => $legacy['user_id'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertFalse((bool) DB::table('applications')->where('id', $newApplicationId)->value('is_simulation'));

        $indexes = collect(DB::select('PRAGMA index_list("applications")'))->pluck('name');

        $this->assertContains('applications_is_simulation_period_year_status_index', $indexes);
        $this->assertContains('applications_origin_village_id_status_index', $indexes);

        $foreignKeys = collect(DB::select('PRAGMA foreign_key_list("applications")'));

        $this->assertTrue($foreignKeys->contains(
            fn (object $foreignKey): bool => $foreignKey->table === 'villages'
                && $foreignKey->from === 'origin_village_id'
                && strtoupper($foreignKey->on_delete) === 'SET NULL'
        ));

        $migrationBatch = DB::table('migrations')->where('migration', $migrationName)->value('batch');
        $this->assertNotNull($migrationBatch);
        $this->assertSame(0, Artisan::call('migrate:rollback', [
            '--path' => $migrationPath,
            '--batch' => $migrationBatch,
            '--force' => true,
        ]));
        $this->assertFalse(Schema::hasColumn('applications', 'origin_village_id'));
        $this->assertFalse(Schema::hasColumn('applications', 'is_simulation'));
        $this->assertTrue(DB::table('applications')->where('id', $legacy['application_id'])->exists());
    }

    /**
     * @return array{application_id: string, child_id: string, user_id: string, village_id: string}
     */
    private function createLegacyApplication(): array
    {
        $now = now();
        $user = User::factory()->create();
        $provinceId = (string) Str::ulid();
        $regencyId = (string) Str::ulid();
        $districtId = (string) Str::ulid();
        $villageId = (string) Str::ulid();
        $householdId = (string) Str::ulid();
        $addressId = (string) Str::ulid();
        $childId = (string) Str::ulid();
        $applicationId = (string) Str::ulid();

        DB::table('provinces')->insert([
            'id' => $provinceId,
            'name' => 'Test Province',
            'code' => 'S1T01-P',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('regencies')->insert([
            'id' => $regencyId,
            'province_id' => $provinceId,
            'name' => 'Test Regency',
            'code' => 'S1T01-R',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('districts')->insert([
            'id' => $districtId,
            'regency_id' => $regencyId,
            'name' => 'Test District',
            'code' => 'S1T01-D',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('villages')->insert([
            'id' => $villageId,
            'district_id' => $districtId,
            'name' => 'Test Village',
            'code' => 'S1T01-V',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('households')->insert([
            'id' => $householdId,
            'kk_number' => str_repeat('0', 16),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('addresses')->insert([
            'id' => $addressId,
            'village_id' => $villageId,
            'rt' => '01',
            'rw' => '01',
            'address_detail' => 'Test address',
            'living_with' => 'other',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('children')->insert([
            'id' => $childId,
            'household_id' => $householdId,
            'address_id' => $addressId,
            'name' => 'Test Child',
            'nik' => str_repeat('0', 16),
            'birth_place' => 'Test',
            'birth_date' => '2010-01-01',
            'gender' => 'male',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('applications')->insert([
            'id' => $applicationId,
            'child_id' => $childId,
            'period_year' => 2026,
            'status' => 'verified',
            'created_by' => $user->id,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return [
            'application_id' => $applicationId,
            'child_id' => $childId,
            'user_id' => $user->id,
            'village_id' => $villageId,
        ];
    }
}
