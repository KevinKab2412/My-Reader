<?php

namespace App\Enums;

/**
 * Where an item lives: in the library stream, or put aside in the archive.
 */
enum ItemLocation: string
{
    case Library = 'library';
    case Archive = 'archive';
}
