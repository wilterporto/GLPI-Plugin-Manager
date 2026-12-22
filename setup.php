<?php

declare(strict_types=1);

use Glpi\Plugin\Hooks;

if (!defined('GLPI_ROOT')) {
    die("Sorry. You can't access this file directly");
}

define('PLUGIN_PLUGINMANAGER_VERSION', '1.1.0');
define('PLUGIN_PLUGINMANAGER_MIN_GLPI', '11.0.0');
define('PLUGIN_PLUGINMANAGER_MAX_GLPI', '11.0.99');
define('PLUGIN_PLUGINMANAGER_DIR', __DIR__);

function plugin_init_pluginmanager(): void
{
    global $PLUGIN_HOOKS;

    $PLUGIN_HOOKS[Hooks::CSRF_COMPLIANT]['pluginmanager'] = true;

    if (Session::haveRight('config', UPDATE)) {
        $PLUGIN_HOOKS[Hooks::CONFIG_PAGE]['pluginmanager'] = 'front/upload.php';
    }
}

function plugin_version_pluginmanager(): array
{
    return [
        'name'         => 'Plugin Manager',
        'version'      => PLUGIN_PLUGINMANAGER_VERSION,
        'author'       => 'Jeferson Filipe (_Fala Ti)',
        'license'      => 'GPLv3+',
        'requirements' => [
            'glpi' => [
                'min' => PLUGIN_PLUGINMANAGER_MIN_GLPI,
                'max' => PLUGIN_PLUGINMANAGER_MAX_GLPI,
            ],
            'php' => [
                'min' => '8.2.0',
            ],
        ],
    ];
}

function plugin_pluginmanager_check_prerequisites(): bool
{
    if (!extension_loaded('zip')) {
        echo "A extensão PHP 'zip' é obrigatória para o Plugin Manager.";
        return false;
    }

    return true;
}

function plugin_pluginmanager_check_config(): bool
{
    return true;
}
