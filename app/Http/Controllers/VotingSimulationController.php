<?php

namespace App\Http\Controllers;

use App\Filament\Pages\VotingSimulation;
use App\Http\Requests\Vote\SimulateVoteRequest;
use App\Models\Candidate;
use App\Models\Event;
use App\Models\Period;
use App\Models\User;
use App\Models\UserVote;
use App\Models\Vote;
use App\Services\BallotBox;
use App\Services\BallotPresenter;
use App\Services\VotingSimulator;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Lets an admin walk a chosen student's ballot end to end without casting a
 * vote: the real voting screen, the real validator, the real insert — and a
 * rolled-back transaction, so the tally is untouched.
 *
 * The admin stays signed in as themselves throughout. Nothing here logs
 * anybody in as the student, so this is a rehearsal, never an impersonation.
 */
class VotingSimulationController extends Controller
{
    private const RESULT_KEY = 'simulation.result';

    public function __construct(
        private readonly VotingSimulator $simulator,
        private readonly BallotBox $ballotBox,
        private readonly BallotPresenter $presenter,
    ) {}

    /** The student's ballot, rendered by the same page students vote on. */
    public function show(User $voter): Response
    {
        $events = Event::query()->servedTo($voter->prodiCode())->get();

        return Inertia::render('Voting', [
            'events' => $this->presenter->present($events),
            'simulation' => [
                'voter' => [
                    'name' => $voter->name,
                    'nim' => $voter->nim,
                ],
                'blockedBy' => $this->liveBlockers($voter),
                'submitUrl' => route('simulation.submit', $voter),
                'reportUrl' => VotingSimulation::getUrl(['nim' => $voter->nim]),
            ],
        ]);
    }

    /**
     * Run the ballot through the live write and undo it.
     *
     * The row counts are taken either side of the cast and handed to the
     * result screen: the promise that a simulation stores nothing is worth
     * more when the admin can read it off the database instead of taking our
     * word for it.
     */
    public function submit(SimulateVoteRequest $request, User $voter)
    {
        $period = Period::active();

        if (! $period) {
            return back()->withErrors(['votes' => 'Tidak ada periode aktif untuk disimulasikan.']);
        }

        $votes = $request->validated('votes');

        $votesBefore = Vote::query()->count();
        $ballotsBefore = UserVote::query()->count();
        $statusBefore = UserVote::query()
            ->where('user_id', $voter->id)
            ->where('period_id', $period->id)
            ->value('status');

        $cast = $this->ballotBox->cast($voter, $period, $votes, dryRun: true);

        $votesAfter = Vote::query()->count();
        $ballotsAfter = UserVote::query()->count();
        $statusAfter = UserVote::query()
            ->where('user_id', $voter->id)
            ->where('period_id', $period->id)
            ->value('status');

        session()->put(self::RESULT_KEY, [
            'accepted' => $cast->accepted,
            'rejection' => $cast->rejection(),
            'choices' => $this->describeChoices($votes),
            'liveBlockers' => $this->liveBlockers($voter),
            'proof' => [
                'votesBefore' => $votesBefore,
                'votesAfter' => $votesAfter,
                'ballotsBefore' => $ballotsBefore,
                'ballotsAfter' => $ballotsAfter,
                'statusBefore' => $statusBefore ?? 'belum ada surat suara',
                'statusAfter' => $statusAfter ?? 'belum ada surat suara',
            ],
        ]);

        return redirect()->route('simulation.result', $voter);
    }

    public function result(User $voter): Response
    {
        $result = session()->pull(self::RESULT_KEY, []);

        return Inertia::render('SimulationResult', [
            'voter' => [
                'name' => $voter->name,
                'nim' => $voter->nim,
            ],
            'result' => $result,
            'retryUrl' => route('simulation.voting', $voter),
            'reportUrl' => VotingSimulation::getUrl(['nim' => $voter->nim]),
        ]);
    }

    /**
     * What would have turned this student away on the live endpoint. Empty
     * means the rehearsal matched reality exactly.
     *
     * @return array<int, string>
     */
    private function liveBlockers(User $voter): array
    {
        $report = $this->simulator->report($voter);

        return collect($report['gates'])
            ->reject(fn (array $gate) => $gate['passed'])
            ->map(fn (array $gate) => $gate['detail'] ?? $gate['label'])
            ->values()
            ->all();
    }

    /**
     * Turn the submitted ids into the lines an admin can actually read.
     *
     * @param  array<int, array{event_id: mixed, candidate_id: mixed}>  $votes
     * @return array<int, array<string, mixed>>
     */
    private function describeChoices(array $votes): array
    {
        $events = Event::query()
            ->whereKey(collect($votes)->pluck('event_id')->all())
            ->pluck('title', 'id');

        $candidates = Candidate::query()
            ->whereKey(collect($votes)->pluck('candidate_id')->all())
            ->get()
            ->keyBy('id');

        return collect($votes)->map(function (array $vote) use ($events, $candidates) {
            $candidate = $candidates->get((int) $vote['candidate_id']);

            return [
                'event' => $events[(int) $vote['event_id']] ?? ('Pemilihan #'.$vote['event_id']),
                'number' => $candidate ? str_pad((string) $candidate->number, 2, '0', STR_PAD_LEFT) : '—',
                'candidate' => $candidate?->name_candidates ?? ('Kandidat #'.$vote['candidate_id']),
                'blankBox' => (bool) $candidate?->is_blank_box,
            ];
        })->all();
    }
}
