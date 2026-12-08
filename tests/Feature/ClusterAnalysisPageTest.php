<?php

namespace Tests\Feature;

use App\Enums\OrganizationUnitType;
use App\Filament\Pages\ClusterAnalysis;
use App\Models\ClusterRun;
use App\Models\District;
use App\Models\OrganizationUnit;
use App\Models\Province;
use App\Models\Regency;
use App\Models\User;
use App\Models\Village;
use App\Services\ClusterAnalysisService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ClusterAnalysisPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
    }

    #[Test]
    public function admin_kabupaten_can_open_the_page(): void
    {
        $this->actingAs($this->userWithRole('admin_kabupaten', OrganizationUnitType::REGENCY));

        Livewire::test(ClusterAnalysis::class)->assertSuccessful();
    }

    #[Test]
    public function kelurahan_and_kecamatan_users_are_denied(): void
    {
        $this->actingAs($this->userWithRole('admin_kelurahan', OrganizationUnitType::VILLAGE));
        $this->assertFalse(ClusterAnalysis::canAccess());

        $this->actingAs($this->userWithRole('admin_kecamatan', OrganizationUnitType::DISTRICT));
        $this->assertFalse(ClusterAnalysis::canAccess());
    }

    #[Test]
    public function page_does_not_run_analysis_on_load(): void
    {
        $this->actingAs($this->userWithRole('admin_kabupaten', OrganizationUnitType::REGENCY));

        Livewire::test(ClusterAnalysis::class);

        $this->assertSame(0, ClusterRun::query()->count());
    }

    #[Test]
    public function changing_k_does_not_run_analysis(): void
    {
        $this->actingAs($this->userWithRole('admin_kabupaten', OrganizationUnitType::REGENCY));

        Livewire::test(ClusterAnalysis::class)
            ->set('data.k', 3)
            ->set('data.min_applications', 4);

        $this->assertSame(0, ClusterRun::query()->count());
    }

    #[Test]
    public function kelurahan_user_cannot_run_analysis_through_the_service(): void
    {
        $kelurahan = $this->userWithRole('admin_kelurahan', OrganizationUnitType::VILLAGE);
        $this->actingAs($kelurahan);

        // Penolakan dijamin di backend (service), bukan hanya oleh tampilan sidebar.
        $this->expectException(AuthorizationException::class);
        app(ClusterAnalysisService::class)->run($kelurahan, null, 5, 2);
    }

    private function userWithRole(string $role, OrganizationUnitType $type): User
    {
        $province = Province::query()->firstOrCreate(['code' => '14'], ['name' => 'Riau']);
        $regency = Regency::query()->firstOrCreate(['code' => '1405'], ['province_id' => $province->id, 'name' => 'Pelalawan']);
        $district = District::query()->firstOrCreate(['code' => '140501'], ['regency_id' => $regency->id, 'name' => 'Pangkalan Kerinci']);
        $village = Village::query()->firstOrCreate(['code' => '1405011001'], ['district_id' => $district->id, 'name' => 'Kerinci Kota']);

        $unit = OrganizationUnit::query()->create([
            'name' => strtoupper($role).' unit',
            'type' => $type,
            'regency_id' => $regency->id,
            'district_id' => $district->id,
            'village_id' => $village->id,
        ]);

        $user = User::factory()->create(['organization_unit_id' => $unit->id]);
        $user->assignRole($role);

        return $user;
    }
}
