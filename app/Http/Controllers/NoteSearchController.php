<?php

namespace App\Http\Controllers;

use App\Enums\NoteType;
use App\Models\Item;
use App\Models\Note;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Finds notes, sources and captures by the words in them, for the switcher and the Connect dialog.
 */
class NoteSearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:200'],
            'only' => ['nullable', 'in:notes'],
            'except' => ['nullable', 'integer'],
        ]);

        $query = trim((string) ($validated['q'] ?? ''));
        $user = $request->user();

        $notes = $user->notes()
            ->where('type', NoteType::Note)
            ->when($validated['except'] ?? null, fn (Builder $builder, int $except) => $builder->whereKeyNot($except))
            ->when($query !== '', fn (Builder $builder) => $this->matching($builder, ['title', 'body'], $query))
            ->latest('updated_at')
            ->limit(8)
            ->get()
            ->map(fn (Note $note): array => [
                'kind' => 'note',
                'id' => $note->id,
                'title' => $note->title ?? 'Untitled draft',
                'snippet' => Str::limit($note->ideaText(), 90),
            ]);

        if (($validated['only'] ?? null) === 'notes' || $query === '') {
            return response()->json(['results' => $notes->values()]);
        }

        $sources = $user->items()
            ->where(fn (Builder $builder) => $this->matching($builder, ['title', 'url'], $query))
            ->latest()
            ->limit(3)
            ->get()
            ->map(fn (Item $item): array => [
                'kind' => 'source',
                'id' => $item->id,
                'title' => $item->title ?? $item->url,
                'snippet' => null,
            ]);

        $captures = $user->notes()
            ->where('type', NoteType::Fleeting)
            ->where(fn (Builder $builder) => $this->matching($builder, ['body'], $query))
            ->latest()
            ->limit(3)
            ->get()
            ->map(fn (Note $note): array => [
                'kind' => 'fleeting',
                'id' => $note->id,
                'title' => Str::limit((string) $note->body, 90),
                'snippet' => null,
            ]);

        return response()->json(['results' => $notes->concat($sources)->concat($captures)->values()]);
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $builder
     * @param  list<string>  $columns
     * @return Builder<TModel>
     */
    private function matching(Builder $builder, array $columns, string $query): Builder
    {
        $pattern = '%'.addcslashes($query, '%_\\').'%';

        return $builder->where(function (Builder $where) use ($columns, $pattern): void {
            foreach ($columns as $column) {
                $where->orWhereLike($column, $pattern);
            }
        });
    }
}
