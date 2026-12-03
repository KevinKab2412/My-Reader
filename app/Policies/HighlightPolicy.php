<?php

namespace App\Policies;

use App\Models\Highlight;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class HighlightPolicy
{
    public function update(User $user, Highlight $highlight): Response
    {
        return $this->owns($user, $highlight);
    }

    public function delete(User $user, Highlight $highlight): Response
    {
        return $this->owns($user, $highlight);
    }

    private function owns(User $user, Highlight $highlight): Response
    {
        return $highlight->item->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }
}
