<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One turn in a margin thread: mine ("user") or the margin's ("assistant").
 *
 * @property int $id
 * @property int $note_thread_id
 * @property string $role
 * @property string $content
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['role', 'content'])]
class NoteThreadMessage extends Model
{
    /**
     * @return BelongsTo<NoteThread, $this>
     */
    public function thread(): BelongsTo
    {
        return $this->belongsTo(NoteThread::class, 'note_thread_id');
    }
}
