<?php
declare(strict_types=1);

function admin_route(string $view,array $query=[]): string {
    $paths=['dashboard'=>'./','projects'=>'projetos','project'=>array_key_exists('edit',$query)?'editar-projeto':'novo-projeto','messages'=>'mensagens','cms'=>'conteudo','analytics'=>'analytics','settings'=>'configuracoes'];
    $path=$paths[$view]??'./';
    $query=array_filter($query,static fn($v):bool=>is_scalar($v)&&$v!==''&&$v!==null);
    return $path.($query?'?'.http_build_query($query):'');
}
/** Redirect old administrative GET bookmarks only; cached POST forms still work. */
function admin_legacy_redirect(string $target,bool $force=false): void {
    if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET')return;
    $path=(string)parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH);
    if($force||str_ends_with($path,'.php')){header('Location: '.$target,true,302);exit;}
}
function admin_navigation_start(string $active, string $title, string $csrf, ?int $unread = null, bool $settings = false): void {
    $navigation = [
        'dashboard' => ['./','Dashboard','⌂'],
        'projects' => ['projetos','Projetos','▦'],
        'messages' => ['mensagens','Mensagens','✉︎'],
        'cms' => ['conteudo','Conteúdo','≡'],
        'analytics' => ['analytics','Analytics','▥'],
        'settings' => ['configuracoes','Configurações','⚙︎'],
    ];
    ?>
<!DOCTYPE html>
<html lang="pt-BR"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex,nofollow"><meta name="color-scheme" content="dark">
<title><?= e($title) ?> · Miguel Almeida</title>
<link rel="icon" href="../api/branding?asset=favicon" data-brand-favicon>
<link rel="stylesheet" href="../assets/style.css"><link rel="stylesheet" href="../assets/admin.css?v=2"><link rel="stylesheet" href="../assets/admin-ui.css?v=2"><link rel="stylesheet" href="../assets/cms-admin.css?v=1">
<?php if ($settings): ?><link rel="stylesheet" href="../assets/settings.css"><?php endif; ?>
<link rel="stylesheet" href="../assets/project-image.css?v=1">
<script defer src="../assets/admin.js"></script><script defer src="../assets/branding.js?v=2"></script><script defer src="../assets/project-image.js?v=1"></script>
</head>
<body class="admin-body admin-v2">
<a href="#admin-content" class="skip-link">Pular para o conteúdo</a>
<div class="admin-app">
  <aside class="admin-sidebar" aria-label="Menu administrativo">
    <a href="./" class="admin-brand" data-brand-logo aria-label="Dashboard, Miguel Almeida"><span class="logo-mark">m<span>.</span></span><span class="admin-brand-name">Miguel Almeida<small>Administração</small></span></a>
    <nav class="admin-nav" aria-label="Navegação principal">
      <?php foreach ($navigation as $key => [$url,$label,$symbol]): ?>
        <a href="<?= e($url) ?>" <?= $active === $key ? 'class="active" aria-current="page"' : '' ?>><span class="admin-nav-icon" aria-hidden="true"><?= e($symbol) ?></span><span class="admin-nav-label"><?= e($label) ?></span><?php if ($key === 'messages' && $unread !== null && $unread > 0): ?><span class="nav-count"><?= e($unread) ?></span><?php endif; ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="sidebar-bottom">
      <a href="../" class="sidebar-site" target="_blank" rel="noopener"><span>Ver site</span><span aria-hidden="true">↗</span></a>
      <div class="sidebar-account"><span class="account-initials" aria-hidden="true">MA</span><div><strong>Miguel Almeida</strong><small>Administrador</small></div></div>
      <form method="post" action="./" class="sidebar-logout"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="logout"><button type="submit">Sair <span aria-hidden="true">↗</span></button></form>
    </div>
  </aside>
  <main id="admin-content" class="admin-workspace"><div class="admin-content">
<?php
}

function admin_navigation_end(): void {
    echo '</div></main></div></body></html>';
}

function admin_pagination(string $view, int $page, int $pages, array $filters = []): void {
    if ($pages <= 1) return;
    $url = static fn(int $value): string => admin_route($view,array_merge($filters,['page'=>$value]));
    ?>
    <nav class="admin-pagination" aria-label="Paginação">
      <?php if ($page > 1): ?><a class="btn btn-outline" href="<?= e($url($page-1)) ?>">← Anterior</a><?php else: ?><span></span><?php endif; ?>
      <span>Página <?= e($page) ?> de <?= e($pages) ?></span>
      <?php if ($page < $pages): ?><a class="btn btn-outline" href="<?= e($url($page+1)) ?>">Próxima →</a><?php endif; ?>
    </nav>
    <?php
}

function admin_category(string $category): string {
    return ['web'=>'Aplicação web','sistemas'=>'Sistema','desktop'=>'Desktop'][$category] ?? $category;
}

function admin_project_badge(array $project): void {
    $published = (int)$project['published'] === 1;
    ?><span class="status-badge <?= $published ? 'status-live' : 'status-draft' ?>"><span aria-hidden="true"></span><?= $published ? 'Publicado' : 'Rascunho' ?></span><?php
}
