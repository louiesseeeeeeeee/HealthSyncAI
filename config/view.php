<?php

$configuredCompiledPath = env('VIEW_COMPILED_PATH');
$defaultCompiledPath = storage_path('framework/views');
$compiledPath = $defaultCompiledPath;

if (is_string($configuredCompiledPath) && trim($configuredCompiledPath) !== '') {
    $resolvedConfiguredPath = realpath(trim($configuredCompiledPath));

    if ($resolvedConfiguredPath !== false && is_dir($resolvedConfiguredPath) && is_writable($resolvedConfiguredPath)) {
        $compiledPath = $resolvedConfiguredPath;
    } else {
        error_log('Ignoring invalid VIEW_COMPILED_PATH; using the default storage view directory.');
    }
}

$resolvedCompiledPath = realpath($compiledPath);

if ($resolvedCompiledPath === false || ! is_dir($resolvedCompiledPath) || ! is_writable($resolvedCompiledPath)) {
    throw new RuntimeException('The compiled view path must be an existing writable directory.');
}

return [
    'paths' => [
        resource_path('views'),
    ],
    'compiled' => $resolvedCompiledPath,
];
