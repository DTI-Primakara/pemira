<?php

namespace App\Services;

use App\Models\Candidate;
use App\Models\Event;
use Illuminate\Support\Collection;

/**
 * The ballot in the shape the voting screen needs.
 *
 * Every field is named on purpose. Handing the browser raw model rows is what
 * broke the photos once uploads moved to S3: `candidates.image` holds a
 * storage key, not a URL, so the page rendered
 * <img src="paslon-images/….webp"> and the browser resolved that against
 * whatever address it happened to be on. Resolving the URL here, server-side,
 * is the only place that knows which disk the file actually lives on.
 */
class BallotPresenter
{
    /**
     * @param  Collection<int, Event>  $events
     * @return array<int, array<string, mixed>>
     */
    public function present(Collection $events): array
    {
        return $events->values()->map(fn (Event $event): array => [
            'id' => $event->id,
            'title' => $event->title,
            'type' => $event->type,
            'id_prodi' => $event->id_prodi,
            'candidates' => $event->candidates
                ->map(fn (Candidate $candidate): array => [
                    'id' => $candidate->id,
                    'number' => $candidate->number,
                    'name_candidates' => $candidate->name_candidates,
                    'position' => $candidate->position,
                    'is_blank_box' => (bool) $candidate->is_blank_box,
                    'vision' => $candidate->vision,
                    'mission' => $candidate->mission,
                    'image_url' => $candidate->imageUrl(),
                ])
                ->values()
                ->all(),
        ])->all();
    }
}
