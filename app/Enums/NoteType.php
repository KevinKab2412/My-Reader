<?php

namespace App\Enums;

/**
 * The stages a note passes through: a quick capture, then a note in my own words.
 */
enum NoteType: string
{
    case Fleeting = 'fleeting';
    case Note = 'note';
}
