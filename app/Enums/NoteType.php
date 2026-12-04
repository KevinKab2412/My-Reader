<?php

namespace App\Enums;

/**
 * The kinds of notes kept in the slip-box.
 */
enum NoteType: string
{
    case Fleeting = 'fleeting';
    case Literature = 'literature';
    case Atomic = 'atomic';
    case Project = 'project';
}
