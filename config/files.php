<?php

return [
    // Contract documents are encrypted on disk with this key (base64:…, 32 bytes). deploy.sh makes it once; keep a copy in the
    // password manager — without it the files cannot be opened, even from a backup.
    'key' => env('FILES_KEY', ''),
];
