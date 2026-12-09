<?php

return [
    /*
    |--------------------------------------------------------------------------
    | CPO/CMO accounts na pwedeng mag-tick ng GA sa Production Slip
    |--------------------------------------------------------------------------
    |
    | Ang CPO/CMO ay read-only sa Production/Freebie slip (2026-11-13). Pero
    | may mga account na kailangang makapag-check ng GA column lang.
    | Allow-list ito: id ng user. Walang ibang column ang bubuksan (QA1/QA2
    | at comments ay read-only pa rin).
    |
    | Andrew 2026-11-26: AJ Lastima (CMO) = user #11.
    |
    */
    'ga_slip_cpo_cmo_user_ids' => [11],
];
