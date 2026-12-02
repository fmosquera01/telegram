<?php

use GlpiPlugin\Telegram\Installer;
use GlpiPlugin\Telegram\Worker;

/**
 * Install FML Telegram tables, queue delivery and SLA alert tasks.
 */
function plugin_telegram_install()
{
    if (!Installer::install()) {
        return false;
    }

    $tasks = [
        'send' => [
            'frequency' => MINUTE_TIMESTAMP,
            'comment' => 'Deliver queued FML Telegram notifications',
        ],
        'sla' => [
            'frequency' => 5 * MINUTE_TIMESTAMP,
            'comment' => 'Check upcoming and overdue FML Telegram ticket SLAs',
        ],
        'receiver' => [
            'frequency' => MINUTE_TIMESTAMP,
            'comment' => 'Recover the FML Telegram command receiver when enabled',
        ],
    ];

    foreach ($tasks as $name => $options) {
        $task = new CronTask();
        if ($task->getFromDBbyName(Worker::class, $name)) {
            continue;
        }

        if (!CronTask::register(
            Worker::class,
            $name,
            $options['frequency'],
            [
                'comment' => $options['comment'],
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        )) {
            return false;
        }
    }

    return true;
}

/**
 * Apply additive schema changes when GLPI upgrades the plugin.
 */
function plugin_telegram_upgrade($oldVersion)
{
    return Installer::install();
}

/**
 * Keep plugin data on uninstall. The administrator can explicitly remove
 * retained data later; uninstall must not silently destroy delivery history.
 */
function plugin_telegram_uninstall()
{
    CronTask::unregister('telegram');
    return true;
}
