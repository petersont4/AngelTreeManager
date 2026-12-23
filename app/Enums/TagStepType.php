<?php

namespace App\Enums;

/** What can happen to a tag after it was printed. To add a step, add a case here. */
enum TagStepType: string
{
    /** The gift came back complete. */
    case Received = 'received';

    /** The tag came back, but has to be printed and sent out again. */
    case NeedsReprint = 'needs_reprint';
}
