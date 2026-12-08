<?php

namespace App\Filament\Pages;

use App\Models\Period;
use App\Models\UserVote;
use App\Services\VotingSimulator;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\TextSize;

/**
 * Type a student's NIM and see what they would meet if they tried to vote now:
 * the gates they pass, the ballot they would be served, and what is wrong with
 * it. Read-only — looking a student up never changes their state.
 *
 * From here an admin can open the real voting screen as a rehearsal. That part
 * writes nothing either; see VotingSimulationController.
 *
 * Every component below reads its state through a closure and the layout never
 * changes shape. Filament caches a page's content schema early in the Livewire
 * request — before an action has run — so a schema built out of $this->report
 * would be stale on the very request that fills it in.
 */
class VotingSimulation extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-beaker';

    protected static ?string $navigationLabel = 'Simulasi Voting';

    protected static ?string $title = 'Simulasi Voting';

    protected static ?int $navigationSort = 80;

    protected static ?string $slug = 'simulasi-voting';

    /** @var array<string, mixed> */
    public ?array $data = [];

    /** @var array<string, mixed>|null */
    public ?array $report = null;

    public ?int $voterId = null;

    public function mount(): void
    {
        $this->form->fill(['nim' => request()->query('nim')]);

        if (filled($this->data['nim'] ?? null)) {
            $this->check();
        }
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('nim')
                    ->label('NIM mahasiswa')
                    ->placeholder('contoh: 230102001')
                    ->helperText('Boleh juga memakai e-mail kampusnya. Pemeriksaan ini tidak mengubah data apa pun.')
                    ->required()
                    ->autofocus(),
            ])
            ->statePath('data');
    }

    public function check(): void
    {
        $nim = (string) ($this->form->getState()['nim'] ?? '');

        $voter = app(VotingSimulator::class)->findVoter($nim);

        if (! $voter) {
            $this->report = null;
            $this->voterId = null;

            Notification::make()
                ->title('Mahasiswa tidak ditemukan')
                ->body('Tidak ada akun dengan NIM atau e-mail "'.$nim.'". Akun dibuat saat mahasiswa login SSO pertama kali, atau lewat Tarik Data SISKA.')
                ->warning()
                ->send();

            return;
        }

        $this->voterId = $voter->getKey();
        $this->report = app(VotingSimulator::class)->report($voter);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            $this->formComponent(),
            $this->studentSection(),
            $this->verdictSection(),
            $this->ballotSection(),
            $this->issuesSection(),
            $this->rehearsalSection(),
        ]);
    }

    private function formComponent(): Form
    {
        return Form::make([EmbeddedSchema::make('form')])
            ->id('form')
            ->livewireSubmitHandler('check')
            ->footer([
                Actions::make([
                    Action::make('check')
                        ->label('Periksa')
                        ->icon('heroicon-o-magnifying-glass')
                        ->submit('check'),
                ])->key('form-actions'),
            ]);
    }

    private function studentSection(): Component
    {
        return Section::make()
            ->heading(fn (): string => $this->report['student']['name'] ?? '')
            ->description(fn (): string => trim(($this->report['student']['nim'] ?? '—').' · '.($this->report['student']['email'] ?? '—')))
            ->icon('heroicon-o-user')
            ->visible(fn (): bool => $this->report !== null)
            ->schema([
                Grid::make(3)->schema([
                    TextEntry::make('role')
                        ->label('Peran')
                        ->state(fn () => $this->report['student']['role'] ?? null),
                    TextEntry::make('classroom')
                        ->label('Kelas')
                        ->placeholder('—')
                        ->state(fn () => $this->report['student']['classroom'] ?? null),
                    TextEntry::make('prodi')
                        ->label('Prodi yang dipakai')
                        ->placeholder('tidak terbaca')
                        ->helperText(fn () => $this->report['student']['prodi_source'] ?? null)
                        ->state(fn () => ($code = $this->report['student']['prodi_code'] ?? null)
                            ? $code.' — '.($this->report['student']['prodi_name'] ?? 'tidak ada di tabel prodi')
                            : null),
                ]),
            ]);
    }

    private function verdictSection(): Component
    {
        return Section::make('Hasil pemeriksaan')
            ->icon(fn (): string => ($this->report['can_vote'] ?? false) ? 'heroicon-o-check-circle' : 'heroicon-o-exclamation-triangle')
            ->visible(fn (): bool => $this->report !== null)
            ->schema([
                TextEntry::make('verdict')
                    ->hiddenLabel()
                    ->size(TextSize::Large)
                    ->weight('bold')
                    ->color(fn (): string => ($this->report['can_vote'] ?? false) ? 'success' : 'danger')
                    ->state(fn (): string => ($this->report['can_vote'] ?? false)
                        ? 'Mahasiswa ini bisa mencoblos sekarang.'
                        : 'Mahasiswa ini TIDAK bisa mencoblos sekarang.'),

                TextEntry::make('verdictDetail')
                    ->hiddenLabel()
                    ->visible(fn (): bool => $this->report !== null && ! $this->report['can_vote'])
                    ->state(fn () => $this->report['blocked_detail'] ?? $this->report['blocked_by'] ?? null),

                TextEntry::make('gates')
                    ->label('Pemeriksaan')
                    ->listWithLineBreaks()
                    ->state(fn (): array => collect($this->report['gates'] ?? [])
                        ->map(fn (array $gate): string => ($gate['passed'] ? '✅ ' : '❌ ')
                            .$gate['label']
                            .($gate['passed'] || ! $gate['detail'] ? '' : ' — '.$gate['detail']))
                        ->all()),

                Grid::make(3)->schema([
                    TextEntry::make('period')
                        ->label('Periode')
                        ->placeholder('belum ada periode aktif')
                        ->state(fn () => $this->report['period']['name'] ?? null),
                    TextEntry::make('window')
                        ->label('Jadwal voting')
                        ->placeholder('belum diisi')
                        ->state(fn () => ($start = $this->report['period']['starts_at'] ?? null)
                            ? $start.' → '.$this->report['period']['ends_at']
                            : null),
                    TextEntry::make('ballotStatus')
                        ->label('Status surat suara')
                        ->badge()
                        ->color(fn (): string => match ($this->report['ballot_status'] ?? null) {
                            UserVote::STATUS_VOTED => 'success',
                            UserVote::STATUS_PASSED => 'warning',
                            null => 'gray',
                            default => 'info',
                        })
                        ->state(fn (): string => $this->report['ballot_status'] ?? 'belum ada'),
                ]),
            ]);
    }

    private function ballotSection(): Component
    {
        return Section::make()
            ->heading(fn (): string => 'Surat suara yang akan dilihat ('.count($this->report['events'] ?? []).' pemilihan)')
            ->description('Urutannya sama dengan urutan tahapan di halaman voting.')
            ->icon('heroicon-o-rectangle-stack')
            ->visible(fn (): bool => $this->report !== null)
            ->schema([
                TextEntry::make('noEvents')
                    ->hiddenLabel()
                    ->color('danger')
                    ->visible(fn (): bool => ($this->report['events'] ?? []) === [])
                    ->state('Tidak ada pemilihan berkandidat yang cocok. Mahasiswa ini akan melihat halaman kosong.'),

                RepeatableEntry::make('events')
                    ->hiddenLabel()
                    ->contained(false)
                    ->visible(fn (): bool => ($this->report['events'] ?? []) !== [])
                    ->state(fn (): array => $this->report['events'] ?? [])
                    ->schema([
                        Grid::make(2)->schema([
                            TextEntry::make('title')->label('Pemilihan')->weight('bold'),
                            TextEntry::make('scope')->label('Lingkup')->badge(),
                        ]),
                        TextEntry::make('candidates')
                            ->label('Kandidat di surat suara')
                            ->listWithLineBreaks()
                            ->bulleted(),
                    ]),
            ]);
    }

    private function issuesSection(): Component
    {
        return Section::make('Perlu diperiksa')
            ->icon('heroicon-o-wrench-screwdriver')
            ->visible(fn (): bool => $this->report !== null
                && ($this->report['warnings'] !== [] || $this->report['hidden_events'] !== []))
            ->schema([
                TextEntry::make('warnings')
                    ->label('Peringatan')
                    ->color('warning')
                    ->listWithLineBreaks()
                    ->bulleted()
                    ->visible(fn (): bool => ($this->report['warnings'] ?? []) !== [])
                    ->state(fn (): array => $this->report['warnings'] ?? []),

                TextEntry::make('hiddenEvents')
                    ->label('Pemilihan periode ini yang tidak muncul untuk mahasiswa ini')
                    ->listWithLineBreaks()
                    ->bulleted()
                    ->visible(fn (): bool => ($this->report['hidden_events'] ?? []) !== [])
                    ->state(fn (): array => collect($this->report['hidden_events'] ?? [])
                        ->map(fn (array $event): string => $event['title'].' — '.$event['reason'])
                        ->all()),
            ]);
    }

    private function rehearsalSection(): Component
    {
        return Section::make('Coba sendiri')
            ->icon('heroicon-o-play')
            ->description('Membuka halaman voting mahasiswa ini di tab baru. Suaranya tetap bisa dikirim, lalu dibatalkan sebelum tersimpan.')
            ->visible(fn (): bool => $this->report !== null)
            ->schema([
                Actions::make([
                    Action::make('openSimulation')
                        ->label('Buka Simulasi Voting')
                        ->icon('heroicon-o-arrow-top-right-on-square')
                        ->url(fn (): ?string => $this->voterId ? route('simulation.voting', $this->voterId) : null)
                        ->openUrlInNewTab()
                        ->disabled(fn (): bool => ($this->report['events'] ?? []) === []),
                ]),
            ]);
    }

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }

    public function getSubheading(): ?string
    {
        return 'Periksa apa yang akan didapat seorang mahasiswa saat mencoblos. Tidak ada data yang tersimpan.'
            .(Period::activeId() === null ? ' Saat ini belum ada periode aktif.' : '');
    }
}
