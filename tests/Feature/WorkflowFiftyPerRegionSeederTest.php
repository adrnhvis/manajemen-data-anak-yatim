<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Models\Application;
use App\Models\District;
use App\Models\Province;
use App\Models\Regency;
use App\Models\Village;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\WorkflowFiftyPerRegionSeeder;
use Database\Seeders\WorkflowSimulationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkflowFiftyPerRegionSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_village_gets_exactly_fifty_applications_with_the_expected_outcome_mix(): void
    {
        $this->seedRegionsSmall();

        $this->seed(WorkflowFiftyPerRegionSeeder::class);

        $villages = Village::query()->count();
        $this->assertGreaterThan(0, $villages);

        foreach (Village::query()->get() as $village) {
            $counts = Application::query()
                ->join('children', 'children.id', '=', 'applications.child_id')
                ->join('addresses', 'addresses.id', '=', 'children.address_id')
                ->where('addresses.village_id', $village->id)
                ->selectRaw('applications.status, count(*) as total')
                ->groupBy('applications.status')
                ->pluck('total', 'status');

            $this->assertSame(50, (int) $counts->sum(), "Wilayah {$village->name} harus punya 50 pengajuan.");
            $this->assertSame(10, (int) ($counts[ApplicationStatus::REJECTED->value] ?? 0));
            $this->assertSame(25, (int) ($counts[ApplicationStatus::VERIFIED->value] ?? 0));
            $this->assertSame(15, (int) ($counts[ApplicationStatus::SUBMITTED->value] ?? 0));
        }
    }

    public function test_every_application_has_history_matching_its_status(): void
    {
        $this->seedRegionsSmall();
        $this->seed(WorkflowFiftyPerRegionSeeder::class);

        $applications = Application::query()->with('workflowHistories')->get();
        $this->assertNotEmpty($applications);

        foreach ($applications as $application) {
            $events = $application->workflowHistories;
            $this->assertNotNull($events->firstWhere('action', 'submit'), 'Setiap pengajuan harus punya kejadian submit.');
            $this->assertSame($application->status->value, $events->last()->to_status->value, 'Status harus sama dengan kejadian terakhir.');
        }
    }

    public function test_seeder_is_marked_as_simulation_and_does_not_duplicate(): void
    {
        $this->seedRegionsSmall();
        $this->seed(WorkflowFiftyPerRegionSeeder::class);
        $first = Application::count();

        $this->seed(WorkflowFiftyPerRegionSeeder::class);

        $this->assertSame($first, Application::count());
        $this->assertTrue(WorkflowSimulationSeeder::exists());
    }

    private function seedRegionsSmall(): void
    {
        // Wilayah kecil agar test cepat; struktur dan aturan sama dengan data penuh.
        $province = Province::create(['name' => 'Riau', 'code' => '14']);
        $regency = Regency::create(['province_id' => $province->id, 'name' => 'Pelalawan', 'code' => '1405']);
        $district = District::create(['regency_id' => $regency->id, 'name' => 'Pangkalan Kerinci', 'code' => '140501']);
        foreach (range(1, 2) as $i) {
            Village::create(['district_id' => $district->id, 'name' => "Desa Uji {$i}", 'code' => sprintf('1405011%03d', $i)]);
        }
        $this->seed(RoleAndPermissionSeeder::class);
    }
}
