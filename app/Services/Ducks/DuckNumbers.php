<?php

namespace App\Services\Ducks;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Which duck numbers can still be minted (Part D, E1). A minted duck has a
 * number from 1 to a trillion that its creator picks; numbers are never
 * reused.
 *
 * A number is NOT available when it is:
 * - outside 1..MAX,
 * - on BLOCKED (hate codes, refused for everyone),
 * - RESERVED for another Twitch account (#1 and #2),
 * - ever minted (`minted_duck_numbers`: a minted duck that is gone has a
 *   retired number, and it stays retired),
 * - held by someone else's open, unexpired pending mint.
 *
 * The public check says available or not and nothing more: a blocked, a
 * reserved, a minted and a held number all read the same.
 */
final class DuckNumbers
{
    public const int MIN = 1;

    public const int MAX = 1_000_000_000_000;

    /**
     * Numbers no duck ever gets. Well-known hate codes (ADL's hate symbols
     * database: 14 words, 18, 23/16, 28, 4/19, 88, 109, 311, 13/52, 13/90,
     * 1488), 1312 by Overlabels' own call, and room for more: add a number
     * here and it is refused from then on. A duck already minted with one
     * keeps it; this list is checked at the pick and the mint only.
     *
     * @var list<int>
     */
    public const array BLOCKED = [14, 18, 28, 88, 109, 311, 419, 1312, 1352, 1390, 1488, 2316];

    /**
     * Numbers kept for one Twitch account each, by Twitch id so a rename
     * changes nothing: #1 is JasperDiscovers', #2 is TicanUK's. Anyone else
     * is told the number is not available.
     *
     * @var array<int, string>
     */
    public const array RESERVED = [
        1 => '73327367',
        2 => '86998768',
    ];

    public static function isBlocked(int $number): bool
    {
        return in_array($number, self::BLOCKED, true);
    }

    /** Whether this viewer (or a guest, when null) could hold or mint the number now. */
    public static function availableFor(int $number, ?User $viewer = null): bool
    {
        if ($number < self::MIN || $number > self::MAX || self::isBlocked($number)) {
            return false;
        }

        if (isset(self::RESERVED[$number]) && ($viewer === null || (string) $viewer->twitch_id !== self::RESERVED[$number])) {
            return false;
        }

        if (DB::table('minted_duck_numbers')->where('number', $number)->exists()
            || DB::table('duck_designs')->where('number', $number)->exists()) {
            return false;
        }

        return ! DB::table('pending_mints')
            ->where('number', $number)
            ->whereNull('closed_at')
            ->where('expires_at', '>', now())
            ->when($viewer !== null, fn ($query) => $query->where('user_id', '!=', $viewer->id))
            ->exists();
    }

    /** A free number drawn at random from the whole range: the fallback once the picks are used up. */
    public static function randomFor(User $viewer): int
    {
        for ($try = 0; $try < 100; $try++) {
            $number = random_int(self::MIN, self::MAX);

            if (! isset(self::RESERVED[$number]) && self::availableFor($number, $viewer)) {
                return $number;
            }
        }

        // A trillion numbers: reaching this means something else is wrong.
        throw new RuntimeException('No free duck number found.');
    }
}
