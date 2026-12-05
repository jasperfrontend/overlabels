<?php

namespace App\Http\Controllers\Ducks;

use App\Http\Controllers\Controller;
use App\Services\Ducks\DuckSheens;
use App\Services\Ducks\MintedDucks;
use Illuminate\View\View;

/**
 * A minted duck's public card, `/ducks/minted/<n>` (Part D, E5). View only.
 *
 * Unknown, blocked and retired numbers all answer the same bare 404
 * (MintedDucks::find), so the page never tells which a number is.
 */
class MintedDuckController extends Controller
{
    public function show(string $number): View
    {
        $design = MintedDucks::find((int) $number);
        abort_if($design === null, 404);

        return view('ducks.minted', [
            'card' => [
                'number' => $design->number,
                'design' => $design->design,
                'designedBy' => $design->user->name ?? '',
                'mintedAt' => $design->minted_at?->toIso8601String(),
                'sheen' => DuckSheens::worn($design),
            ],
            'designerUrl' => route('ducks.designer'),
        ]);
    }
}
