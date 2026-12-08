<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Period;
use App\Models\Prodi;
use App\Models\User;
use App\Models\UserVote;
use Illuminate\Support\Collection;

/**
 * What a given student would meet if they tried to vote right now: the gates
 * they pass or fail, the ballot they would be served, and anything wrong with
 * that ballot an admin ought to fix before the window opens.
 *
 * Strictly read-only. Nothing here writes, and in particular nothing calls
 * User::ballot(), which would create a surat suara row on demand — looking a
 * student up must never change their state.
 */
class VotingSimulator
{
    /** Find the student an admin typed in: student number first, then e-mail. */
    public function findVoter(string $query): ?User
    {
        $query = trim($query);

        if ($query === '') {
            return null;
        }

        return User::query()->where('nim', $query)->first()
            ?? User::query()->where('email', $query)->first();
    }

    /**
     * @return array<string, mixed>
     */
    public function report(User $voter): array
    {
        $period = Period::active();
        $prodiCode = $voter->prodiCode();

        // The ballot as the student's study programme decides it, with the
        // roll left out: an admin needs to see what someone would be served
        // before they are enrolled, not only after.
        $served = Event::query()->servedTo($prodiCode)->with('prodi')->get();

        $enrolled = $voter->belongsToActivePeriod();
        $ballotStatus = $this->ballotStatus($voter, $period);

        $gates = [
            [
                'label' => 'Terdaftar sebagai pemilih periode ini',
                'passed' => $enrolled,
                'detail' => $enrolled
                    ? null
                    : 'Belum ada di daftar pemilih '.($period?->name ?? 'periode aktif').'. Tambahkan lewat menu Pemilih atau Tarik Data SISKA.',
            ],
            [
                'label' => 'Jendela voting sedang terbuka',
                'passed' => (bool) $period?->votingIsOpen(),
                'detail' => $this->windowDetail($period),
            ],
            [
                'label' => 'Hak suara belum digunakan',
                'passed' => $ballotStatus === null || $ballotStatus === UserVote::STATUS_NOT_VOTED,
                'detail' => match ($ballotStatus) {
                    UserVote::STATUS_VOTED => 'Mahasiswa ini sudah mencoblos di periode aktif.',
                    UserVote::STATUS_PASSED => 'Surat suaranya ditandai "passed".',
                    default => null,
                },
            ],
            [
                'label' => 'Ada pemilihan berkandidat untuk hak suaranya',
                'passed' => $served->isNotEmpty(),
                'detail' => $served->isEmpty()
                    ? 'Tidak ada satu pun pemilihan berkandidat yang cocok dengan hak suara mahasiswa ini.'
                    : null,
            ],
        ];

        $blocked = collect($gates)->firstWhere('passed', false);

        return [
            'student' => [
                'name' => $voter->name,
                'nim' => $voter->nim,
                'email' => $voter->email,
                'role' => $voter->role?->nama_roles ?? (string) $voter->roles,
                'classroom' => $voter->classroom?->name,
                'prodi_code' => $prodiCode,
                'prodi_name' => Prodi::name($prodiCode),
                'prodi_source' => match ($voter->prodiSource()) {
                    'override' => 'diatur manual oleh admin',
                    'siska' => 'dari data SISKA',
                    'nim' => 'dibaca dari NIM',
                    default => 'NIM tidak memuat kode prodi',
                },
                'prodi_from_nim' => $voter->prodiCodeFromNim(),
            ],
            'period' => [
                'name' => $period?->name,
                'starts_at' => $period?->votingStartsAt()?->format('d M Y H:i'),
                'ends_at' => $period?->votingEndsAt()?->format('d M Y H:i'),
                'open' => (bool) $period?->votingIsOpen(),
            ],
            'gates' => $gates,
            'can_vote' => $blocked === null,
            'blocked_by' => $blocked['label'] ?? null,
            'blocked_detail' => $blocked['detail'] ?? null,
            'ballot_status' => $ballotStatus,
            'events' => $this->describeBallot($served),
            'hidden_events' => $this->describeHidden($period, $served),
            'warnings' => $this->warnings($voter, $prodiCode, $served),
        ];
    }

    /**
     * The surat suara status without creating one; null when the student holds
     * no row yet, which is the normal state before their first sign-in.
     */
    private function ballotStatus(User $voter, ?Period $period): ?string
    {
        if (! $period) {
            return null;
        }

        return UserVote::query()
            ->where('user_id', $voter->id)
            ->where('period_id', $period->id)
            ->value('status');
    }

    private function windowDetail(?Period $period): ?string
    {
        if (! $period) {
            return 'Belum ada periode aktif.';
        }

        if ($period->votingIsOpen()) {
            return null;
        }

        if (! $period->votingStartsAt() || ! $period->votingEndsAt()) {
            return 'Jadwal voting periode ini belum diisi.';
        }

        return $period->votingHasEnded()
            ? 'Voting sudah ditutup pada '.$period->votingEndsAt()->format('d M Y H:i').'.'
            : 'Voting baru dibuka pada '.$period->votingStartsAt()->format('d M Y H:i').'.';
    }

