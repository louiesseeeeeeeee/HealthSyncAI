<?php

it('uses the writable storage view directory when the configured path is blank', function () {
    $compiledPath = config('view.compiled');

    expect($compiledPath)->toBe(storage_path('framework/views'));
    expect(is_dir($compiledPath))->toBeTrue();
    expect(is_writable($compiledPath))->toBeTrue();
});
