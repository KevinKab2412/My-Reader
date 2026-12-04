<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $project_id
 * @property int|null $note_id
 * @property int|null $item_id
 */
#[Fillable(['project_id', 'note_id', 'item_id'])]
class ProjectMaterial extends Model
{
    /** @return BelongsTo<Note, $this> */
    public function note(): BelongsTo
    {
        return $this->belongsTo(Note::class);
    }

    /** @return BelongsTo<Item, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /** @return Builder<ProjectMaterial> */
    public static function forProject(Note $project): Builder
    {
        return self::query()->where('project_id', $project->id);
    }
}
