<?php

namespace App\Enums;

/**
 * What to do with a feed's items in the library.
 */
enum FeedItemAction: string
{
    case Archive = 'archive';
    case Delete = 'delete';

    public function pastTense(): string
    {
        return match ($this) {
            self::Archive => 'Archived',
            self::Delete => 'Deleted',
        };
    }
}
