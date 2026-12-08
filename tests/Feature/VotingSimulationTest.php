<?php

use App\Filament\Pages\VotingSimulation;
use App\Models\Candidate;
use App\Models\Config;
use App\Models\Event;
use App\Models\Period;
use App\Models\Prodi;
use App\Models\User;
use App\Models\UserVote;
use App\Models\Vote;
use Livewire\Livewire;

/**
 * A university-wide election plus the student's own programme election, and a
 * third belonging to somebody else's programme.
 */
function simulationScenario(string $prodiCode = '0101'): array
{
    Prodi::factory()->create(['id_prodi' => $prodiCode, 'name' => 'Sistem Informasi']);
    Prodi::factory()->create(['id_prodi' => '0202', 'name' => 'Bisnis Digital']);

    $bem = Event::factory()->universityWide()->create(['title' => 'Presiden Mahasiswa']);
    $ownHima = Event::factory()->forProdi($prodiCode)->create(['title' => 'HIMA SI']);
    $otherHima = Event::factory()->forProdi('0202')->create(['title' => 'HIMA BD']);

    $candidates = [
        'bem' => Candidate::factory()->count(2)->create(['event_id' => $bem->id]),
        'own' => Candidate::factory()->count(2)->create(['event_id' => $ownHima->id]),
        'other' => Candidate::factory()->count(2)->create(['event_id' => $otherHima->id]),
    ];

    Period::active()->update([
        'starts_at' => Config::now()->subDay(),
        'ends_at' => Config::now()->addDay(),
    ]);

    return [
        'admin' => User::factory()->admin()->create(),
        'student' => User::factory()->inProdi($prodiCode)->create(),
        'bem' => $bem,
        'ownHima' => $ownHima,
        'otherHima' => $otherHima,
        'candidates' => $candidates,
    ];
}

function simulatedBallot(array $scenario): array
{
    return [
        ['event_id' => $scenario['bem']->id, 'candidate_id' => $scenario['candidates']['bem'][0]->id],
        ['event_id' => $scenario['ownHima']->id, 'candidate_id' => $scenario['candidates']['own'][0]->id],
    ];
}

it('shows an admin the ballot the chosen student would be served', function () {
    $scenario = simulationScenario();

    $this->actingAs($scenario['admin'])
        ->get(route('simulation.voting', $scenario['student']))
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->component('Voting')
            ->where('simulation.voter.nim', $scenario['student']->nim)
            ->has('events', 2)
            ->where('events.0.title', 'Presiden Mahasiswa')
            ->where('events.1.title', 'HIMA SI'));
});

it('accepts a simulated ballot and stores absolutely nothing', function () {
    $scenario = simulationScenario();

    $this->actingAs($scenario['admin'])
        ->post(route('simulation.submit', $scenario['student']), ['votes' => simulatedBallot($scenario)])
        ->assertRedirect(route('simulation.result', $scenario['student']));

    // The whole promise of the feature.
    expect(Vote::count())->toBe(0)
        ->and(UserVote::count())->toBe(0)
        ->and($scenario['student']->fresh()->userVote)->toBeNull();
});

it('reports the simulated ballot as accepted, with the counts to prove it', function () {
    $scenario = simulationScenario();

    $this->actingAs($scenario['admin'])
        ->post(route('simulation.submit', $scenario['student']), ['votes' => simulatedBallot($scenario)]);

    $this->actingAs($scenario['admin'])
        ->get(route('simulation.result', $scenario['student']))
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->component('SimulationResult')
            ->where('result.accepted', true)
            ->where('result.proof.votesBefore', 0)
            ->where('result.proof.votesAfter', 0)
            ->where('result.proof.statusAfter', 'belum ada surat suara')
            ->has('result.choices', 2)
            ->where('result.choices.0.event', 'Presiden Mahasiswa'));
});

it('leaves an existing ballot and an existing tally untouched', function () {
    $scenario = simulationScenario();
    $student = $scenario['student'];

    // Somebody else already voted, and the student holds an unused ballot.
    Vote::insert([[
        'event_id' => $scenario['bem']->id,
        'candidate_id' => $scenario['candidates']['bem'][1]->id,
        'voted_at' => Config::now(),
        'created_at' => Config::now(),
        'updated_at' => Config::now(),
    ]]);
    UserVote::create(['user_id' => $student->id, 'status' => UserVote::STATUS_NOT_VOTED]);

    $this->actingAs($scenario['admin'])
        ->post(route('simulation.submit', $student), ['votes' => simulatedBallot($scenario)]);

    expect(Vote::count())->toBe(1)
        ->and($student->fresh()->userVote->status)->toBe(UserVote::STATUS_NOT_VOTED);
});

