<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Models\Application;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ApplicationOriginSnapshotTest extends TestCase
{
    use RefreshDatabase;

    private string $childId;

    private string $originVillageId;

    private string $otherVillageId;

    private string $userId;

    protected function setUp(): void
    {
        parent::setUp();

        $now = now();
        $provinceId = (string) Str::ulid();
        $regencyId = (string) Str::ulid();
        $districtId = (string) Str::ulid();
        $this->originVillageId = (string) Str::ulid();
        $this->otherVillageId = (string) Str::ulid();
        $householdId = (string) Str::ulid();
        $addressId = (string) Str::ulid();
        $this->childId = (string) Str::ulid();
        $this->userId = User::factory()->create()->id;

        DB::table('provinces')->insert([
            'id' => $provinceId,
            'name' => 'Test Province',
            'code' => 'S1T02-P',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('regencies')->insert([
            'id' => $regencyId,
            'province_id' => $provinceId,
            'name' => 'Test Regency',
            'code' => 'S1T02-R',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('districts')->insert([
            'id' => $districtId,
            'regency_id' => $regencyId,
            'name' => 'Test District',
            'code' => 'S1T02-D',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        foreach ([$this->originVillageId => 'S1T02-V1', $this->otherVillageId => 'S1T02-V2'] as $villageId => $code) {
            DB::table('villages')->insert([
                'id' => $villageId,
                'district_id' => $districtId,
                'name' => 'Test Village',
                'code' => $code,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        DB::table('households')->insert([
            'id' => $householdId,
            'kk_number' => str_repeat('0', 16),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('addresses')->insert([
            'id' => $addressId,
            'village_id' => $this->originVillageId,
            'rt' => '01',
            'rw' => '01',
            'address_detail' => 'Test address',
            'living_with' => 'other',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('children')->insert([
            'id' => $this->childId,
            'household_id' => $householdId,
            'address_id' => $addressId,
            'name' => 'Test Child',
            'nik' => str_repeat('1', 16),
            'birth_place' => 'Test',
            'birth_date' => '2010-01-01',
            'gender' => 'male',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function test_new_application_snapshots_child_village_and_keeps_it_when_address_changes(): void
    {
        $application = $this->createDraftApplication();

        $this->assertSame($this->originVillageId, $application->origin_village_id);
        $this->assertSame($this->originVillageId, $application->originVillage->id);

        DB::table('addresses')
            ->where('id', DB::table('children')->where('id', $this->childId)->value('address_id'))
            ->update(['village_id' => $this->otherVillageId]);

        $this->assertSame($this->originVillageId, $application->fresh()->origin_village_id);
    }

    public function test_explicit_origin_village_is_preserved_when_application_is_created(): void
    {
        $application = $this->createDraftApplication($this->otherVillageId);

        $this->assertSame($this->otherVillageId, $application->origin_village_id);
    }

    public function test_draft_origin_can_change_but_is_ignored_when_submitted(): void
    {
        $application = $this->createDraftApplication();
        $application->origin_village_id = $this->otherVillageId;
        $application->save();
        $this->assertSame($this->otherVillageId, $application->fresh()->origin_village_id);

        $application->status = ApplicationStatus::SUBMITTED;
        $application->origin_village_id = $this->originVillageId;
        $this->assertSame(ApplicationStatus::SUBMITTED, $application->status);
        $application->save();

        $this->assertSame($this->otherVillageId, $application->fresh()->origin_village_id);
    }

    private function createDraftApplication(?string $originVillageId = null): Application
    {
        $application = new Application([
            'child_id' => $this->childId,
            'period_year' => 2026,
            'created_by' => $this->userId,
            'origin_village_id' => $originVillageId,
        ]);
        $application->save();

        return $application;
    }
}
