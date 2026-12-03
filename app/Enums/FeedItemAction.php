<?php

namespace App\Enums;

/**
 * What to do with a feed's unprocessed items.
 */
enum FeedItemAction: string
{
    case Keep = 'keep';
    case Archive = 'archive';
    case Delete = 'delete';

    /**
     * Where the items go, or null when they are deleted.
     */
    public function destination(): ?ItemLocation
    {
        return match ($this) {
            self::Keep => ItemLocation::Later,
            self::Archive => ItemLocation::Archive,
            self::Delete => null,
        };
    }

    public function pastTense(): string
    {
        return match ($this) {
            self::Keep => 'Moved to Later:',
            self::Archive => 'Archived',
            self::Delete => 'Deleted',
        };
    }
}
