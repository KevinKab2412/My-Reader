<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $project_id
 * @property int|null $capture_id
 * @property string $body
 * @property int $position
 * @property Carbon|null $completed_at
 */
#[Fillable(['project_id', 'body', 'completed_at', 'position', 'capture_id'])]
class ProjectAction extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['completed_at' => 'datetime'];
    }

    /** @return BelongsTo<Note, $this> */
    public function capture(): BelongsTo
    {
        return $this->belongsTo(Note::class, 'capture_id');
    }

    /** @return Builder<ProjectAction> */
    public static function forProject(Note $project): Builder
    {
        return self::query()->where('project_id', $project->id);
    }

    /**
     * Append to a project whose row is locked for checklist changes.
     */
    public static function addToChecklist(Note $project, string $body, ?Note $capture = null): self
    {
        return self::query()->create([
            'project_id' => $project->id,
            'body' => $body,
            'position' => (int) self::forProject($project)->max('position') + 1,
            'capture_id' => $capture?->id,
        ]);
    }
}
