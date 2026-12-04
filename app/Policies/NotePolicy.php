<?php

namespace App\Policies;

use App\Models\Note;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class NotePolicy
{
    public function view(User $user, Note $note): Response
    {
        return $this->owns($user, $note);
    }

    public function update(User $user, Note $note): Response
    {
        return $this->owns($user, $note);
    }

    public function delete(User $user, Note $note): Response
    {
        return $this->owns($user, $note);
    }

    private function owns(User $user, Note $note): Response
    {
        return $note->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }
}
