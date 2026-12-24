<?php

namespace App\Enums;

/** What can happen to a tag after it was printed. To add a step, add a case here. */
enum TagStepType: string
{
    /** The gift came back complete. */
    case Received = 'received';

    /** The tag came back, but has to be printed and sent out again. */
    case NeedsReprint = 'needs_reprint';

    /** Staff asked for a reprint of a tag that did not come back, such as a lost one. */
    case ReprintRequested = 'reprint_requested';

    /** No donor took this copy: it was left over when the location was finished. */
    case NotTaken = 'not_taken';

    /**
     * The steps that put a tag on the pile to print again.
     *
     * @return list<self>
     */
    public static function reprints(): array
    {
        return [self::NeedsReprint, self::ReprintRequested];
    }
}
