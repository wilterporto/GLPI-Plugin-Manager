<?php

declare(strict_types=1);

global $CFG_GLPI;

// Verificar permissão (padrão GLPI 11)
Session::checkRight('config', UPDATE);

// Incluir classe manager
require_once PLUGIN_PLUGINMANAGER_DIR . '/inc/manager.class.php';

// Processar upload
$result = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['plugin_file'])) {
    $allow_update = isset($_POST['allow_update']) && $_POST['allow_update'] === '1';
    $result = PluginPluginmanagerManager::processUpload($_FILES['plugin_file'], $allow_update);
}

// Header GLPI 11
Html::header(
    'Plugin Manager - Upload',
    '',
    'admin',
    'config'
);
?>

<div style="padding:20px;">
    <h1 style="margin-bottom:20px;">📦 Plugin Manager - Instalar ou Atualizar Plugins</h1>

    <?php if ($result !== null && $result['success']): ?>
        <div id="pluginmanager-success-toast"
             role="status"
             style="position: fixed; top: 24px; right: 24px; z-index: 9999; max-width: 460px;
                    background: #d4edda; color: #155724; padding: 16px 20px; border-radius: 6px;
                    border: 1px solid #c3e6cb; box-shadow: 0 4px 16px rgba(0,0,0,0.15);">
            <strong>✅ Sucesso!</strong>
            <p style="margin:8px 0 0 0;"><?php echo htmlspecialchars($result['message'], ENT_QUOTES, 'UTF-8'); ?></p>
        </div>
        <script>
            setTimeout(function () {
                var toast = document.getElementById('pluginmanager-success-toast');
                if (toast) {
                    toast.style.transition = 'opacity 0.4s ease';
                    toast.style.opacity = '0';
                    setTimeout(function () { toast.remove(); }, 400);
                }
            }, 6000);
        </script>
    <?php elseif ($result !== null): ?>
        <div style="background: #f8d7da;
                    color: #721c24;
                    padding: 15px;
                    margin: 20px 0;
                    border-radius: 4px;
                    border: 1px solid #f5c6cb;
                    max-width: 600px;">
            <strong>❌ Erro!</strong>
            <p style="margin:10px 0 0 0;"><?php echo htmlspecialchars($result['message'], ENT_QUOTES, 'UTF-8'); ?></p>
        </div>
    <?php endif; ?>

    <div style="background: white; padding: 25px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); max-width: 600px;">
        <h2 style="margin-top:0;">Upload de Plugin</h2>
        <p style="color:#666; margin-bottom:20px;">Selecione um arquivo .zip para instalar um novo plugin ou atualizar um plugin já existente no GLPI.</p>

        <form method="post" enctype="multipart/form-data">
            <div style="margin: 20px 0;">
                <label for="plugin_file" style="display: block; margin-bottom: 10px; font-weight: bold;">
                    Arquivo do plugin (.zip) <span style="color: #dc3545;">*</span>:
                </label>
                <input id="plugin_file" type="file" name="plugin_file" accept=".zip" required
                       style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 4px;">
            </div>

            <div style="margin: 15px 0 20px 0;">
                <label for="allow_update" style="display: flex; align-items: center; gap: 8px; cursor: pointer; font-weight: 500;">
                    <input id="allow_update" type="checkbox" name="allow_update" value="1">
                    <span>Atualizar plugin se já estiver instalado (substitui os arquivos atuais)</span>
                </label>
            </div>

            <input type="hidden" name="_glpi_csrf_token" value="<?php echo htmlspecialchars(Session::getNewCSRFToken(), ENT_QUOTES, 'UTF-8'); ?>">

            <button type="submit"
                    style="background: #3498db; color: white; padding: 12px 25px; border: none; border-radius: 4px; cursor: pointer; font-size: 16px;">
                ⬆️ Fazer Upload e Instalar / Atualizar
            </button>
        </form>

        <div style="margin-top: 30px; padding: 15px; background: #f8f9fa; border-radius: 4px;">
            <h3 style="margin-top:0; font-size:14px; color:#666;">📋 Requisitos:</h3>
            <ul style="margin:0; padding-left:20px; color:#666; font-size:13px;">
                <li>Arquivo .zip contendo o plugin</li>
                <li>Deve conter arquivo setup.php na raiz</li>
                <li>Para atualizar um plugin existente, marque a opção de atualização acima</li>
                <li>Tamanho máximo: <?php echo htmlspecialchars((string) ini_get('upload_max_filesize'), ENT_QUOTES, 'UTF-8'); ?></li>
                <li>⚠️ Apenas administradores podem fazer upload</li>
            </ul>
        </div>
    </div>

    <div style="margin-top: 30px;">
        <a href="<?php echo htmlspecialchars(($CFG_GLPI['root_doc'] ?? '') . '/front/plugin.php', ENT_QUOTES, 'UTF-8'); ?>"
           style="background: #6c757d; color: white; padding: 10px 20px; text-decoration: none; border-radius: 4px; display: inline-block;">
            ⚙️ Ir para Gerenciador de Plugins
        </a>
    </div>
</div>

<?php
Html::footer();
