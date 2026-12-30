<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/private/portfolio/bootstrap.php';
require dirname(__DIR__, 2) . '/private/portfolio/branding.php';
require dirname(__DIR__, 2) . '/private/portfolio/migrations.php';
security_headers();
start_session();
if (!is_admin()) {
    header('Location: ./', true, 303);
    exit;
}
$tab = ($_GET['tab'] ?? 'identity') === 'database' ? 'database' : 'identity';
$error = '';
$notice = (string)($_SESSION['settings_flash'] ?? '');
unset($_SESSION['settings_flash']);

function settings_redirect(string $tab, string $message): void {
    $_SESSION['settings_flash'] = $message;
    header('Location: settings.php?tab=' . $tab, true, 303);
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $action = field($_POST, 'action');
    $tab = $action === 'run_migrations' ? 'database' : 'identity';
    if ($_POST === [] && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        http_response_code(413);
        $error = 'Confira os limites de upload da hospedagem e tente um arquivo menor.';
    } elseif (!csrf_valid($_POST['csrf'] ?? null)) {
        http_response_code(403);
        $error = 'Sessão inválida. Atualize a página antes de continuar.';
    } else {
        try {
            if ($action === 'upload_logo' || $action === 'upload_favicon') {
                $asset = $action === 'upload_logo' ? 'logo' : 'favicon';
                if (!is_array($_FILES['asset'] ?? null)) throw new BrandingException('Selecione uma imagem.');
                branding_save($asset, $_FILES['asset']);
                settings_redirect('identity', $asset === 'logo' ? 'Logo atualizada no portfólio.' : 'Favicon atualizado no portfólio.');
            } elseif ($action === 'remove_logo' || $action === 'remove_favicon') {
                branding_remove($action === 'remove_logo' ? 'logo' : 'favicon');
                settings_redirect('identity', 'Imagem removida. O portfólio voltou para a identidade padrão.');
            } elseif ($action === 'run_migrations') {
                if (field($_POST, 'backup_confirmed') !== '1') throw new MigrationException('Confirme que existe um backup recente do banco antes de executar.');
                $count = migration_run_pending(database());
                settings_redirect('database', $count === 0 ? 'Nenhuma migração pendente.' : $count . ($count === 1 ? ' migração executada com sucesso.' : ' migrações executadas com sucesso.'));
            } else {
                $error = 'Operação inválida.';
            }
        } catch (BrandingException | MigrationException $ex) {
            $error = $ex->getMessage();
        } catch (Throwable $ex) {
            error_log('Portfolio settings operation: ' . $ex->getMessage());
            $error = 'Não foi possível concluir a operação. Consulte o log do PHP, a configuração do banco ou as permissões.';
        }
    }
}
$csrf = csrf_token();
$logo = null;
$favicon = null;
$health = null;
$migrations = [];
$databaseError = '';
$migrationError = '';
$pending = $applied = $conflicts = 0;
if ($tab === 'identity') {
    $logo = branding_info('logo');
    $favicon = branding_info('favicon');
} else {
    try {
        $health = database_health();
    } catch (Throwable $ex) {
        error_log('Portfolio database health: ' . $ex->getMessage());
        $databaseError = 'Não foi possível consultar a saúde do banco. Confira a conexão e as permissões MySQL.';
    }
    try {
        $migrations = migration_status(database());
        foreach ($migrations as $migration) {
            if ($migration['state'] === 'pending') $pending++;
            elseif ($migration['state'] === 'applied') $applied++;
            else $conflicts++;
        }
    } catch (MigrationException $ex) {
        $migrationError = $ex->getMessage();
    } catch (Throwable $ex) {
        error_log('Portfolio migration status: ' . $ex->getMessage());
        $migrationError = 'Não foi possível consultar o histórico de migrações.';
    }
}
$logoUrl = '../api/branding.php?asset=logo' . ($logo !== null ? '&v=' . $logo['version'] : '');
$faviconUrl = '../api/branding.php?asset=favicon' . ($favicon !== null ? '&v=' . $favicon['version'] : '');
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex,nofollow">
  <title>Configurações · Miguel Almeida</title>
  <link rel="icon" href="../api/branding.php?asset=favicon" data-brand-favicon>
  <link rel="stylesheet" href="../assets/style.css"><link rel="stylesheet" href="../assets/admin.css?v=2"><link rel="stylesheet" href="../assets/settings.css">
  <script defer src="../assets/admin.js"></script><script defer src="../assets/branding.js"></script>
</head>
<body class="admin-body">
<header class="site-header"><div class="container nav-wrap">
  <a href="../" class="brand" data-brand-logo aria-label="Ver portfólio"><span class="logo-mark">m<span>.</span></span><span>Meu portfólio / painel</span></a>
  <form method="post" action="./"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="logout"><button class="btn btn-outline" type="submit">Sair</button></form>
