<?php

namespace App\Enums;

/**
 * How one note relates to another. Up, next and same place a note in a line of thought; the rest
 * are connections, which always carry a reason.
 */
enum NoteRelation: string
{
    case Up = 'up';
    case Next = 'next';
    case Same = 'same';
    case Supports = 'supports';
    case Challenges = 'challenges';
    case Qualifies = 'qualifies';
    case Extends = 'extends';
    case Parallels = 'parallels';

    public function isConnection(): bool
    {
        return ! in_array($this, [self::Up, self::Next, self::Same], true);
    }
}
