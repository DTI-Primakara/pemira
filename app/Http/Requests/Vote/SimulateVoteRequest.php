<?php

namespace App\Http\Requests\Vote;

use App\Models\Event;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * A rehearsal of someone else's ballot, validated by the live rules.
 *
 * Nothing is relaxed here: the same duplicate, cross-prodi, partial-ballot and
 * wrong-candidate checks run, so a ballot the simulation accepts is one the
 * real endpoint would accept too.
 */
class SimulateVoteRequest extends SubmitVoteRequest
{
    public function authorize(): bool
    {
        return (bool) Auth::user()?->isAdmin();
    }

    protected function voter(): User
    {
        $voter = $this->route('voter');

        return $voter instanceof User ? $voter : User::findOrFail($voter);
    }

    /**
     * A rehearsal is usually run before the roll is final, so it validates
     * against the ballot the student's study programme decides rather than
     * against their enrolment. Enrolment is not ignored, only reported: the
     * simulation page says plainly whether this student could reach the real
     * thing.
     *
     * @return Collection<int, Event>
     */
    protected function ballotShape(): Collection
    {
        return Event::query()->servedTo($this->voter()->prodiCode())->get()->keyBy('id');
    }
}
