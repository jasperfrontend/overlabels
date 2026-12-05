<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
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
 * @property int|null $number
 * @property string|null $sheen a DuckSheens key, fixed at the mint
 * @property string|null $outline_color #rrggbb, fixed at the mint
 * @property Carbon|null $minted_at
 */
class DuckDesign extends Model
{
    use HasFactory;

    public const UPDATED_AT = null;

    /** Length of `public_id`: 23^10 (about 4 x 10^13) is far beyond any guessing. */
    public const PUBLIC_ID_LENGTH = 10;

    /**
     * What a new `public_id` is made of. It is shown to people in a share link
     * (/ducks?duck=<id>), so it must not spell anything: no vowels, and none
     * of the digits that read as one (0 1 3 4 5 7). Ids made before this
     * (Dec 2026) used a-z0-9 and keep working: a design never changes, and
     * ponds cache it by id.
     */
    public const PUBLIC_ID_ALPHABET = 'bcdfghjkmnpqrstvwxz2689';

    /**
     * Strings no new `public_id` may contain, anywhere. The alphabet already
     * rules out every word with a vowel; this catches consonant-only ones.
     * Some here cannot occur with the alphabet above and are listed anyway,
     * so the list still holds if the alphabet ever changes.
     */
    public const PUBLIC_ID_BLOCKLIST = [
        'fck', 'fgt', 'ngr', 'kkk', 'kkr', 'sht', 'cnt', 'dck', 'wtf',
        'lul', 'kut', 'hoe', '666', '667', '88',
    ];

    protected $fillable = ['user_id', 'design'];

    protected function casts(): array
    {
        return [
            'design' => 'array',
            'number' => 'integer',
            'minted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (DuckDesign $design) {
            do {
                $id = self::randomPublicId();
            } while (! self::isCleanPublicId($id) || self::where('public_id', $id)->exists());
            $design->public_id = $id;
        });

        // Immutable, except the mint itself: number, minted_at and what the
        // duck wears (sheen, outline_color), set once.
        static::updating(function (DuckDesign $design) {
            $minting = array_diff(array_keys($design->getDirty()), ['number', 'minted_at', 'sheen', 'outline_color']) === []
                && $design->getOriginal('number') === null;

            if (! $minting) {
                throw new LogicException('A duck design is immutable: save a new one instead.');
            }
        });
    }

    /**
     * The mint (Part D): the design gets its number for good, and the number
     * goes into the ledger of every number ever minted, which is what keeps
     * it retired after the duck is gone. Once only. The sheen and border
     * colour (Part D, E6) are fixed by the same write; null = the plain look.
     */
    public function markMinted(int $number, ?string $sheen = null, ?string $outlineColor = null): void
    {
        if ($this->number !== null) {
            throw new LogicException('This duck is already minted.');
        }

        DB::transaction(function () use ($number, $sheen, $outlineColor) {
            DB::table('minted_duck_numbers')->insert(['number' => $number, 'minted_at' => now()]);
            $this->forceFill(['number' => $number, 'minted_at' => now(), 'sheen' => $sheen, 'outline_color' => $outlineColor])->save();
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** A candidate id from PUBLIC_ID_ALPHABET; creating() still checks it is clean and free. */
    public static function randomPublicId(): string
    {
        $last = strlen(self::PUBLIC_ID_ALPHABET) - 1;
        $id = '';
        for ($i = 0; $i < self::PUBLIC_ID_LENGTH; $i++) {
            $id .= self::PUBLIC_ID_ALPHABET[random_int(0, $last)];
        }

        return $id;
    }

    /** False when the id contains anything on PUBLIC_ID_BLOCKLIST. */
    public static function isCleanPublicId(string $id): bool
    {
        foreach (self::PUBLIC_ID_BLOCKLIST as $word) {
            if (str_contains($id, $word)) {
                return false;
            }
        }

        return true;
    }
}
