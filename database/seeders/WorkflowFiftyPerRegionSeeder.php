<?php

namespace Database\Seeders;

use App\Enums\ApplicationStatus;
use App\Enums\Gender;
use App\Enums\LivingWith;
use App\Enums\ReviewLevel;
use App\Models\Address;
use App\Models\Application;
use App\Models\Child;
use App\Models\Household;
use App\Models\User;
use App\Models\Village;
use App\Models\WorkflowHistory;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * DATA SIMULASI: tepat 50 pengajuan untuk setiap kelurahan/desa yang sudah ada.
 *
 * Pembagian per wilayah (dari 50 pengajuan):
 *  - sebagian masih berjalan (status submitted, menunggu kecamatan);
 *  - sebagian ditolak (rejected, oleh kecamatan atau kabupaten);
 *  - sebagian sudah diverifikasi final oleh kabupaten (verified).
 *
 * Bukan data anak yang sebenarnya. Semua anak diberi NIK berawalan 9999 dan nama
 * berawalan "Anak Simulasi", sehingga `WorkflowSimulationSeeder::exists()` dan
 * `clustering:run` menandainya sebagai SIMULASI.
 *
 * Membutuhkan wilayah sudah ada (mis. dari WorkflowSimulationSeeder atau RegionSeeder).
 * Jalankan manual:
 *   php artisan db:seed --class=WorkflowFiftyPerRegionSeeder
 */
class WorkflowFiftyPerRegionSeeder extends Seeder
{
    public const APPLICATIONS_PER_VILLAGE = 50;

    /** Komposisi per wilayah. Jumlah in-progress = sisa dari ditolak + diverifikasi. */
    public const REJECTED_PER_VILLAGE = 10;

    public const VERIFIED_PER_VILLAGE = 25;

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->error('Seeder simulasi tidak boleh dijalankan di production.');

