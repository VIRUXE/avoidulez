<?php

return [
    // The shared secret the Chrome extension presents to POST /api/group-sync.
    // When it is empty the endpoint answers 503 and nothing is accepted.
    'sync_token' => env('GROUP_SYNC_TOKEN'),

    // What happens to a parsed update:
    //   'auto'   apply the ones that name a camera we know or carry
    //            coordinates; queue everything else for review.
    //   'apply'  apply everything that can be applied.
    //   'review' queue everything; nothing changes until an admin says so.
    'sync_mode' => env('GROUP_SYNC_MODE', 'auto'),

    // The account the extension's reports arrive under. It is an admin so it
    // can approve its own confident reports, and so the daily report limit
    // (meant for people) does not apply.
    'user_name' => 'Facebook group',
    'user_email' => 'group@avoidulez.invalid',
];
