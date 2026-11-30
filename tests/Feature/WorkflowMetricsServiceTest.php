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
use App\Models\WorkflowHistory;
use App\Services\WorkflowMetricsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkflowMetricsServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_village_metrics_count_returns_rejections_and_response_days(): void
    {
        $province = Province::create(['name' => 'Riau', 'code' => '14']);
        $regency = Regency::create(['province_id' => $province->id, 'name' => 'Pelalawan', 'code' => '1405']);
        $district = District::create(['regency_id' => $regency->id, 'name' => 'Pangkalan Kerinci', 'code' => '140501']);
        $village = Village::create(['district_id' => $district->id, 'name' => 'Kerinci Kota', 'code' => '1405011001']);
        Village::create(['district_id' => $district->id, 'name' => 'Desa Kosong', 'code' => '1405011002']);
        $user = User::factory()->create();

        // Pengajuan 1: dibuat t0, diajukan t0+2h, dikembalikan 1x, dikirim ulang 3 hari kemudian, dan akhirnya diverifikasi.
        $t0 = now()->startOfDay()->subDays(30);
        $a1 = $this->makeApplication($village, $user, 1, $t0);
        $this->event($a1, 'submit', ApplicationStatus::DRAFT, ApplicationStatus::SUBMITTED, $t0->copy()->addDays(2));
        $this->event($a1, 'request_revision', ApplicationStatus::SUBMITTED, ApplicationStatus::REVISION_REQUIRED, $t0->copy()->addDays(3));
        $this->event($a1, 'submit', ApplicationStatus::REVISION_REQUIRED, ApplicationStatus::SUBMITTED, $t0->copy()->addDays(6));
        $this->event($a1, 'verify', ApplicationStatus::VALIDATED, ApplicationStatus::VERIFIED, $t0->copy()->addDays(8));
        $a1->update(['status' => ApplicationStatus::VERIFIED]);

        // Pengajuan 2: langsung diajukan hari ke-4 lalu ditolak.
        $a2 = $this->makeApplication($village, $user, 2, $t0);
        $this->event($a2, 'submit', ApplicationStatus::DRAFT, ApplicationStatus::SUBMITTED, $t0->copy()->addDays(4));
        $this->event($a2, 'reject', ApplicationStatus::SUBMITTED, ApplicationStatus::REJECTED, $t0->copy()->addDays(5));
        $a2->update(['status' => ApplicationStatus::REJECTED]);

        // Pengajuan 3: masih draft -> tidak dihitung.
        $this->makeApplication($village, $user, 3, $t0);

        $result = (new WorkflowMetricsService)->villageMetrics();

        $this->assertSame(2, $result['villages_total']);
        $this->assertCount(1, $result['rows']);

        $row = $result['rows'][0];
        $this->assertSame('Kerinci Kota', $row['village_name']);
        $this->assertSame(2, $row['applications_count']);
        $this->assertEqualsWithDelta(0.5, $row['avg_returns'], 0.0001);        // 1 revisi / 2 pengajuan
        $this->assertEqualsWithDelta(0.5, $row['reject_rate'], 0.0001);        // 1 ditolak / 2
        $this->assertEqualsWithDelta(3.0, $row['avg_resubmit_days'], 0.0001);  // 3 hari merespons revisi
        $this->assertEqualsWithDelta(3.0, $row['avg_first_submit_days'], 0.0001); // (2 + 4) / 2
        $this->assertSame(2, $result['applications_valid']);
        $this->assertSame(0, $result['applications_excluded']);
    }

    public function test_sim_03_application_with_one_revision(): void
    {
        $village = $this->createVillage('Desa SIM-03');
        $user = User::factory()->create();
        $t0 = now()->startOfDay()->subDays(20);

        $app = $this->makeApplication($village, $user, 101, $t0);
        $this->event($app, 'submit', ApplicationStatus::DRAFT, ApplicationStatus::SUBMITTED, $t0->copy()->addDays(1));
        $this->event($app, 'request_revision', ApplicationStatus::SUBMITTED, ApplicationStatus::REVISION_REQUIRED, $t0->copy()->addDays(3));
        $this->event($app, 'submit', ApplicationStatus::REVISION_REQUIRED, ApplicationStatus::SUBMITTED, $t0->copy()->addDays(7));
        $this->event($app, 'verify', ApplicationStatus::VALIDATED, ApplicationStatus::VERIFIED, $t0->copy()->addDays(10));
        $app->update(['status' => ApplicationStatus::VERIFIED]);

        $metrics = (new WorkflowMetricsService)->villageMetrics();
        $row = collect($metrics['rows'])->firstWhere('village_id', $village->id);

        $this->assertNotNull($row);
        $this->assertSame(1, $row['applications_count']);
        $this->assertEqualsWithDelta(1.0, $row['avg_returns'], 0.0001);
        $this->assertEqualsWithDelta(4.0, $row['avg_resubmit_days'], 0.0001); // 7 - 3 = 4 hari
    }

    public function test_sim_04_application_with_multiple_revisions_chronologically_paired(): void
    {
        $village = $this->createVillage('Desa SIM-04');
        $user = User::factory()->create();
        $t0 = now()->startOfDay()->subDays(25);

        $app = $this->makeApplication($village, $user, 102, $t0);
        $this->event($app, 'submit', ApplicationStatus::DRAFT, ApplicationStatus::SUBMITTED, $t0->copy()->addDays(1));
        // Revisi 1: day 2 -> submit day 5 (selisih 3 hari)
        $this->event($app, 'request_revision', ApplicationStatus::SUBMITTED, ApplicationStatus::REVISION_REQUIRED, $t0->copy()->addDays(2));
        $this->event($app, 'submit', ApplicationStatus::REVISION_REQUIRED, ApplicationStatus::SUBMITTED, $t0->copy()->addDays(5));
        // Revisi 2: day 7 -> submit day 12 (selisih 5 hari)
        $this->event($app, 'request_revision', ApplicationStatus::SUBMITTED, ApplicationStatus::REVISION_REQUIRED, $t0->copy()->addDays(7));
        $this->event($app, 'submit', ApplicationStatus::REVISION_REQUIRED, ApplicationStatus::SUBMITTED, $t0->copy()->addDays(12));
        $this->event($app, 'verify', ApplicationStatus::VALIDATED, ApplicationStatus::VERIFIED, $t0->copy()->addDays(15));
        $app->update(['status' => ApplicationStatus::VERIFIED]);

        $metrics = (new WorkflowMetricsService)->villageMetrics();
        $row = collect($metrics['rows'])->firstWhere('village_id', $village->id);

        $this->assertNotNull($row);
        $this->assertSame(1, $row['applications_count']);
        $this->assertEqualsWithDelta(2.0, $row['avg_returns'], 0.0001);
        $this->assertEqualsWithDelta(4.0, $row['avg_resubmit_days'], 0.0001); // (3 + 5) / 2 = 4.0 hari
    }

    public function test_sim_05_village_without_revisions(): void
    {
        $village = $this->createVillage('Desa SIM-05');
        $user = User::factory()->create();
        $t0 = now()->startOfDay()->subDays(15);

        $app = $this->makeApplication($village, $user, 103, $t0);
        $this->event($app, 'submit', ApplicationStatus::DRAFT, ApplicationStatus::SUBMITTED, $t0->copy()->addDays(2));
        $this->event($app, 'verify', ApplicationStatus::VALIDATED, ApplicationStatus::VERIFIED, $t0->copy()->addDays(5));
        $app->update(['status' => ApplicationStatus::VERIFIED]);

        $metrics = (new WorkflowMetricsService)->villageMetrics();
        $row = collect($metrics['rows'])->firstWhere('village_id', $village->id);

        $this->assertNotNull($row);
        $this->assertSame(1, $row['applications_count']);
        $this->assertEqualsWithDelta(0.0, $row['avg_returns'], 0.0001);
        $this->assertNull($row['avg_resubmit_days']);
    }

    public function test_sim_06_completed_application_without_submit_or_unresolved_revision_excluded(): void
    {
        $village = $this->createVillage('Desa SIM-06');
        $user = User::factory()->create();
        $t0 = now()->startOfDay()->subDays(15);

        // Kasus 1: verified tetapi tidak pernah punya submit history
        $appWithoutSubmit = $this->makeApplication($village, $user, 104, $t0);
        $this->event($appWithoutSubmit, 'verify', ApplicationStatus::VALIDATED, ApplicationStatus::VERIFIED, $t0->copy()->addDays(3));
        $appWithoutSubmit->update(['status' => ApplicationStatus::VERIFIED]);

        // Kasus 2: punya request_revision tetapi tidak ada submit berikutnya (revisi menggantung namun status terminal)
        $appUnresolvedRevision = $this->makeApplication($village, $user, 105, $t0);
        $this->event($appUnresolvedRevision, 'submit', ApplicationStatus::DRAFT, ApplicationStatus::SUBMITTED, $t0->copy()->addDays(1));
        $this->event($appUnresolvedRevision, 'request_revision', ApplicationStatus::SUBMITTED, ApplicationStatus::REVISION_REQUIRED, $t0->copy()->addDays(2));
        $this->event($appUnresolvedRevision, 'reject', ApplicationStatus::REVISION_REQUIRED, ApplicationStatus::REJECTED, $t0->copy()->addDays(4));
        $appUnresolvedRevision->update(['status' => ApplicationStatus::REJECTED]);

        $metrics = (new WorkflowMetricsService)->villageMetrics();
        $row = collect($metrics['rows'])->firstWhere('village_id', $village->id);

        $this->assertNull($row);
        $this->assertSame(2, $metrics['without_history']);
        $this->assertSame(2, $metrics['applications_excluded']);
    }

    public function test_sim_07_avg_first_submit_days_uses_first_submit_action_not_submitted_at(): void
    {
        $village = $this->createVillage('Desa SIM-07');
        $user = User::factory()->create();
        $t0 = now()->startOfDay()->subDays(20);

        $app = $this->makeApplication($village, $user, 106, $t0);
        // First submit pada hari ke-3 (t0 + 3d)
        $this->event($app, 'submit', ApplicationStatus::DRAFT, ApplicationStatus::SUBMITTED, $t0->copy()->addDays(3));
        $this->event($app, 'request_revision', ApplicationStatus::SUBMITTED, ApplicationStatus::REVISION_REQUIRED, $t0->copy()->addDays(4));
        // Resubmit pada hari ke-6 (submitted_at sering kali ditimpa saat resubmit)
        $this->event($app, 'submit', ApplicationStatus::REVISION_REQUIRED, ApplicationStatus::SUBMITTED, $t0->copy()->addDays(6));
        $this->event($app, 'verify', ApplicationStatus::VALIDATED, ApplicationStatus::VERIFIED, $t0->copy()->addDays(8));
        $app->update([
            'status' => ApplicationStatus::VERIFIED,
            'submitted_at' => $t0->copy()->addDays(6), // ditimpa tanggal resubmit
        ]);

        $metrics = (new WorkflowMetricsService)->villageMetrics();
        $row = collect($metrics['rows'])->firstWhere('village_id', $village->id);

        $this->assertNotNull($row);
        // Harus dihitung dari created_at (t0) ke first submit (t0+3d) = 3 hari, BUKAN dari submitted_at (6 hari)
        $this->assertEqualsWithDelta(3.0, $row['avg_first_submit_days'], 0.0001);
    }

    public function test_sim_08_non_terminal_applications_are_excluded_from_clustering_metrics(): void
    {
        $village = $this->createVillage('Desa SIM-08');
        $user = User::factory()->create();
        $t0 = now()->startOfDay()->subDays(10);

        $statuses = [
            ApplicationStatus::DRAFT,
            ApplicationStatus::SUBMITTED,
            ApplicationStatus::REVISION_REQUIRED,
            ApplicationStatus::VALIDATED,
        ];

        foreach ($statuses as $idx => $status) {
            $app = $this->makeApplication($village, $user, 107 + $idx, $t0);
            $this->event($app, 'submit', ApplicationStatus::DRAFT, ApplicationStatus::SUBMITTED, $t0->copy()->addDays(1));
            $app->update(['status' => $status]);
        }

        $metrics = (new WorkflowMetricsService)->villageMetrics();
        $row = collect($metrics['rows'])->firstWhere('village_id', $village->id);

        $this->assertNull($row);
        $this->assertSame(0, $metrics['applications_valid']);
        $this->assertSame(0, $metrics['applications_excluded']); // non-terminal tidak dihitung excluded
    }

    public function test_sim_09_actual_and_simulation_datasets_are_strictly_isolated(): void
    {
        $village = $this->createVillage('Desa SIM-09');
        $user = User::factory()->create();
        $t0 = now()->startOfDay()->subDays(10);

        // Aplikasi Aktual
        $actualApp = $this->makeApplication($village, $user, 115, $t0);
        $this->event($actualApp, 'submit', ApplicationStatus::DRAFT, ApplicationStatus::SUBMITTED, $t0->copy()->addDays(2));
        $this->event($actualApp, 'verify', ApplicationStatus::VALIDATED, ApplicationStatus::VERIFIED, $t0->copy()->addDays(4));
        $actualApp->update(['status' => ApplicationStatus::VERIFIED, 'is_simulation' => false]);

        // Aplikasi Simulasi
        $simApp = $this->makeApplication($village, $user, 116, $t0);
        $this->event($simApp, 'submit', ApplicationStatus::DRAFT, ApplicationStatus::SUBMITTED, $t0->copy()->addDays(5));
        $this->event($simApp, 'reject', ApplicationStatus::SUBMITTED, ApplicationStatus::REJECTED, $t0->copy()->addDays(7));
        $simApp->update(['status' => ApplicationStatus::REJECTED, 'is_simulation' => true]);

        $service = new WorkflowMetricsService;

        // Run Actual
        $actualMetrics = $service->villageMetrics(datasetSource: 'actual');
        $actualRow = collect($actualMetrics['rows'])->firstWhere('village_id', $village->id);
        $this->assertNotNull($actualRow);
        $this->assertSame(1, $actualRow['applications_count']);
        $this->assertEqualsWithDelta(0.0, $actualRow['reject_rate'], 0.0001); // hanya actualApp (verified)
        $this->assertEqualsWithDelta(2.0, $actualRow['avg_first_submit_days'], 0.0001);

        // Run Simulation
        $simMetrics = $service->villageMetrics(datasetSource: 'simulation');
        $simRow = collect($simMetrics['rows'])->firstWhere('village_id', $village->id);
        $this->assertNotNull($simRow);
        $this->assertSame(1, $simRow['applications_count']);
        $this->assertEqualsWithDelta(1.0, $simRow['reject_rate'], 0.0001); // hanya simApp (rejected)
        $this->assertEqualsWithDelta(5.0, $simRow['avg_first_submit_days'], 0.0001);
    }

    public function test_preflight_checks_eligibility_and_readiness(): void
    {
        $service = new WorkflowMetricsService;
        $preflight = $service->preflight(minApplications: 2);

        $this->assertArrayHasKey('villages_total', $preflight);
        $this->assertArrayHasKey('villages_eligible', $preflight);
        $this->assertArrayHasKey('villages_excluded', $preflight);
        $this->assertArrayHasKey('villages_without_applications', $preflight);
        $this->assertArrayHasKey('applications_valid', $preflight);
        $this->assertArrayHasKey('applications_excluded', $preflight);
        $this->assertArrayHasKey('is_ready', $preflight);
    }

    private function createVillage(string $name): Village
    {
        $province = Province::firstOrCreate(['name' => 'Riau', 'code' => '14']);
        $regency = Regency::firstOrCreate(['name' => 'Pelalawan', 'code' => '1405'], ['province_id' => $province->id]);
        $district = District::firstOrCreate(['name' => 'Pangkalan Kerinci', 'code' => '140501'], ['regency_id' => $regency->id]);

        return Village::create([
            'district_id' => $district->id,
            'name' => $name,
            'code' => '140501'.rand(1000, 9999),
        ]);
    }

    private function makeApplication(Village $village, User $creator, int $i, $createdAt): Application
    {
        $household = Household::create(['kk_number' => sprintf('140500%06d', $i)]);
        $address = Address::create([
            'village_id' => $village->id, 'rt' => '01', 'rw' => '01',
            'address_detail' => 'Jl. Contoh '.$i, 'living_with' => LivingWith::PARENTS,
        ]);
        $child = Child::create([
            'household_id' => $household->id, 'address_id' => $address->id, 'name' => 'Anak '.$i,
            'nik' => sprintf('140500%010d', $i), 'birth_place' => 'Pelalawan',
            'birth_date' => '2018-01-15', 'gender' => Gender::FEMALE,
        ]);
        $application = Application::create([
            'child_id' => $child->id, 'period_year' => (int) now()->year,
            'status' => ApplicationStatus::DRAFT, 'current_review_level' => ReviewLevel::VILLAGE,
            'created_by' => $creator->id,
        ]);
        $application->forceFill(['created_at' => $createdAt])->saveQuietly();

        return $application;
    }

    private function event(Application $app, string $action, ApplicationStatus $from, ApplicationStatus $to, $at): void
    {
        WorkflowHistory::create([
            'application_id' => $app->id, 'from_status' => $from, 'to_status' => $to,
            'action' => $action, 'acted_by' => $app->created_by, 'acted_at' => $at,
        ]);
    }
}
