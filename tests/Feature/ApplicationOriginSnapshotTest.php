<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Enums\Gender;
use App\Enums\LivingWith;
use App\Enums\ReviewLevel;
use App\Models\Address;
use App\Models\Application;
use App\Models\Child;
use App\Models\District;
use App\Models\Household;
use App\Models\Province;
use App\Models\Regency;
use App\Models\User;
use App\Models\Village;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApplicationOriginSnapshotTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Village $villageA;

    private Village $villageB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();

        $province = Province::create(['name' => 'Riau', 'code' => '14']);
        $regency = Regency::create(['province_id' => $province->id, 'name' => 'Pelalawan', 'code' => '1405']);
        $district = District::create(['regency_id' => $regency->id, 'name' => 'Pangkalan Kerinci', 'code' => '140501']);

        $this->villageA = Village::create(['district_id' => $district->id, 'name' => 'Desa A', 'code' => '1405010001']);
        $this->villageB = Village::create(['district_id' => $district->id, 'name' => 'Desa B', 'code' => '1405010002']);
    }

    public function test_new_application_automatically_snapshots_origin_village_from_child_address(): void
    {
        $child = $this->createChildWithVillage($this->villageA);

        $application = Application::create([
            'child_id' => $child->id,
            'period_year' => 2026,
            'status' => ApplicationStatus::DRAFT,
            'current_review_level' => ReviewLevel::VILLAGE,
            'created_by' => $this->user->id,
        ]);

        $this->assertSame($this->villageA->id, $application->origin_village_id);
        $this->assertTrue($application->originVillage->is($this->villageA));
    }

    public function test_explicit_origin_village_id_is_not_overwritten_on_creation(): void
    {
        $child = $this->createChildWithVillage($this->villageA);

        $application = Application::create([
            'child_id' => $child->id,
            'origin_village_id' => $this->villageB->id,
            'period_year' => 2026,
            'status' => ApplicationStatus::DRAFT,
            'current_review_level' => ReviewLevel::VILLAGE,
            'created_by' => $this->user->id,
        ]);

        $this->assertSame($this->villageB->id, $application->origin_village_id);
        $this->assertTrue($application->originVillage->is($this->villageB));
    }

    public function test_child_address_change_does_not_affect_existing_submitted_application(): void
    {
        $child = $this->createChildWithVillage($this->villageA);

        $application = Application::create([
            'child_id' => $child->id,
            'period_year' => 2026,
            'status' => ApplicationStatus::SUBMITTED,
            'current_review_level' => ReviewLevel::DISTRICT,
            'created_by' => $this->user->id,
            'submitted_at' => now(),
        ]);

        $this->assertSame($this->villageA->id, $application->origin_village_id);

        // Alamat anak pindah ke Desa B
        $child->address->update(['village_id' => $this->villageB->id]);

        $this->assertSame($this->villageA->id, $application->fresh()->origin_village_id);
        $this->assertSame($this->villageB->id, $child->fresh()->address->village_id);
    }

    public function test_draft_application_allows_updating_origin_village_id(): void
    {
        $child = $this->createChildWithVillage($this->villageA);

        $application = Application::create([
            'child_id' => $child->id,
            'period_year' => 2026,
            'status' => ApplicationStatus::DRAFT,
            'current_review_level' => ReviewLevel::VILLAGE,
            'created_by' => $this->user->id,
        ]);

        $application->update(['origin_village_id' => $this->villageB->id]);

        $this->assertSame($this->villageB->id, $application->fresh()->origin_village_id);
    }

    public function test_non_draft_application_ignores_or_rejects_changes_to_origin_village_id(): void
    {
        $child = $this->createChildWithVillage($this->villageA);

        $application = Application::create([
            'child_id' => $child->id,
            'period_year' => 2026,
            'status' => ApplicationStatus::SUBMITTED,
            'current_review_level' => ReviewLevel::DISTRICT,
            'created_by' => $this->user->id,
            'submitted_at' => now(),
        ]);

        $this->assertSame($this->villageA->id, $application->origin_village_id);

        $application->update(['origin_village_id' => $this->villageB->id]);

        $this->assertSame($this->villageA->id, $application->fresh()->origin_village_id);
    }

    private function createChildWithVillage(Village $village): Child
    {
        $household = Household::create(['kk_number' => '1405001234567890']);
        $address = Address::create([
            'village_id' => $village->id,
            'rt' => '01',
            'rw' => '01',
            'address_detail' => 'Jl. Uji No. 1',
            'living_with' => LivingWith::PARENTS,
        ]);

        return Child::create([
            'household_id' => $household->id,
            'address_id' => $address->id,
            'name' => 'Anak Uji',
            'nik' => '1405001234567890',
            'birth_place' => 'Pelalawan',
            'birth_date' => '2018-01-01',
            'gender' => Gender::FEMALE,
        ]);
    }
}
