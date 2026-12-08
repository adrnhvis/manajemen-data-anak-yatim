<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Enums\Gender;
use App\Enums\LivingWith;
use App\Enums\OrganizationUnitType;
use App\Enums\ReviewLevel;
use App\Filament\Pages\ClusterAnalysis;
use App\Models\Address;
use App\Models\Application;
use App\Models\Child;
use App\Models\ClusterResult;
use App\Models\ClusterRun;
use App\Models\District;
use App\Models\Household;
use App\Models\OrganizationUnit;
use App\Models\Province;
use App\Models\Regency;
use App\Models\User;
use App\Models\Village;
use App\Models\WorkflowHistory;
use App\Services\ClusterAnalysisService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ClusterAnalysisServiceTest extends TestCase
{
    use RefreshDatabase;

    private User $kabupaten;

    /** @var list<Village> */
    private array $villages = [];

    private User $creator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
        $this->seedRegionsAndUsers();
    }

    #[Test]
    public function running_analysis_stores_a_new_run_for_each_invocation(): void
    {
        $this->seedVillageApplications(villageCount: 6, perVillage: 6);
        $service = app(ClusterAnalysisService::class);

        $first = $service->run($this->kabupaten, null, 5, 2);
        $second = $service->run($this->kabupaten, null, 5, 3);

        $this->assertNotSame($first->id, $second->id);
        $this->assertSame(2, ClusterRun::query()->count());
        $this->assertSame(6, ClusterResult::query()->where('cluster_run_id', $first->id)->count());
        $this->assertSame(6, ClusterResult::query()->where('cluster_run_id', $second->id)->count());
        $this->assertSame(2, $first->k);
        $this->assertSame(3, $second->k);
        $this->assertSame($this->kabupaten->id, $first->user_id);
        $this->assertSame(42, $first->random_seed);
    }

    #[Test]
    public function rerunning_with_same_inputs_produces_same_assignments(): void
    {
        $this->seedVillageApplications(villageCount: 6, perVillage: 6);
        $service = app(ClusterAnalysisService::class);

        $first = $service->run($this->kabupaten, null, 5, 2);
        $second = $service->run($this->kabupaten, null, 5, 2);

        $this->assertEqualsWithDelta($first->silhouette, $second->silhouette, 1e-9);
        $this->assertSame(
            $first->results()->orderBy('village_id')->pluck('cluster_index')->all(),
            $second->results()->orderBy('village_id')->pluck('cluster_index')->all(),
        );
    }

    #[Test]
    public function invalid_k_is_rejected_without_storing_anything(): void
    {
        $this->seedVillageApplications(villageCount: 4, perVillage: 6);

        $this->expectException(InvalidArgumentException::class);
        try {
            app(ClusterAnalysisService::class)->run($this->kabupaten, null, 5, 4); // k harus <= n-1 = 3
        } finally {
            $this->assertSame(0, ClusterRun::query()->count());
        }
    }

    #[Test]
    public function too_few_eligible_regions_is_rejected(): void
    {
        $this->seedVillageApplications(villageCount: 2, perVillage: 6);

        $this->expectException(InvalidArgumentException::class);
        app(ClusterAnalysisService::class)->run($this->kabupaten, null, 5, 2);
    }

    #[Test]
    public function only_admin_kabupaten_and_super_admin_may_run_analysis(): void
    {
        $this->seedVillageApplications(villageCount: 6, perVillage: 6);
        $kelurahan = User::factory()->create(['organization_unit_id' => $this->villageUnit()->id]);
        $kelurahan->assignRole('admin_kelurahan');

        $this->expectException(AuthorizationException::class);
        app(ClusterAnalysisService::class)->run($kelurahan, null, 5, 2);
    }

    #[Test]
    public function kecamatan_user_is_rejected_even_with_report_permission(): void
    {
        $this->seedVillageApplications(villageCount: 6, perVillage: 6);
        $kecamatan = User::factory()->create(['organization_unit_id' => $this->districtUnit()->id]);
        $kecamatan->assignRole('admin_kecamatan');

        $this->expectException(AuthorizationException::class);
        app(ClusterAnalysisService::class)->run($kecamatan, null, 5, 2);
    }

    #[Test]
    public function in_progress_applications_are_excluded_from_indicators(): void
    {
        // Pengajuan berjalan (submitted) tidak boleh mengubah indikator wilayah.
        $this->seedVillageApplications(villageCount: 4, perVillage: 6);
        $village = $this->villages[0];
        $this->makeApplication($village, 900, ApplicationStatus::SUBMITTED, submitDays: 1);

        $preview = app(ClusterAnalysisService::class)->preview($this->kabupaten, null, 5);
        $row = collect($preview['dataset']['eligible'])->firstWhere('village_id', $village->id);

        $this->assertNotNull($row);
        $this->assertSame(6, $row['applications_count']);
        $this->assertSame(1, $preview['dataset']['applications_in_progress']);
    }

    #[Test]
    public function minimum_applications_threshold_excludes_small_regions(): void
    {
        $this->seedVillageApplications(villageCount: 3, perVillage: 6);
        $this->seedVillageApplications(villageCount: 2, perVillage: 2, startIndex: 100);

        $preview = app(ClusterAnalysisService::class)->preview($this->kabupaten, null, 5);

        $this->assertCount(3, $preview['dataset']['eligible']);
        $this->assertCount(2, $preview['dataset']['excluded']);
    }

    #[Test]
    public function analysis_stores_no_personal_child_data_in_results(): void
    {
        $this->seedVillageApplications(villageCount: 6, perVillage: 6);
        $run = app(ClusterAnalysisService::class)->run($this->kabupaten, null, 5, 2);

        $serialized = json_encode([$run->toArray(), $run->results()->get()->toArray()]);
        $this->assertStringNotContainsString('Anak ', $serialized);
        $this->assertStringNotContainsString('140500', $serialized);
    }

    #[Test]
    public function page_renders_saved_run_results_after_analysis(): void
    {
        $this->seedVillageApplications(villageCount: 6, perVillage: 6);
        $run = app(ClusterAnalysisService::class)->run($this->kabupaten, null, 5, 2);

        $this->actingAs($this->kabupaten);
        $component = Livewire::test(ClusterAnalysis::class)
            ->set('activeRunId', $run->id)
            ->assertSuccessful();

        $component->assertSee('Hasil Analisis')
            ->assertSee('Silhouette Score')
            ->assertSee($this->villages[0]->name);
    }

    private function seedRegionsAndUsers(): void
    {
        $province = Province::create(['name' => 'Riau', 'code' => '14']);
        $regency = Regency::create(['province_id' => $province->id, 'name' => 'Pelalawan', 'code' => '1405']);
        $district = District::create(['regency_id' => $regency->id, 'name' => 'Pangkalan Kerinci', 'code' => '140501']);
        $this->district = $district;

        $this->kabupaten = User::factory()->create(['organization_unit_id' => $this->regencyUnit($regency)->id]);
        $this->kabupaten->assignRole('admin_kabupaten');
        $this->creator = User::factory()->create(['organization_unit_id' => $this->villageUnit()->id]);
        $this->creator->assignRole('admin_kelurahan');
    }

    private ?District $district = null;

    private function regencyUnit(Regency $regency): OrganizationUnit
    {
        return OrganizationUnit::query()->firstOrCreate(
            ['name' => 'Kab. Pelalawan'],
            ['type' => OrganizationUnitType::REGENCY, 'regency_id' => $regency->id]
        );
    }

    private function districtUnit(): OrganizationUnit
    {
        return OrganizationUnit::query()->firstOrCreate(
            ['name' => 'Kec. Pangkalan Kerinci'],
            ['type' => OrganizationUnitType::DISTRICT, 'district_id' => $this->district->id]
        );
    }

    private function villageUnit(): OrganizationUnit
    {
        return OrganizationUnit::query()->firstOrCreate(
            ['name' => 'Kel. Kerinci Kota'],
            ['type' => OrganizationUnitType::VILLAGE, 'village_id' => $this->districtVillage()->id]
        );
    }

    private function districtVillage(): Village
    {
        return Village::query()->firstOrCreate(
            ['code' => '1405011001'],
            ['district_id' => $this->district->id, 'name' => 'Kerinci Kota']
        );
    }

    /**
     * Membuat beberapa wilayah, masing-masing dengan pengajuan berkeputusan final.
     * Pola revisi/penolakan dibuat berbeda agar fitur tidak seragam.
     */
    private function seedVillageApplications(int $villageCount, int $perVillage, int $startIndex = 0): void
    {
        for ($v = 0; $v < $villageCount; $v++) {
            $village = Village::query()->create([
                'district_id' => $this->district->id,
                'name' => 'Wilayah '.($startIndex + $v),
                'code' => sprintf('1405011%06d', $startIndex + $v),
            ]);
            $this->villages[] = $village;

            for ($i = 0; $i < $perVillage; $i++) {
                $revisions = ($v + $i) % 3;
                $rejected = ($v + $i) % 4 === 0;
                $this->makeApplication(
                    $village,
                    ($startIndex + $v) * 1000 + $i,
                    $rejected ? ApplicationStatus::REJECTED : ApplicationStatus::VERIFIED,
                    submitDays: 1 + (($v + $i) % 5),
                    revisions: $revisions,
                );
            }
        }
    }

    private function makeApplication(Village $village, int $seq, ApplicationStatus $status, int $submitDays, int $revisions = 0): Application
    {
        $household = Household::create(['kk_number' => sprintf('140500%06d', $seq)]);
        $address = Address::create([
            'village_id' => $village->id, 'rt' => '01', 'rw' => '01',
            'address_detail' => 'Jl. Contoh '.$seq, 'living_with' => LivingWith::PARENTS,
        ]);
        $child = Child::create([
            'household_id' => $household->id, 'address_id' => $address->id, 'name' => 'Anak '.$seq,
            'nik' => sprintf('140500%010d', $seq), 'birth_place' => 'Pelalawan',
            'birth_date' => '2018-01-15', 'gender' => Gender::FEMALE,
        ]);

        $createdAt = now()->startOfDay()->subDays(60);
        $application = Application::create([
            'child_id' => $child->id, 'period_year' => (int) now()->year,
            'status' => ApplicationStatus::DRAFT, 'current_review_level' => ReviewLevel::VILLAGE,
            'created_by' => $this->creator->id,
        ]);
        $application->forceFill(['created_at' => $createdAt])->saveQuietly();

        $time = $createdAt->copy()->addDays($submitDays);
        $this->event($application, 'submit', ApplicationStatus::DRAFT, ApplicationStatus::SUBMITTED, $time);
        for ($r = 0; $r < $revisions; $r++) {
            $time = $time->copy()->addDay();
            $this->event($application, 'request_revision', ApplicationStatus::SUBMITTED, ApplicationStatus::REVISION_REQUIRED, $time);
            $time = $time->copy()->addDay();
            $this->event($application, 'submit', ApplicationStatus::REVISION_REQUIRED, ApplicationStatus::SUBMITTED, $time);
        }

        if ($status === ApplicationStatus::REJECTED) {
            $this->event($application, 'reject', ApplicationStatus::SUBMITTED, ApplicationStatus::REJECTED, $time->copy()->addDay());
        } elseif ($status === ApplicationStatus::VERIFIED) {
            $this->event($application, 'verify', ApplicationStatus::SUBMITTED, ApplicationStatus::VERIFIED, $time->copy()->addDay());
        }

        // Status final dipasang langsung; riwayat sudah mencatat keputusannya.
        $application->forceFill(['status' => $status])->saveQuietly();

        return $application;
    }

    private function event(Application $app, string $action, ApplicationStatus $from, ApplicationStatus $to, $at): void
    {
        WorkflowHistory::create([
            'application_id' => $app->id, 'from_status' => $from, 'to_status' => $to,
            'action' => $action, 'acted_by' => $this->creator->id, 'acted_at' => $at,
        ]);
    }
}
