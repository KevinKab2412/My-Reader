<?php

namespace App\Enums;

enum ItemLocation: string
{
    case Inbox = 'inbox';
    case Later = 'later';
    case Archive = 'archive';
    case Feed = 'feed';

    /**
     * Locations that make up the library (everything except unprocessed feed items).
     *
     * @return list<self>
     */
    public static function library(): array
    {
        return [self::Inbox, self::Later, self::Archive];
    }
}
