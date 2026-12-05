<?php

namespace App\Http\Controllers\Ducks;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Ducks\DuckNumbers;
use App\Services\Ducks\DuckSheens;
use App\Services\Ducks\PendingMints;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The website half of minting a duck (Part D, E1): the live number check,
 * picking a number, and "Mint it", which holds the number for an hour as a
 * pending mint. The mint itself, with Bits, happens in the extension.
 */
class DuckMintController extends Controller
{
    /** Available or not, nothing more: a blocked, reserved, minted or held number all read the same. */
    public function check(Request $request, string $number): JsonResponse
    {
        return response()->json([
            'available' => DuckNumbers::availableFor((int) $number, $request->user()),
        ]);
    }

    public function pick(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'number' => ['required', 'integer', 'min:'.DuckNumbers::MIN, 'max:'.DuckNumbers::MAX],
        ]);

        /** @var User $user */
        $user = $request->user();
        PendingMints::pick($user, (int) $data['number']);

        return back();
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $design = $user->duckDesigns()->where('public_id', (string) $request->input('id'))->firstOrFail();
        $data = $request->validate([
            'sheen' => ['nullable', 'string', 'max:32'],
            'outline_color' => ['nullable', 'string', 'regex:'.DuckSheens::COLOR_PATTERN.'i'],
        ]);

        // PendingMints checks the sheen against the viewer's closet.
        PendingMints::open($user, $design, $data['sheen'] ?? null, $data['outline_color'] ?? null);

        return back();
    }
}
