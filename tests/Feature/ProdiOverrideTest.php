<?php

use App\Filament\Resources\Voters\Pages\EditVoter;
use App\Models\Candidate;
use App\Models\Config;
use App\Models\Event;
use App\Models\Period;
use App\Models\Prodi;
use App\Models\User;
use Livewire\Livewire;

/**
 * A student who transferred keeps the student number they were issued on day
 * one, so reading their programme out of it offers them the wrong HIMA ballot
 * for the rest of their degree.
 */
function transferScenario(): array
{
    Prodi::factory()->create(['id_prodi' => '0101', 'name' => 'Sistem Informasi']);
    Prodi::factory()->create(['id_prodi' => '0102', 'name' => 'Teknik Informatika']);

    $si = Event::factory()->forProdi('0101')->create(['title' => 'HIMA SI']);
    $if = Event::factory()->forProdi('0102')->create(['title' => 'HIMA IF']);

    Candidate::factory()->count(2)->create(['event_id' => $si->id]);
    Candidate::factory()->count(2)->create(['event_id' => $if->id]);

    // Student number says Informatika; the person now reads Sistem Informasi.
    Period::active()->update([
        'starts_at' => Config::now()->subDay(),
        'ends_at' => Config::now()->addDay(),
    ]);

    return ['si' => $si, 'if' => $if, 'student' => User::factory()->inProdi('0102')->create()];
}

it('offers the programme encoded in the student number when nothing else is known', function () {
    $scenario = transferScenario();

    expect($scenario['student']->prodiCode())->toBe('0102')
        ->and($scenario['student']->prodiSource())->toBe('nim')
        ->and($scenario['student']->eligibleEvents()->pluck('title')->all())->toBe(['HIMA IF']);
});

it('follows SISKA over the student number, which is how a transfer is picked up', function () {
    $scenario = transferScenario();
    $student = $scenario['student'];

    $student->forceFill(['prodi_id' => '0101'])->save();

    expect($student->fresh()->prodiCode())->toBe('0101')
        ->and($student->fresh()->prodiSource())->toBe('siska')
        ->and($student->fresh()->eligibleEvents()->pluck('title')->all())->toBe(['HIMA SI']);
});

it('lets an admin pin a programme that outranks both SISKA and the number', function () {
    $scenario = transferScenario();
    $student = $scenario['student'];

    $student->forceFill(['prodi_id' => '0102', 'prodi_override_id' => '0101'])->save();

    expect($student->fresh()->prodiCode())->toBe('0101')
        ->and($student->fresh()->prodiSource())->toBe('override')
        ->and($student->fresh()->eligibleEvents()->pluck('title')->all())->toBe(['HIMA SI']);
});

it('saves the override from the voter edit form', function () {
    $scenario = transferScenario();
    $student = $scenario['student'];

    Livewire::actingAs(User::factory()->admin()->create())
        ->test(EditVoter::class, ['record' => $student->getKey()])
        ->fillForm(['prodi_override_id' => '0101'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($student->fresh()->prodi_override_id)->toBe('0101')
        ->and($student->fresh()->eligibleEvents()->pluck('title')->all())->toBe(['HIMA SI']);
});

it('clears the override again so the voter falls back to SISKA', function () {
    $scenario = transferScenario();
    $student = $scenario['student'];
    $student->forceFill(['prodi_id' => '0102', 'prodi_override_id' => '0101'])->save();

    Livewire::actingAs(User::factory()->admin()->create())
        ->test(EditVoter::class, ['record' => $student->getKey()])
        ->fillForm(['prodi_override_id' => null])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($student->fresh()->prodi_override_id)->toBeNull()
        ->and($student->fresh()->prodiCode())->toBe('0102');
});

it('lets the voter actually cast the ballot their override gives them', function () {
    $scenario = transferScenario();
    $student = $scenario['student'];
    $student->forceFill(['prodi_override_id' => '0101'])->save();

    $this->actingAs($student->fresh())
        ->post(route('vote.submit'), ['votes' => [[
            'event_id' => $scenario['si']->id,
            'candidate_id' => $scenario['si']->candidates()->first()->id,
        ]]])
        ->assertRedirect(route('dashboard'));

    expect(App\Models\Vote::where('event_id', $scenario['si']->id)->count())->toBe(1);
});

it('still refuses the programme election the override moved them away from', function () {
    $scenario = transferScenario();
    $student = $scenario['student'];
    $student->forceFill(['prodi_override_id' => '0101'])->save();

    $this->actingAs($student->fresh())
        ->post(route('vote.submit'), ['votes' => [[
            'event_id' => $scenario['if']->id,
            'candidate_id' => $scenario['if']->candidates()->first()->id,
        ]]])
        ->assertSessionHasErrors('votes');

    expect(App\Models\Vote::count())->toBe(0);
});
