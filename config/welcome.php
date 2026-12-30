<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Welcome dialog product cards
    |--------------------------------------------------------------------------
    |
    | The products a new account picks from in the dashboard's welcome dialog.
    | This file is the only place to edit that choice. Each entry is a product
    | slug (resources/recipes/<slug>) and the short line on its card; the name
    | and the image come from the product's own manifest.
    |
    | `products` are the fixed cards, in order. `seasonal` is the last card and
    | may be null. A card whose product is not available (not listed, or without
    | an image) is replaced by the first available stand-in that is not already
    | shown. See App\Support\WelcomePicker.
    |
    */

    'products' => [
        ['slug' => 'twitch-chat-overlay', 'line' => 'Your chat on screen, with badges and emotes.'],
        ['slug' => 'chat-plinko', 'line' => 'Chat types !drop and a chip falls down the board.'],
    ],

    'seasonal' => ['slug' => 'snow-overlay', 'line' => 'Snow falling over your stream.'],

    // None of these needs the bot or a connected service, like the cards above.
    'stand_ins' => [
        ['slug' => 'chat-emote-bubbles', 'line' => 'Every emote in chat floats by in a bubble.'],
        ['slug' => 'fireworks-overlay', 'line' => 'Fireworks over your stream, with sound.'],
        ['slug' => 'snow-overlay', 'line' => 'Snow falling over your stream.'],
    ],

];
