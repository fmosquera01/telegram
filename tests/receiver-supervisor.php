<?php

declare(strict_types=1);

/**
 * Verifies the persistent desired-state controls without launching a receiver.
 * Run with: php tests/receiver-supervisor.php
 */

if (PHP_OS_FAMILY !== 'Linux') {
    echo "Receiver supervisor state test skipped (Linux only).\n";
    exit(0);
}

$root = dirname(__DIR__);
$stateRoot = sys_get_temp_dir() . '/fml-telegram-supervisor-' . bin2hex(random_bytes(6));
if (!mkdir($stateRoot, 0700, true)) {
    throw new RuntimeException('Unable to create isolated test directory.');
}

define('GLPI_ROOT', $root);
define('GLPI_VAR_DIR', $stateRoot);

require_once $root . '/src/ReceiverManager.php';

function expectSame(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message . ': expected ' . var_export($expected, true)
            . ', got ' . var_export($actual, true));
    }
}

function removeTree(string $path): void
{
    if (!is_dir($path)) {
        return;
    }
    foreach (scandir($path) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        $item = $path . DIRECTORY_SEPARATOR . $entry;
        if (is_dir($item) && !is_link($item)) {
            removeTree($item);
        } else {
            @unlink($item);
        }
    }
    @rmdir($path);
}

try {
    expectSame(false, \GlpiPlugin\Telegram\ReceiverManager::isEnabled(), 'Receiver starts disabled');
    expectSame('starting', \GlpiPlugin\Telegram\ReceiverManager::start(), 'Start enables without spawning in the web request');
    expectSame(true, \GlpiPlugin\Telegram\ReceiverManager::isEnabled(), 'Start persists desired enabled state');
    expectSame('stopped', \GlpiPlugin\Telegram\ReceiverManager::stop(), 'Stop remains safe when no process exists');
    expectSame(false, \GlpiPlugin\Telegram\ReceiverManager::isEnabled(), 'Stop clears desired enabled state');
    echo "FML Telegram receiver supervisor state tests passed.\n";
} finally {
    removeTree($stateRoot);
}
