<?php

namespace App\Filament\Pages;

use App\Enums\OrganizationUnitType;
use App\Models\Application;
use App\Models\ClusterRun;
use App\Models\User;
use App\Services\ClusterAnalysisService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use UnitEnum;

class ClusterAnalysis extends Page implements HasSchemas
{
    use InteractsWithSchemas;

    protected string $view = 'filament.pages.cluster-analysis';

    protected static ?string $navigationLabel = 'Analisis Clustering';

    protected static ?string $title = 'Analisis Clustering';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'Verifikasi';

    protected static ?int $navigationSort = 90;

    /** @var array{period_year: ?int, min_applications: int, k: ?int}|null */
    public ?array $data = [];

    /** @var array<string, mixed>|null */
    public ?array $preview = null;

    public ?string $activeRunId = null;

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User
            && ($user->hasRole('super_admin')
                || ($user->hasRole('admin_kabupaten')
                    && $user->organizationUnit?->type === OrganizationUnitType::REGENCY));
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);

        $this->form->fill([
            'period_year' => null,
            'min_applications' => 5,
            'k' => 2,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Konfigurasi Analisis')
                    ->description('Analisis hanya berjalan ketika tombol "Jalankan Analisis" ditekan.')
                    ->schema([
                        Select::make('period_year')
                            ->label('Periode (tahun)')
                            ->placeholder('Semua periode')
                            ->options(fn () => $this->availablePeriods())
                            ->native(false)
                            ->live()
                            ->afterStateUpdated(fn () => $this->preview = null),
                        TextInput::make('min_applications')
                            ->label('Minimum pengajuan per wilayah')
                            ->helperText('Wilayah dengan pengajuan berkeputusan final di bawah angka ini dikeluarkan dari dataset.')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->required()
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn () => $this->preview = null),
                        TextInput::make('k')
                            ->label('Jumlah cluster (K)')
                            ->helperText(fn (Get $get): string => $this->kHelperText())
                            ->numeric()
                            ->integer()
                            ->required(),
                    ])
                    ->columns(3),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('preview')
                ->label('Lihat Ringkasan Dataset')
                ->icon(Heroicon::OutlinedEye)
                ->color('gray')
                ->action(fn () => $this->loadPreview()),
            Action::make('run')
                ->label('Jalankan Analisis')
                ->icon(Heroicon::OutlinedPlay)
                ->color('primary')
                ->requiresConfirmation()
                ->modalDescription('Analisis baru akan disimpan sebagai run terpisah. Hasil sebelumnya tidak akan diubah.')
                ->action(fn () => $this->runAnalysis()),
        ];
    }

    public function loadPreview(): void
    {
        $state = $this->form->getState();
        $this->preview = $this->service()->preview(
            $this->currentUser(),
            $state['period_year'] ? (int) $state['period_year'] : null,
            (int) $state['min_applications'],
        );
    }

    public function runAnalysis(): void
    {
        $state = $this->form->getState();

        try {
            $run = $this->service()->run(
                $this->currentUser(),
                $state['period_year'] ? (int) $state['period_year'] : null,
                (int) $state['min_applications'],
                (int) $state['k'],
            );
        } catch (AuthorizationException $exception) {
            abort(403, $exception->getMessage());
        } catch (InvalidArgumentException $exception) {
            Notification::make()->title('Analisis tidak dapat dijalankan')->body($exception->getMessage())->danger()->send();

            return;
        }

        $this->activeRunId = $run->id;
        $this->loadPreview();

        Notification::make()
            ->title("Analisis selesai: K={$run->k}, skor silhouette ".number_format($run->silhouette, 3, ',', '.'))
            ->success()
            ->send();
    }

    /** @return array<string, string> */
    public function availablePeriods(): array
    {
        return Application::query()
            ->whereNotNull('period_year')
            ->distinct()
            ->orderByDesc('period_year')
            ->pluck('period_year', 'period_year')
            ->mapWithKeys(fn ($year) => [(string) $year => (string) $year])
            ->all();
    }

    /** @return list<ClusterRun> */
    public function savedRuns(): array
    {
        return ClusterRun::query()
            ->where('user_id', $this->currentUser()->id)
            ->latest('created_at')
            ->latest('id')
            ->limit(20)
            ->get()
            ->all();
    }

    private function kHelperText(): string
    {
        $max = $this->preview ? max(0, count($this->preview['dataset']['eligible']) - 1) : null;

        return $max === null
            ? 'Minimal 2. Tekan "Lihat Ringkasan Dataset" untuk mengetahui batas maksimum K.'
            : "Antara 2 dan {$max} untuk wilayah yang memenuhi syarat saat ini.";
    }

    private function service(): ClusterAnalysisService
    {
        return app(ClusterAnalysisService::class);
    }

    private function currentUser(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
