<?php

/*
|--------------------------------------------------------------------------
| Production Queue (TV) access
|--------------------------------------------------------------------------
|
| (2026-11-30, Andrew) Ang Production Queue list, TV slideshow, at MP4
| download ay ADMIN-ONLY dati. Pinayagan ni Andrew sina Mark Lorenz (GA)
| at Mary Ann (QA) na makakita — dalawang account lang, hindi lahat ng
| GA/QA. Id-based (mas matibay kung magpalit man ng email), plus email
| fallback para kung ma-restore ang account sa ibang id.
|
*/

return [
    'allowed_user_ids' => [22, 31],

    // (2026-12-02, Andrew) Warehouse TV account — slideshow lang ang kailangan.
    'allowed_usernames' => [
        'warehouse',
    ],

    // Slideshow lang ang puwede (walang list view / MP4 download).
    'slideshow_only_usernames' => [
        'warehouse',
    ],

    'allowed_emails' => [
        'graphicartist2@classapparelph.com', // Mark Lorenz Cagsawa (GA)
        'qaclass1@classapparelph.com',       // Mary Ann Villanueva (QA)
    ],
];