it('applies the live ballot rules to a simulation', function () {
    $scenario = simulationScenario();

    // A partial ballot: the programme election is missing.
    $this->actingAs($scenario['admin'])
        ->post(route('simulation.submit', $scenario['student']), [
            'votes' => [['event_id' => $scenario['bem']->id, 'candidate_id' => $scenario['candidates']['bem'][0]->id]],
        ])
        ->assertSessionHasErrors('votes');

    // Another programme's election is not this student's to vote in.
    $this->actingAs($scenario['admin'])
        ->post(route('simulation.submit', $scenario['student']), [
            'votes' => [
                ...simulatedBallot($scenario),
                ['event_id' => $scenario['otherHima']->id, 'candidate_id' => $scenario['candidates']['other'][0]->id],
            ],
        ])
        ->assertSessionHasErrors('votes');

    expect(Vote::count())->toBe(0);
});

it('still rehearses a student who is not on the roll yet', function () {
    $scenario = simulationScenario();
    $student = User::factory()->inProdi('0101')->notEnrolled()->create();

    $this->actingAs($scenario['admin'])
        ->get(route('simulation.voting', $student))
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->has('events', 2)
            ->has('simulation.blockedBy', 1));

    $this->actingAs($scenario['admin'])
        ->post(route('simulation.submit', $student), ['votes' => simulatedBallot($scenario)])
        ->assertRedirect(route('simulation.result', $student));

    expect(Vote::count())->toBe(0);
});

it('tells the admin when the student has already voted for real', function () {
    $scenario = simulationScenario();
    UserVote::create(['user_id' => $scenario['student']->id, 'status' => UserVote::STATUS_VOTED]);

    $this->actingAs($scenario['admin'])
        ->post(route('simulation.submit', $scenario['student']), ['votes' => simulatedBallot($scenario)]);

    $this->actingAs($scenario['admin'])
        ->get(route('simulation.result', $scenario['student']))
        ->assertInertia(fn ($page) => $page
            ->where('result.accepted', false)
            ->where('result.rejection', 'Hak suara sudah digunakan.'));

    expect(Vote::count())->toBe(0);
});

it('keeps the simulation away from anyone who is not an admin', function () {
    $scenario = simulationScenario();
    $student = $scenario['student'];

    $this->actingAs($student)->get(route('simulation.voting', $student))->assertForbidden();
    $this->actingAs($student)->post(route('simulation.submit', $student), ['votes' => simulatedBallot($scenario)])->assertForbidden();

    expect(Vote::count())->toBe(0);
});

it('sends a signed out visitor home instead of into a simulation', function () {
    $scenario = simulationScenario();

    $this->get(route('simulation.voting', $scenario['student']))->assertRedirect(route('home'));
});

it('reports the gates a student passes and fails on the admin page', function () {
    $scenario = simulationScenario();

    Livewire::actingAs($scenario['admin'])
        ->test(VotingSimulation::class)
        ->set('data.nim', $scenario['student']->nim)
        ->call('check')
        ->assertSet('report.can_vote', true)
        ->assertSee('Presiden Mahasiswa')
        ->assertSee('HIMA SI')
        // The other programme's election is running but will not be shown.
        ->assertSee('HIMA BD');
});

it('names the blocker when the student cannot vote', function () {
    simulationScenario();
    $admin = User::factory()->admin()->create();
    $student = User::factory()->inProdi('0101')->notEnrolled()->create();

    Livewire::actingAs($admin)
        ->test(VotingSimulation::class)
        ->set('data.nim', $student->nim)
        ->call('check')
        ->assertSet('report.can_vote', false)
        ->assertSet('report.blocked_by', 'Terdaftar sebagai pemilih periode ini');
});

it('warns about an election whose candidates have no photo', function () {
    $scenario = simulationScenario();
    Candidate::query()->where('event_id', $scenario['bem']->id)->update(['image' => null, 'showcase_image' => null]);

    Livewire::actingAs($scenario['admin'])
        ->test(VotingSimulation::class)
        ->set('data.nim', $scenario['student']->nim)
        ->call('check')
        ->assertSee('Kandidat tanpa foto');
});

it('says so plainly when no account carries the typed student number', function () {
    $scenario = simulationScenario();

    Livewire::actingAs($scenario['admin'])
        ->test(VotingSimulation::class)
        ->set('data.nim', '000000000')
        ->call('check')
        ->assertSet('report', null)
        ->assertNotified();
});
