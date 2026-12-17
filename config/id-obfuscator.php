<?php

declare(strict_types=1);

return [
    'default' => 'public',
    'profiles' => [
        'public' => [
            'prefix' => 'pub', 'tag' => 1, 'current' => 1,
            'versions' => [1 => ['driver' => 'radix-f1']],
        ],
    ],
    'models' => [],
];
