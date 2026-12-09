<?php

return [
    'max_ponds_per_user' => (int) env('MAX_PONDS_PER_USER', 10),
    'pond_create_rate_limit_per_minute' => (int) env('POND_CREATE_RATE_LIMIT_PER_MINUTE', 10),
];
