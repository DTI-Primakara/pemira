<?php

namespace App\Http\Controllers;

use App\Http\Requests\Vote\SubmitVoteRequest;
use App\Models\Period;
use App\Services\BallotBox;
use App\Services\BallotPresenter;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class VoteController extends Controller
{
    public function getCandidates(BallotPresenter $presenter)
    {
        return Inertia::render('Voting', [
            'events' => $presenter->present(Auth::user()->eligibleEvents()),
        ]);
    }

    /**
     * The ballot is written by BallotBox, which the admin's simulation also
     * calls — with the rollback switch thrown — so a rehearsal exercises this
     * exact code instead of a copy of it that can drift.
     */
    public function submitVote(SubmitVoteRequest $request, BallotBox $ballotBox)
    {
        // CheckVoterStatus has already established there is an open period.
        $cast = $ballotBox->cast(Auth::user(), Period::active(), $request->validated('votes'));

        if (! $cast->accepted) {
            return back()->withErrors(['votes' => 'Hak suara Anda sudah digunakan.']);
        }

        return redirect()->route('dashboard')->with('success', 'Suara berhasil dikirim.');
    }
}