    /**
     * @param  Collection<int, Event>  $served
     * @return array<int, array<string, mixed>>
     */
    private function describeBallot(Collection $served): array
    {
        return $served->map(fn (Event $event) => [
            'id' => $event->id,
            'title' => $event->title,
            'type' => $event->type,
            'scope' => $event->isUniversityWide()
                ? 'Universitas'
                : 'Prodi '.($event->prodi?->name ?? $event->id_prodi),
            'candidates' => $event->candidates
                ->map(fn ($candidate) => sprintf(
                    'No. %s — %s%s',
                    str_pad((string) $candidate->number, 2, '0', STR_PAD_LEFT),
                    $candidate->name_candidates,
                    $candidate->is_blank_box ? ' (kotak kosong)' : ''
                ))
                ->all(),
        ])->all();
    }

    /**
     * Elections running in this period that this student will not be shown,
     * each with the reason — the fastest way for an admin to spot an election
     * they thought was live.
     *
     * @param  Collection<int, Event>  $served
     * @return array<int, array<string, mixed>>
     */
    private function describeHidden(?Period $period, Collection $served): array
    {
        if (! $period) {
            return [];
        }

        return Event::query()
            ->where('period_id', $period->id)
            ->whereKeyNot($served->pluck('id')->all())
            ->withCount('candidates')
            ->with('prodi')
            ->orderBy('id')
            ->get()
            ->map(fn (Event $event) => [
                'title' => $event->title,
                'reason' => $event->candidates_count === 0
                    ? 'Belum ada kandidat'
                    : 'Milik prodi '.($event->prodi?->name ?? $event->id_prodi),
            ])
            ->all();
    }

    /**
     * Things that are not outright blockers but would make the ballot wrong,
     * confusing or embarrassing on the day.
     *
     * @param  Collection<int, Event>  $served
     * @return array<int, string>
     */
    private function warnings(User $voter, ?string $prodiCode, Collection $served): array
    {
        $warnings = [];

        if ($prodiCode === null) {
            $warnings[] = 'NIM "'.$voter->nim.'" tidak memuat kode prodi, jadi mahasiswa ini hanya akan melihat pemilihan tingkat universitas.';
        } elseif (! Prodi::query()->whereKey($prodiCode)->exists()) {
            $warnings[] = 'Kode prodi '.$prodiCode.' dari NIM-nya tidak ada di tabel prodi.';
        } elseif ($served->every(fn (Event $event) => $event->isUniversityWide())) {
            $warnings[] = 'Belum ada pemilihan berkandidat untuk prodi '.$prodiCode.', jadi mahasiswa ini hanya mendapat pemilihan tingkat universitas.';
        }

        if ($voter->nim === null || $voter->nim === '') {
            $warnings[] = 'Akun ini tidak punya NIM, sehingga tidak bisa dicocokkan dengan data SISKA.';
        }

        // The transfer case: the number says one programme, the ballot follows
        // another. Harmless once it is deliberate, alarming when it is not, so
        // it is stated either way.
        $fromNim = $voter->prodiCodeFromNim();

        if ($fromNim !== null && $prodiCode !== null && $fromNim !== $prodiCode) {
            $warnings[] = 'NIM-nya berkode prodi '.$fromNim.' ('.(Prodi::name($fromNim) ?? 'tidak dikenal').
                '), tetapi surat suara HIMA mengikuti '.$prodiCode.' ('.(Prodi::name($prodiCode) ?? 'tidak dikenal').
                ') karena '.($voter->prodiSource() === 'override' ? 'diatur manual oleh admin' : 'itu yang tercatat di SISKA').'.';
        }

        foreach ($served as $event) {
            $candidates = $event->candidates;
            $label = '"'.$event->title.'"';

            if ($candidates->pluck('number')->duplicates()->isNotEmpty()) {
                $warnings[] = 'Nomor urut kandidat di '.$label.' ada yang kembar.';
            }

            if ($candidates->where('is_blank_box', true)->count() > 1) {
                $warnings[] = $label.' punya lebih dari satu kotak kosong.';
            }

            $withoutPhoto = $candidates
                ->reject(fn ($candidate) => $candidate->is_blank_box)
                ->filter(fn ($candidate) => $candidate->imageUrl() === null);

            if ($withoutPhoto->isNotEmpty()) {
                $warnings[] = 'Kandidat tanpa foto di '.$label.': '.$withoutPhoto->pluck('name_candidates')->join(', ').'.';
            }

            if ($candidates->reject(fn ($candidate) => $candidate->is_blank_box)->count() === 1
                && $candidates->where('is_blank_box', true)->isEmpty()) {
                $warnings[] = $label.' hanya punya satu kandidat dan tidak ada kotak kosong, jadi pemilih tidak punya pilihan lain.';
            }
        }

        return $warnings;
    }
}
