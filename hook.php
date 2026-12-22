<?php

declare(strict_types=1);

if (!defined('GLPI_ROOT')) {
    die("Sorry. You can't access this file directly");
}

function plugin_pluginmanager_install(): bool
{
    // Sem criação de tabelas - apenas retorna true
    return true;
}

function plugin_pluginmanager_uninstall(): bool
{
    return true;
}
