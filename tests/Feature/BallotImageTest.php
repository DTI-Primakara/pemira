<?php

use App\Models\Candidate;
use App\Models\Config;
use App\Models\Event;
use App\Models\Period;
use App\Models\Prodi;
use App\Models\User;
use App\Models\UserVote;

/**
 * The ballot used to hand the browser the raw `candidates.image` column. That
 * column holds a storage key, not a URL, so once photos moved to S3 the live
 * ballot rendered <img src="paslon-images/....webp"> and the browser resolved
 * it against the page address — no photos on voting day.
 */
function ballotWithPhoto(string $stored): array
{
    Prodi::factory()->create(['id_prodi' => '0101']);

    $event = Event::factory()->universityWide()->create(['title' => 'Presiden Mahasiswa']);
    $candidate = Candidate::factory()->create(['event_id' => $event->id, 'image' => $stored]);

    $voter = User::factory()->inProdi('0101')->create();
    UserVote::create(['user_id' => $voter->id, 'status' => UserVote::STATUS_NOT_VOTED]);

    Period::active()->update([
        'starts_at' => Config::now()->subDay(),
        'ends_at' => Config::now()->addDay(),
    ]);

    return compact('event', 'candidate', 'voter');
}

it('serves the ballot a usable photo URL, never a bare storage key', function () {
    $scenario = ballotWithPhoto('paslon-images/01M8PE7HZ2ZTQ47Y6QGSPCE2FR.webp');

    $this->actingAs($scenario['voter'])
        ->get(route('voting'))
        ->assertSuccessful()
        ->assertInertia(function ($page) {
            $url = $page->toArray()['props']['events'][0]['candidates'][0]['image_url'];

            // Must stand on its own. A bare "paslon-images/x.webp" gets
            // resolved against the current page, which is the bug.
            expect($url)->toMatch('#^(https?://|/)#')
                ->and($url)->toContain('paslon-images/01M8PE7HZ2ZTQ47Y6QGSPCE2FR.webp');
        });
});

it('serves the same usable URL to an admin rehearsing the ballot', function () {
    $scenario = ballotWithPhoto('paslon-images/01M8PE7HZ2ZTQ47Y6QGSPCE2FR.webp');

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('simulation.voting', $scenario['voter']))
        ->assertSuccessful()
        ->assertInertia(function ($page) {
            $url = $page->toArray()['props']['events'][0]['candidates'][0]['image_url'];

            expect($url)->toMatch('#^(https?://|/)#');
        });
});

it('passes an absolute URL through untouched', function () {
    $scenario = ballotWithPhoto('https://cdn.example.test/paslon/satu.webp');

    $this->actingAs($scenario['voter'])
        ->get(route('voting'))
        ->assertInertia(fn ($page) => expect(
            $page->toArray()['props']['events'][0]['candidates'][0]['image_url']
        )->toBe('https://cdn.example.test/paslon/satu.webp'));
});

it('sends null rather than a broken path when a candidate has no photo', function () {
    $scenario = ballotWithPhoto('');

    $this->actingAs($scenario['voter'])
        ->get(route('voting'))
        ->assertInertia(fn ($page) => expect(
            $page->toArray()['props']['events'][0]['candidates'][0]['image_url']
        )->toBeNull());
});

it('never leaks the raw storage column to the browser', function () {
    $scenario = ballotWithPhoto('paslon-images/01M8PE7HZ2ZTQ47Y6QGSPCE2FR.webp');

    $this->actingAs($scenario['voter'])
        ->get(route('voting'))
        ->assertInertia(fn ($page) => expect(
            $page->toArray()['props']['events'][0]['candidates'][0]
        )->not->toHaveKey('image'));
});

it('builds the photo URL from the disk the photos actually live on', function () {
    // The shape production runs: uploads go to the default disk, which is S3
    // there, so the ballot has to ask that disk rather than echo the column.
    config()->set('filesystems.disks.public.url', 'https://cdn.pemira.test/files');

    $scenario = ballotWithPhoto('paslon-images/01M8PE7HZ2ZTQ47Y6QGSPCE2FR.webp');

    $this->actingAs($scenario['voter'])
        ->get(route('voting'))
        ->assertInertia(fn ($page) => expect(
            $page->toArray()['props']['events'][0]['candidates'][0]['image_url']
        )->toBe('https://cdn.pemira.test/files/paslon-images/01M8PE7HZ2ZTQ47Y6QGSPCE2FR.webp'));
});
