<?php

namespace App\Support;

/**
 * What became of the tags sent to one location, or of all of them together.
 *
 * Until the leftover tags are collected, a tag that someone took looks the same as one that is
 * still hanging there. Such tags are "unknown".
 */
readonly class TagCounts
{
    public function __construct(
        public int $returned = 0,
        public int $neverReturned = 0,
        public int $notTaken = 0,
        public int $unknown = 0,
    ) {}

    /** The counts of a location. It is finished once its leftover tags are scanned. */
    public static function forLocation(int $sent, int $returned, int $notTaken, bool $isFinished): self
    {
        $others = $sent - $returned - $notTaken;

        return new self($returned, $isFinished ? $others : 0, $notTaken, $isFinished ? 0 : $others);
    }

    /** @param  iterable<self>  $counts */
    public static function sum(iterable $counts): self
    {
        $counts = collect($counts);

        return new self(
            $counts->sum('returned'),
            $counts->sum('neverReturned'),
            $counts->sum('notTaken'),
            $counts->sum('unknown'),
        );
    }

    public function sent(): int
    {
        return $this->returned + $this->unreturned();
    }

    public function unreturned(): int
    {
        return $this->neverReturned + $this->notTaken + $this->unknown;
    }

    /** @return int|null Null while it is not known. */
    public function taken(): ?int
    {
        return $this->unknown > 0 ? null : $this->returned + $this->neverReturned;
    }
}
