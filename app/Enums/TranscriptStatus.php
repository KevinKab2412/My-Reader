<?php

namespace App\Enums;

enum TranscriptStatus: string
{
    case Available = 'available';
    case Unavailable = 'unavailable';
    case Pasted = 'pasted';
}
