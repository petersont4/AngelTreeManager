<?php

namespace App\Support;

/**
 * What became of the tags sent to one location, or of all of them together, split for a chart.
 *
 * Until the leftover tags are collected, a tag that someone took looks the same as one that is
 * still hanging there. Such tags are "unknown".
 */
readonly class TagResults
{
    public function __construct(
        public int $returned = 0,
        public int $neverReturned = 0,
        public int $notTaken = 0,
        public int $unknown = 0,
    ) {}

    /** The results of a location. It is finished once its leftover tags are scanned. */
    public static function forLocation(TagCounts $counts, bool $isFinished): self
    {
        $others = $counts->sent - $counts->returned - $counts->notTaken;

        return new self($counts->returned, $isFinished ? $others : 0, $counts->notTaken, $isFinished ? 0 : $others);
    }

    /** @param  iterable<self>  $results */
    public static function sum(iterable $results): self
    {
        $results = collect($results);

        return new self(
            $results->sum('returned'),
            $results->sum('neverReturned'),
            $results->sum('notTaken'),
            $results->sum('unknown'),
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
