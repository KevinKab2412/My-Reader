<?php

namespace App\Policies;

use App\Models\IndexEntry;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class IndexEntryPolicy
{
    public function delete(User $user, IndexEntry $entry): Response
    {
        return $entry->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }
}
