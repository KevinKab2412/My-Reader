<?php

namespace App\Enums;

/**
 * How a margin thread started: I sent a passage with ⌘↵, I asked a question, or the margin left
 * an unprompted nudge.
 */
enum ThreadKind: string
{
    case Question = 'question';
    case Ask = 'ask';
    case Nudge = 'nudge';
}
