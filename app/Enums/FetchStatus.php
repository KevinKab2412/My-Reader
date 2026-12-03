<?php

namespace App\Enums;

enum FetchStatus: string
{
    case Pending = 'pending';
    case Ready = 'ready';
    case Failed = 'failed';
}