</div></header>
<main class="container admin-main settings-main">
  <a class="settings-back" href="./">← Voltar ao painel</a>
  <div class="admin-heading"><div><div class="eyebrow">Painel administrativo</div><h1>Configurações</h1><p>Gerencie a identidade do portfólio e a estrutura do banco de dados.</p></div><a href="../" class="btn btn-outline" target="_blank" rel="noopener">Ver portfólio ↗</a></div>
  <?php if ($error !== ''): ?><p class="admin-alert error" role="alert"><?= e($error) ?></p><?php endif; ?>
  <?php if ($notice !== ''): ?><p class="admin-alert" role="status"><?= e($notice) ?></p><?php endif; ?>
  <nav class="settings-tabs" aria-label="Seções de configurações">
    <a href="?tab=identity" <?= $tab === 'identity' ? 'class="active" aria-current="page"' : '' ?>>Identidade Visual</a>
    <a href="?tab=database" <?= $tab === 'database' ? 'class="active" aria-current="page"' : '' ?>>Database</a>
  </nav>
  <?php if ($tab === 'identity'): ?>
  <section class="settings-identity" aria-label="Identidade visual">
    <article class="admin-panel settings-card">
      <div class="settings-card-heading"><div><h2>Logo do portfólio</h2><p>Exibida no cabeçalho e no rodapé do site.</p></div><span class="settings-pill <?= $logo !== null ? 'good' : 'neutral' ?>"><?= $logo !== null ? 'Personalizada' : 'Padrão' ?></span></div>
      <div class="brand-preview logo-preview">
        <?php if ($logo !== null): ?><img src="<?= e($logoUrl) ?>" alt="Logo atual do portfólio"><?php else: ?><div class="brand"><span class="logo-mark">m<span>.</span></span><span>Miguel Almeida</span></div><?php endif; ?>
      </div>
      <?php if ($logo !== null): ?><p class="asset-details"><?= e($logo['width']) ?> × <?= e($logo['height']) ?> px · <?= e(number_format($logo['size'] / 1024, 1, ',', '.')) ?> KB</p><?php else: ?><p class="asset-details">Identidade padrão em uso.</p><?php endif; ?>
      <form class="admin-form asset-form" method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="upload_logo">
        <label>Nova logo <input class="file-input" type="file" name="asset" accept="image/png,image/jpeg,image/webp,.png,.jpg,.jpeg,.webp" required></label>
        <p class="settings-help">PNG, JPG ou WebP · até 4 MB. Prefira uma logo horizontal com fundo transparente.</p><button class="btn btn-primary" type="submit">Salvar logo</button>
      </form>
      <?php if ($logo !== null): ?><form class="asset-reset" method="post" data-confirm="Remover a logo personalizada e voltar à padrão?"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="remove_logo"><button class="btn btn-outline" type="submit">Restaurar padrão</button></form><?php endif; ?>
    </article>

    <article class="admin-panel settings-card">
      <div class="settings-card-heading"><div><h2>Favicon</h2><p>Ícone da aba do navegador.</p></div><span class="settings-pill <?= $favicon !== null ? 'good' : 'neutral' ?>"><?= $favicon !== null ? 'Personalizado' : 'Padrão' ?></span></div>
      <div class="brand-preview favicon-preview">
        <div class="favicon-browser"><div class="favicon-browser-dots"><i></i><i></i><i></i></div><div class="favicon-browser-tab"><img src="<?= e($faviconUrl) ?>" alt=""><span>Miguel Almeida</span></div></div>
        <img class="favicon-large" src="<?= e($faviconUrl) ?>" alt="Favicon atual">
      </div>
      <?php if ($favicon !== null): ?><p class="asset-details"><?= e($favicon['width']) ?> × <?= e($favicon['height']) ?> px · <?= e(number_format($favicon['size'] / 1024, 1, ',', '.')) ?> KB</p><?php else: ?><p class="asset-details">Favicon padrão em uso.</p><?php endif; ?>
      <form class="admin-form asset-form" method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="upload_favicon">
        <label>Novo favicon <input class="file-input" type="file" name="asset" accept="image/png,image/x-icon,image/vnd.microsoft.icon,.png,.ico" required></label>
        <p class="settings-help">PNG ou ICO · até 1 MB, quadrado. Sugerimos 512 × 512 pixels.</p><button class="btn btn-primary" type="submit">Salvar favicon</button>
      </form>
      <?php if ($favicon !== null): ?><form class="asset-reset" method="post" data-confirm="Remover o favicon personalizado e voltar ao padrão?"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="remove_favicon"><button class="btn btn-outline" type="submit">Restaurar padrão</button></form><?php endif; ?>
    </article>
  </section>
  <p class="settings-help settings-note">As imagens ficam na pasta privada do servidor, fora do Git. O navegador pode demorar a atualizar o favicon.</p>
  <?php else: ?>
    <section class="admin-panel database-panel">
      <div class="settings-card-heading"><div><h2>Saúde do banco</h2><p>Diagnóstico de conexão e estrutura das tabelas do portfólio.</p></div><a class="btn btn-outline" href="?tab=database">Verificar agora</a></div>
      <?php if ($databaseError !== ''): ?><p class="admin-alert error" role="alert"><?= e($databaseError) ?></p>
      <?php elseif ($health !== null): ?>
        <div class="health-summary"><div class="health-state"><span class="health-dot <?= $health['schema_ok'] && $health['connected'] ? 'healthy' : 'attention' ?>"></span><div><strong><?= $health['schema_ok'] && $health['connected'] ? 'Operacional' : 'Atenção à estrutura' ?></strong><small>Consulta realizada agora</small></div></div><span class="settings-pill <?= $health['connected'] ? 'good' : 'bad' ?>"><?= $health['connected'] ? 'Conectado' : 'Sem conexão' ?></span></div>
        <div class="db-metrics">
          <div><span>Tempo do teste de conexão</span><strong><?= e(number_format($health['latency_ms'], 1, ',', '.')) ?><small> ms</small></strong></div>
          <div><span>Tabelas no banco</span><strong><?= e($health['table_count']) ?></strong></div>
          <div><span>Banco selecionado</span><strong class="metric-text"><?= e($health['database']) ?></strong></div>
          <div><span>Versão do servidor</span><strong class="metric-text"><?= e($health['version']) ?></strong></div>
        </div>
        <h3 class="db-subtitle">Tabelas essenciais</h3>
        <div class="table-scroll"><table class="settings-table"><thead><tr><th>Tabela</th><th>Status</th><th>Engine</th><th>Collation</th></tr></thead><tbody>
        <?php foreach ($health['required_tables'] as $table): ?>
          <tr><td><?= e($table['name']) ?></td><td><span class="settings-pill <?= $table['state'] === 'ok' ? 'good' : 'bad' ?>"><?= e(['ok'=>'Disponível','missing'=>'Ausente','incomplete'=>'Colunas ausentes'][$table['state']]) ?></span><?php if ($table['missing_columns']): ?><small class="missing-columns"><?= e(implode(', ', $table['missing_columns'])) ?></small><?php endif; ?></td><td><?= e($table['engine'] ?? '—') ?></td><td><?= e($table['collation'] ?? '—') ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
        <p class="settings-help">Diagnóstico somente leitura de conexão, tabelas e colunas esperadas. Não verifica a integridade física nem realiza reparos automáticos.</p>
      <?php endif; ?>
    </section>
    <section class="admin-panel database-panel">
      <div class="settings-card-heading"><div><h2>Database migrations</h2><p>Controle as atualizações versionadas da estrutura do banco.</p></div><?php if ($migrationError === ''): ?><span class="settings-pill <?= $pending > 0 ? 'warning' : 'good' ?>"><?= e($pending) ?> pendente(s)</span><?php endif; ?></div>
      <?php if ($migrationError !== ''): ?><p class="admin-alert error" role="alert"><?= e($migrationError) ?></p><?php else: ?>
        <div class="db-migration-metrics">
          <div><span>Aplicadas</span><strong><?= e($applied) ?></strong></div><div><span>Pendentes</span><strong><?= e($pending) ?></strong></div><div><span>Conflitos</span><strong><?= e($conflicts) ?></strong></div>
        </div>
        <?php if ($health !== null && !$health['migration_registry']): ?><p class="settings-help">O histórico ainda não existe. A primeira execução criará a tabela de controle e reconhecerá as tabelas existentes, sem recriar registros.</p><?php endif; ?>
        <?php if ($conflicts > 0): ?><p class="admin-alert error">Há arquivos aplicados alterados ou ausentes. Restaure os arquivos originais para desbloquear a execução.</p><?php endif; ?>
        <?php if (!$migrations): ?><p class="settings-help">Nenhuma migração encontrada.</p><?php else: ?>
          <div class="table-scroll"><table class="settings-table"><thead><tr><th>Migração</th><th>Status</th><th>Executada em (servidor)</th></tr></thead><tbody>
          <?php foreach ($migrations as $migration): ?>
            <tr><td class="migration-name"><strong><?= e($migration['description']) ?></strong><small><?= e($migration['version']) ?></small></td><td><span class="settings-pill <?= e(['applied'=>'good','pending'=>'warning','modified'=>'bad','missing'=>'bad'][$migration['state']]) ?>"><?= e(['applied'=>'Aplicada','pending'=>'Pendente','modified'=>'Alterada','missing'=>'Arquivo ausente'][$migration['state']]) ?></span></td><td><?= e($migration['applied_at'] ?? '—') ?></td></tr>
          <?php endforeach; ?>
          </tbody></table></div>
        <?php endif; ?>
        <form class="migration-action" method="post" data-confirm="Executar as migrações pendentes? Alterações DDL do MySQL podem não ser reversíveis automaticamente.">
          <input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="run_migrations">
          <label class="check-label"><input type="checkbox" name="backup_confirmed" value="1" required <?= ($pending === 0 || $conflicts > 0) ? 'disabled' : '' ?>> Tenho um backup recente do banco de dados.</label>
          <button type="submit" class="btn btn-primary" <?= ($pending === 0 || $conflicts > 0) ? 'disabled' : '' ?>>Executar migrações pendentes</button>
          <p class="settings-help">Somente arquivos confiáveis da pasta privada do repositório são executados. O histórico verifica a integridade e evita repetir versões concluídas. Não existe rollback automático de DDL.</p>
        </form>
      <?php endif; ?>
    </section>
  <?php endif; ?>
</main></body></html>
