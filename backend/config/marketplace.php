<?php

return [
    'reads_per_minute' => (int) env('MARKETPLACE_READS_PER_MINUTE', 180),
    'writes_per_minute' => (int) env('MARKETPLACE_WRITES_PER_MINUTE', 60),
];
