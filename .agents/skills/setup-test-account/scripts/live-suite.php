<?php

/**
 * Runs the live suite as CI does, with the token from a .env file.
 *
 * Usage: php live-suite.php <path to .env> [Pest options]
 *
 * The variables are set here because a php that runs in a container, such as
 * lerd's, does not receive the variables of the calling shell.
 */

require 'vendor/autoload.php';

$file = $argv[1] ?? '';
$token = is_file($file) ? Dotenv\Dotenv::parse(file_get_contents($file))['BEXIO_ACCESS_TOKEN'] ?? '' : '';

if ($token === '') {
    fwrite(STDERR, "No BEXIO_ACCESS_TOKEN found in the given .env file.\n");
    exit(2);
}

foreach (['BEXIO_ACCESS_TOKEN' => $token, 'TEST_API_KEY' => $token, 'BEXIO_TEST_ACCOUNT_PLAN' => 'trial', 'COLUMNS' => '250'] as $name => $value) {
    putenv("{$name}={$value}");
}

$options = array_slice($argv, 2) ?: ['--parallel', '--processes=6'];
passthru('php vendor/bin/pest --display-skipped ' . implode(' ', array_map(escapeshellarg(...), $options)), $code);
exit($code);
