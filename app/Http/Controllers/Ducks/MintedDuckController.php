<?php

namespace App\Http\Controllers\Ducks;

use App\Http\Controllers\Controller;
use App\Services\Ducks\DuckSheens;
use App\Services\Ducks\MintedDucks;
use App\Services\OgImageService;
use Illuminate\View\View;

/**
 * A minted duck's public card, `/ducks/minted/<n>` (Part D, E5). View only.
 *
 * Unknown, blocked and retired numbers all answer the same bare 404
 * (MintedDucks::find), so the page never tells which a number is.
 */
class MintedDuckController extends Controller
{
    public function show(string $number, OgImageService $og): View
    {
        $design = MintedDucks::find((int) $number);
        abort_if($design === null, 404);

        $designedBy = $design->user->name ?? '';
        $sheen = DuckSheens::worn($design);

        return view('ducks.minted', [
            'card' => [
                'number' => $design->number,
                'design' => $design->design,
                'designedBy' => $designedBy,
                'mintedAt' => $design->minted_at?->toIso8601String(),
                'sheen' => $sheen,
            ],
            'designerUrl' => route('ducks.designer'),
            // The share picture: rendered once per duck (and per name change), then a stored file.
            'ogImage' => url($og->urlForMintedDuck($design->design, $design->number, $designedBy !== '' ? $designedBy : 'a viewer', $sheen)),
        ]);
    }
}
