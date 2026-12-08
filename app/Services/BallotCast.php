<?php

namespace App\Services;

use App\Models\UserVote;

/**
 * What came of handing a ballot to the box: whether it was taken, the rows it
 * turned into, and the ballot status that decided the outcome.
 */
final class BallotCast
{
    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function __construct(
        public readonly bool $accepted,
        public readonly array $rows,
        public readonly ?string $ballotStatus,
    ) {}

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    public static function accepted(array $rows): self
    {
        return new self(true, $rows, UserVote::STATUS_VOTED);
    }

    public static function rejected(?string $ballotStatus): self
    {
        return new self(false, [], $ballotStatus);
    }

    /** Why a live submission would have been turned away. */
    public function rejection(): ?string
    {
        if ($this->accepted) {
            return null;
        }

        return match ($this->ballotStatus) {
            UserVote::STATUS_VOTED => 'Hak suara sudah digunakan.',
            UserVote::STATUS_PASSED => 'Hak suara ditandai tidak digunakan (passed).',
            null => 'Mahasiswa ini belum memegang surat suara di periode aktif.',
            default => 'Surat suara berstatus "'.$this->ballotStatus.'".',
        };
    }
}
