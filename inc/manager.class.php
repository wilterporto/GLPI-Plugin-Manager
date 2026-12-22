<?php

declare(strict_types=1);

if (!defined('GLPI_ROOT')) {
    die("Sorry. You can't access this file directly");
}

class PluginPluginmanagerManager
{
    private const ALLOWED_MIME_TYPES = [
        'application/zip',
        'application/x-zip-compressed',
        'multipart/x-zip',
        'application/x-compressed',
    ];

    /**
     * Processar upload e instalar ou atualizar plugin com validação de segurança e compatibilidade GLPI 11
     *
     * @param array<string, mixed> $file
     * @param bool $allow_update
     * @return array{success: bool, action: string, message: string}
     */
    public static function processUpload(array $file, bool $allow_update = false): array
    {
        $result = [
            'success' => false,
            'action'  => 'install',
            'message' => '',
        ];

        $temp_dir = null;

        try {
            if (!isset($file['error'], $file['name'], $file['tmp_name'])) {
                throw new RuntimeException('Dados de upload inválidos.');
            }

            if ((int) $file['error'] !== UPLOAD_ERR_OK) {
                throw new RuntimeException('Erro no upload: ' . self::uploadError((int) $file['error']));
            }

            if (!is_uploaded_file((string) $file['tmp_name'])) {
                throw new RuntimeException('Arquivo de upload inválido.');
            }

            // Verificar extensão
            $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
            if ($ext !== 'zip') {
                throw new RuntimeException('Apenas arquivos .zip são suportados.');
            }

            // Verificar MIME type real no backend
            if (function_exists('finfo_open')) {
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                if ($finfo !== false) {
                    $mime = (string) finfo_file($finfo, (string) $file['tmp_name']);
                    finfo_close($finfo);
                    if ($mime !== '' && !in_array($mime, self::ALLOWED_MIME_TYPES, true)) {
                        throw new RuntimeException('Tipo MIME do arquivo inválido. Envie um arquivo .zip válido.');
                    }
                }
            }

            // Criar diretório temporário usando GLPI_TMP_DIR
            $base_tmp = defined('GLPI_TMP_DIR') ? GLPI_TMP_DIR : GLPI_ROOT . '/files/_tmp';
            $temp_dir = rtrim($base_tmp, '/\\') . DIRECTORY_SEPARATOR . 'plugin_' . bin2hex(random_bytes(8));
            if (!mkdir($temp_dir, 0755, true) && !is_dir($temp_dir)) {
                throw new RuntimeException('Não foi possível criar diretório temporário.');
            }

            // Renomear arquivo enviado com hash aleatório (prevenção de Path Traversal)
            $zip_file = $temp_dir . DIRECTORY_SEPARATOR . bin2hex(random_bytes(16)) . '.zip';
            if (!move_uploaded_file((string) $file['tmp_name'], $zip_file)) {
                throw new RuntimeException('Falha ao salvar arquivo enviado.');
            }

            // Abrir e validar ZIP (prevenção de Zip Slip)
            $zip = new ZipArchive();
            if ($zip->open($zip_file) !== true) {
                throw new RuntimeException('Não foi possível abrir o arquivo ZIP.');
            }

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry_name = $zip->getNameIndex($i);
                if ($entry_name === false || self::isUnsafeZipEntry($entry_name)) {
                    $zip->close();
                    throw new RuntimeException('Arquivo ZIP contém caminhos inválidos ou inseguros.');
                }
            }

            $extract_dir = $temp_dir . DIRECTORY_SEPARATOR . 'extracted';
            if (!mkdir($extract_dir, 0755, true) && !is_dir($extract_dir)) {
                $zip->close();
                throw new RuntimeException('Não foi possível criar diretório de extração.');
            }

            if (!$zip->extractTo($extract_dir)) {
                $zip->close();
                throw new RuntimeException('Falha ao extrair o arquivo ZIP.');
            }
            $zip->close();

            // Procurar setup.php
            $plugin_dir = self::findPluginDirectory($extract_dir);
            if ($plugin_dir === null) {
                throw new RuntimeException('Arquivo setup.php não encontrado no pacote.');
            }

            // Obter nome do plugin
            $plugin_name = self::getPluginName($plugin_dir);
            if ($plugin_name === null || $plugin_name === '') {
                $plugin_name = basename($plugin_dir);
            }

            // Sanitizar nome do plugin
            $plugin_name = preg_replace('/[^a-z0-9_]/i', '', $plugin_name) ?? '';
            if ($plugin_name === '' || $plugin_name === 'extracted') {
                throw new RuntimeException('Não foi possível determinar um nome válido para o plugin.');
            }

            // Diretório de plugins do GLPI 11
            $plugins_base = (defined('GLPI_PLUGIN_DIRECTORIES') && is_array(GLPI_PLUGIN_DIRECTORIES) && isset(GLPI_PLUGIN_DIRECTORIES[0]))
                ? (string) GLPI_PLUGIN_DIRECTORIES[0]
                : GLPI_ROOT . DIRECTORY_SEPARATOR . 'plugins';

            $target_dir = rtrim($plugins_base, '/\\') . DIRECTORY_SEPARATOR . $plugin_name;
            $is_update = is_dir($target_dir);

            if ($is_update) {
                if (!$allow_update) {
                    throw new RuntimeException("Plugin '$plugin_name' já está instalado. Marque a opção para atualizar plugins existentes.");
                }

                if (strtolower($plugin_name) === 'pluginmanager') {
                    throw new RuntimeException('Não é possível atualizar o próprio Plugin Manager pela interface web.');
                }

                $result['action'] = 'update';
                $backup_dir = $temp_dir . DIRECTORY_SEPARATOR . 'backup_' . $plugin_name;

                if (!rename($target_dir, $backup_dir)) {
                    throw new RuntimeException("Falha ao criar backup temporário do plugin '$plugin_name' antes da atualização. Verifique as permissões da pasta de plugins.");
                }

                if (!rename($plugin_dir, $target_dir)) {
                    // Restaurar backup em caso de falha
                    @rename($backup_dir, $target_dir);
                    throw new RuntimeException("Falha ao atualizar o plugin '$plugin_name'. A versão anterior foi restaurada.");
                }
            } else {
                // Mover para pasta de plugins (nova instalação)
                if (!rename($plugin_dir, $target_dir)) {
                    throw new RuntimeException('Falha ao mover plugin para o diretório de plugins.');
                }
            }

            // Ajustar permissões em ambientes Unix/Linux
            if (PHP_OS_FAMILY !== 'Windows') {
                self::ensurePermissions($target_dir);
            }

            $action_label = $is_update ? 'atualizado' : 'instalado';
            error_log("Plugin Manager: Plugin '$plugin_name' $action_label com sucesso.");

            self::cleanTemp($temp_dir);

            $result['success'] = true;
            $result['message'] = $is_update
                ? "Plugin '$plugin_name' atualizado com sucesso! Acesse Configuração > Plugins para concluir a atualização no GLPI, se necessário."
                : "Plugin '$plugin_name' instalado com sucesso! Acesse Configuração > Plugins para ativá-lo.";
        } catch (Throwable $e) {
            $result['message'] = $e->getMessage();
            error_log('Plugin Manager Erro: ' . $e->getMessage());

            if ($temp_dir !== null && is_dir($temp_dir)) {
                self::cleanTemp($temp_dir);
            }
        }

