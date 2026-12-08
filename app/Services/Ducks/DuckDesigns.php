<?php

namespace App\Services\Ducks;

use App\Models\DuckDesign;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * A viewer's saved ducks: save, delete, and "use this duck". The one place
 * these rules live, for both doors: the Duck Designer on /ducks
 * (DuckDesignController) and the Overlabels extension panel
 * (ExtensionController, XP2 in docs/private/duck-extension-panel-milestones.md).
 *
 * Designs are immutable rows: there is no "update", only save a new one.
 */
final class DuckDesigns
{
    public const MAX_SAVED = 10;

    /**
     * The viewer's saved ducks, newest first.
     *
     * @return list<array{id: string, design: array<string, mixed>, active: bool, number: ?int, saved_at: ?string}>
     */
    public static function saved(User $user): array
    {
        return $user->duckDesigns()->latest('id')->get()->map(fn (DuckDesign $d) => [
            'id' => $d->public_id,
            'design' => $d->design,
            'active' => $d->id === $user->active_duck_design_id,
            'number' => $d->number,
            'saved_at' => $d->created_at?->toIso8601String(),
        ])->values()->all();
    }

    /** Save a new design. Saving never makes it the swimming duck. */
    public static function save(User $user, mixed $design): DuckDesign
    {
        if (! is_array($design) || ($problems = DuckDesignRules::problems($design)) !== []) {
            throw ValidationException::withMessages(['design' => $problems ?? ['That is not a duck design.']]);
        }

        if ($user->duckDesigns()->count() >= self::MAX_SAVED) {
            throw ValidationException::withMessages([
                'design' => ['You have '.self::MAX_SAVED.' saved ducks, which is the most there is room for. Delete one to save another.'],
            ]);
        }

        $saved = $user->duckDesigns()->create(['design' => $design]);
        $user->touch();

        return $saved;
    }

    /** Delete one of the viewer's own designs; anyone else's is a 404. */
    public static function delete(User $user, string $publicId): void
    {
        $user->duckDesigns()->where('public_id', $publicId)->firstOrFail()->delete();
    }

    /** "Use this duck": make one of the viewer's own designs the one that swims, or none (null). */
    public static function activate(User $user, ?string $publicId): void
    {
        $design = $publicId === null ? null : $user->duckDesigns()->where('public_id', $publicId)->firstOrFail();
        if ($design !== null && $design->number === null && MintedDucks::required()) {
            throw ValidationException::withMessages(['id' => 'Only a minted duck swims. Mint this one first.']);
        }
        $user->forceFill(['active_duck_design_id' => $design?->id])->save();
    }
}
