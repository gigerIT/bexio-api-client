<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$sync = $root.'/docs/api-sync';
$hash = json_decode(file_get_contents("$sync/state.json"), true, flags: JSON_THROW_ON_ERROR)['observed']['snapshot'];
$spec = json_decode(gzdecode(file_get_contents("$sync/snapshots/$hash.json.gz")), true, flags: JSON_THROW_ON_ERROR);
$catalog = ['snapshot' => $hash, 'operations' => []];
foreach ($spec['paths'] as $path => $methods) {
    foreach ($methods as $verb => $operation) {
        if (!in_array($verb, ['get', 'post', 'put', 'patch', 'delete'], true)) {
            continue;
        }
        $catalog['operations'][] = [strtoupper($verb), $path, $operation['summary'] ?? $operation['operationId'] ?? ''];
    }
}
$json = json_encode($catalog, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
$file = $root.'/resources/bexio-endpoints.json';
if (in_array('--check', $argv, true)) {
    if (file_get_contents($file) !== $json) {
        fwrite(STDERR, "Run php scripts/bexio-catalog.php to refresh the Bexio endpoint index.\n");
        exit(1);
    }
} else {
    file_put_contents($file, $json);
}
