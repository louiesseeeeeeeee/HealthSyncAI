<?php

it('does not trust forwarded client addresses without an explicit proxy allowlist', function () {
    $this->withServerVariables([
        'REMOTE_ADDR' => '127.0.0.1',
        'HTTP_X_FORWARDED_FOR' => '203.0.113.10',
    ])->get('/login')->assertOk();

    expect(request()->ip())->toBe('127.0.0.1');
});
