<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use LogicException;

/**
 * One saved duck design (Duck Designer): colours and switches only, validated
 * by App\Services\Ducks\DuckDesignRules before it is ever created.
 *
 * Immutable. Editing a design saves a new row; updating one throws. A pond
 * caches a design forever by `public_id`, and a duck already swimming keeps
 * the looks it joined with.
 *
 * @property int $id
 * @property string $public_id
 * @property int $user_id
 * @property array<string, mixed> $design
 */
class DuckDesign extends Model
{
    use HasFactory;

    public const UPDATED_AT = null;

    /** Length of `public_id`: 36^10 is far beyond any guessing. */
    public const PUBLIC_ID_LENGTH = 10;

    protected $fillable = ['user_id', 'design'];

    protected function casts(): array
    {
        return [
            'design' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (DuckDesign $design) {
            do {
                $id = Str::lower(Str::random(self::PUBLIC_ID_LENGTH));
            } while (self::where('public_id', $id)->exists());
            $design->public_id = $id;
        });

        static::updating(function () {
            throw new LogicException('A duck design is immutable: save a new one instead.');
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
