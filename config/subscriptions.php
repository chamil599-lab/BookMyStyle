<?php

return [
    // Free access is the default for this version. Read through config(), not env(),
    // so the setting also works when Laravel's configuration is cached.
    'enabled' => (bool) env('SUBSCRIPTIONS_ENABLED', false),
];