            return;
        }

        if (Village::query()->doesntExist()) {
            $this->command?->error('Belum ada wilayah. Jalankan RegionSeeder atau WorkflowSimulationSeeder terlebih dahulu.');

            return;
        }

        if (WorkflowSimulationSeeder::exists()) {
            $this->command?->warn('Data simulasi sudah ada. Seeder ini tidak dijalankan ulang untuk menghindari duplikasi.');

            return;
        }

        mt_srand(2027); // hasil selalu sama setiap dijalankan

        DB::transaction(function () {
            $actor = User::query()->where('email', 'simulasi@example.test')->first()
                ?? User::factory()->create(['name' => 'Aktor Simulasi', 'email' => 'simulasi@example.test']);

            $now = now()->timestamp;
            $seq = 0;
            $villages = Village::query()->orderBy('code')->get();

            foreach ($villages as $village) {
                for ($i = 0; $i < self::APPLICATIONS_PER_VILLAGE; $i++) {
                    $seq++;
                    $outcome = $this->outcomeFor($i);
                    $createdAt = $now - mt_rand(60, 330) * 86400;
                    $events = $this->events($outcome, $createdAt, $now);
                    $this->storeApplication($village, $actor, $seq, $createdAt, $events, $outcome);
                }
            }

            $this->command?->info(sprintf(
                'Simulasi dibuat: %d wilayah x %d pengajuan = %d pengajuan.',
                $villages->count(),
                self::APPLICATIONS_PER_VILLAGE,
                $seq,
            ));
        });
    }

    /**
     * Urutan indeks menentukan hasil: 0..9 ditolak, 10..34 verified, sisanya submitted.
     */
    private function outcomeFor(int $index): string
    {
        return match (true) {
            $index < self::REJECTED_PER_VILLAGE => 'rejected',
            $index < self::REJECTED_PER_VILLAGE + self::VERIFIED_PER_VILLAGE => 'verified',
            default => 'submitted',
        };
    }

    /**
     * @return list<array{action: string, from: string, to: string, at: int, note: ?string}>
     */
    private function events(string $outcome, int $createdAt, int $now): array
    {
        $events = [];
        $t = $createdAt + mt_rand(1, 6) * 86400;
        $events[] = ['action' => 'submit', 'from' => 'draft', 'to' => 'submitted', 'at' => $t, 'note' => null];

        if ($outcome === 'submitted') {
            return $this->clip($events, $now);
        }

        if ($outcome === 'rejected') {
            $t += mt_rand(1, 4) * 86400;
            $events[] = ['action' => 'reject', 'from' => 'submitted', 'to' => 'rejected', 'at' => $t, 'note' => 'Simulasi: tidak memenuhi syarat'];

            return $this->clip($events, $now);
        }

        $t += mt_rand(1, 4) * 86400;
        $events[] = ['action' => 'validate', 'from' => 'submitted', 'to' => 'validated', 'at' => $t, 'note' => null];
        $t += mt_rand(1, 5) * 86400;
        $events[] = ['action' => 'verify', 'from' => 'validated', 'to' => 'verified', 'at' => $t, 'note' => null];

        return $this->clip($events, $now);
    }

    /** Kejadian di masa depan belum terjadi; potong sampai "sekarang". */
    private function clip(array $events, int $now): array
    {
        return array_values(array_filter($events, fn (array $e) => $e['at'] <= $now));
    }

    /** @param list<array{action: string, from: string, to: string, at: int, note: ?string}> $events */
    private function storeApplication(Village $village, User $actor, int $seq, int $createdAt, array $events, string $outcome): void
    {
        $number = WorkflowSimulationSeeder::NIK_PREFIX.sprintf('%012d', $seq);
        $household = Household::create(['kk_number' => $number]);
        $address = Address::create([
            'village_id' => $village->id,
            'rt' => sprintf('%02d', mt_rand(1, 9)),
            'rw' => sprintf('%02d', mt_rand(1, 5)),
            'address_detail' => 'Alamat simulasi '.$seq,
            'living_with' => collect(LivingWith::cases())->random(),
        ]);
        $child = Child::create([
            'household_id' => $household->id,
            'address_id' => $address->id,
            'name' => WorkflowSimulationSeeder::NAME_PREFIX.$seq,
            'nik' => $number,
            'birth_place' => 'Pelalawan',
            'birth_date' => Carbon::now()->subYears(mt_rand(1, 17))->subDays(mt_rand(0, 364))->toDateString(),
            'gender' => mt_rand(0, 1) ? Gender::MALE : Gender::FEMALE,
        ]);

        $status = ApplicationStatus::from($outcome);
        $submitAt = collect($events)->firstWhere('action', 'submit')['at'];
        $verifyAt = collect($events)->firstWhere('action', 'verify')['at'] ?? null;
        $validateAt = collect($events)->firstWhere('action', 'validate')['at'] ?? null;
        $lastAt = $events === [] ? $createdAt : end($events)['at'];

        $application = Application::unguarded(fn () => Application::create([
            'child_id' => $child->id,
            'period_year' => (int) now()->year,
            'status' => $status,
            'current_review_level' => match ($status) {
                ApplicationStatus::SUBMITTED => ReviewLevel::DISTRICT,
                default => null,
            },
            'created_by' => $actor->id,
            'submitted_at' => Carbon::createFromTimestamp($submitAt),
            'validated_at' => $validateAt ? Carbon::createFromTimestamp($validateAt) : null,
            'verified_at' => $verifyAt ? Carbon::createFromTimestamp($verifyAt) : null,
            'created_at' => Carbon::createFromTimestamp($createdAt),
            'updated_at' => Carbon::createFromTimestamp($lastAt),
        ]));

        foreach ($events as $event) {
            $at = Carbon::createFromTimestamp($event['at']);
            WorkflowHistory::unguarded(fn () => WorkflowHistory::create([
                'application_id' => $application->id,
                'from_status' => $event['from'],
                'to_status' => $event['to'],
                'action' => $event['action'],
                'note' => $event['note'],
                'acted_by' => $actor->id,
                'acted_at' => $at,
                'created_at' => $at,
                'updated_at' => $at,
            ]));
        }
    }
}
