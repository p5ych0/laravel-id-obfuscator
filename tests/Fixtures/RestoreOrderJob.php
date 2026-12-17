<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Tests\Fixtures;

use Illuminate\Queue\SerializesModels;

final class RestoreOrderJob
{
    use SerializesModels;
    public function __construct(public Order $order)
    {
    }
}