        return $result;
    }

    /**
     * Verifica se uma entrada do ZIP tenta Path Traversal (Zip Slip)
     */
    private static function isUnsafeZipEntry(string $entry): bool
    {
        $normalized = str_replace('\\', '/', $entry);
        if (str_starts_with($normalized, '/') || preg_match('/^[a-zA-Z]:\//', $normalized) === 1) {
            return true;
        }

        $parts = explode('/', $normalized);
        return in_array('..', $parts, true);
    }

    /**
     * Garantir permissões recursivamente (Unix/Linux)
     */
    private static function ensurePermissions(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }

        @chmod($path, 0755);

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $item) {
            /** @var SplFileInfo $item */
            @chmod($item->getPathname(), $item->isDir() ? 0755 : 0644);
        }
    }

    /**
     * Encontrar diretório do plugin (contém setup.php)
     */
    private static function findPluginDirectory(string $dir): ?string
    {
        if (file_exists($dir . DIRECTORY_SEPARATOR . 'setup.php')) {
            return $dir;
        }

        $items = scandir($dir);
        if ($items === false) {
            return null;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $dir . DIRECTORY_SEPARATOR . $item;
            if (is_dir($path) && file_exists($path . DIRECTORY_SEPARATOR . 'setup.php')) {
                return $path;
            }
        }

        return null;
    }

    /**
     * Obter nome do plugin do setup.php
     */
    private static function getPluginName(string $plugin_dir): ?string
    {
        $setup_file = $plugin_dir . DIRECTORY_SEPARATOR . 'setup.php';
        if (!file_exists($setup_file)) {
            return null;
        }

        $content = file_get_contents($setup_file);
        if ($content === false) {
            return null;
        }

        if (preg_match('/function\s+plugin_version_([a-zA-Z0-9_]+)\s*\(/', $content, $matches) === 1) {
            return $matches[1];
        }

        return null;
    }

    /**
     * Limpar diretório temporário recursivamente (compatível com Windows e Linux)
     */
    private static function cleanTemp(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $item) {
            /** @var SplFileInfo $item */
            if ($item->isDir()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }

        @rmdir($dir);
    }

    /**
     * Traduzir código de erro de upload
     */
    private static function uploadError(int $code): string
    {
        $errors = [
            UPLOAD_ERR_INI_SIZE   => 'Arquivo maior que upload_max_filesize',
            UPLOAD_ERR_FORM_SIZE  => 'Arquivo maior que MAX_FILE_SIZE',
            UPLOAD_ERR_PARTIAL    => 'Upload parcial',
            UPLOAD_ERR_NO_FILE    => 'Nenhum arquivo enviado',
            UPLOAD_ERR_NO_TMP_DIR => 'Pasta temporária não encontrada',
            UPLOAD_ERR_CANT_WRITE => 'Falha ao escrever no disco',
            UPLOAD_ERR_EXTENSION  => 'Upload bloqueado por extensão',
        ];

        return $errors[$code] ?? 'Erro desconhecido';
    }
}
