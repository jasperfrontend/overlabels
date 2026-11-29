<?php

namespace App\Http\Controllers\Ducks;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Duck Designer page (/ducks): a viewer designs their own duck, saves up
 * to ten and picks the one that swims when they type !duck in any channel
 * running Duck'n Quack. Public: a guest sees the designer and a login button.
 */
class DuckDesignController extends Controller
{
    public function show(Request $request): Response
    {
        return Inertia::render('ducks/Designer', [
            'loggedIn' => $request->user() !== null,
        ]);
    }
}
