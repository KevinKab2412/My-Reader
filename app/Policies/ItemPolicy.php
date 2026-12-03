<?php

namespace App\Policies;

use App\Models\Item;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ItemPolicy
{
    public function view(User $user, Item $item): Response
    {
        return $this->owns($user, $item);
    }

    public function update(User $user, Item $item): Response
    {
        return $this->owns($user, $item);
    }

    public function delete(User $user, Item $item): Response
    {
        return $this->owns($user, $item);
    }

    private function owns(User $user, Item $item): Response
    {
        return $item->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }
}
