<?php

namespace App\Policies;

use App\Models\Feed;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class FeedPolicy
{
    public function view(User $user, Feed $feed): Response
    {
        return $this->owns($user, $feed);
    }

    public function update(User $user, Feed $feed): Response
    {
        return $this->owns($user, $feed);
    }

    public function delete(User $user, Feed $feed): Response
    {
        return $this->owns($user, $feed);
    }

    private function owns(User $user, Feed $feed): Response
    {
        return $feed->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }
}
