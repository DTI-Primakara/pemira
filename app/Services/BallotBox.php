<?php

namespace App\Services;

use App\Models\Config;
use App\Models\Period;
use App\Models\User;
use App\Models\UserVote;
use App\Models\Vote;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The one place a ballot is written.
 *
 * The admin's simulation runs through this same method with $dryRun set, so a
 * rehearsal proves the real insert works instead of approximating it: the rows
 * are built, inserted and the ballot flipped exactly as in a live submission,
 * and only then is the transaction rolled back. Nothing a rehearsal touches
 * outlives the request.
 */
class BallotBox
{
    /**
     * @param  array<int, array{event_id: mixed, candidate_id: mixed}>  $votes
     */
    public function cast(User $voter, Period $period, array $votes, bool $dryRun = false): BallotCast
    {
        DB::beginTransaction();

        try {
            // Serialise concurrent submissions from the same voter so a double
            // submit cannot slip past the status check.
            $ballot = UserVote::query()
                ->where('user_id', $voter->id)
                ->where('period_id', $period->id)
                ->lockForUpdate()
                ->first();

            if (! $ballot && $dryRun) {
                // A rehearsal must not depend on the student having opened
                // their dashboard yet, which is what creates the row in the
                // live flow. This one dies with the transaction.
                $ballot = UserVote::create([
                    'user_id' => $voter->id,
                    'period_id' => $period->id,
                    'status' => UserVote::STATUS_NOT_VOTED,
                ]);
            }

            if (! $ballot || $ballot->status !== UserVote::STATUS_NOT_VOTED) {
                DB::rollBack();

                return BallotCast::rejected($ballot?->status);
            }

            // Timestamps are coarsened to the hour: precise timestamps would
            // let anyone reading the tally group a single voter's choices
            // together.
            $castAt = Config::now()->startOfHour();

            $rows = collect($votes)
                ->map(fn (array $vote) => [
                    'event_id' => (int) $vote['event_id'],
                    'candidate_id' => (int) $vote['candidate_id'],
                    'voted_at' => $castAt,
                    'created_at' => $castAt,
                    'updated_at' => $castAt,
                ])
                ->all();

            Vote::insert($rows);

            $ballot->update(['status' => UserVote::STATUS_VOTED]);
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }

        $dryRun ? DB::rollBack() : DB::commit();

        return BallotCast::accepted($rows);
    }
}
