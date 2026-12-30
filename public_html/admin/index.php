<?php
declare(strict_types=1);
require dirname(__DIR__,2) . '/private/portfolio/bootstrap.php';
require dirname(__DIR__,2) . '/private/portfolio/admin_layout.php';
security_headers();
start_session();

$notice = (string)($_SESSION['flash'] ?? '');
unset($_SESSION['flash']);
$error = '';
$ready = false;
$view = field($_GET, 'view');
if (!in_array($view,['dashboard','projects','project','messages'],true)) {
    $view = isset($_GET['edit']) ? 'project' : 'dashboard';
}
$editId = filter_var($_GET['edit'] ?? 0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
$projectRequested = isset($_GET['edit']);
$draft = ['id'=>0,'title'=>'','category'=>'web','description'=>'','technologies'=>'','code_url'=>'','live_url'=>'','image_url'=>'','status'=>'','sort_order'=>0,'published'=>1];
$projectMissing = false;
$projectFormValid = true;
$projects = [];
$messages = [];
$recentProjects = [];
$recentMessages = [];
$summary = ['total'=>null,'published'=>null,'drafts'=>null,'unread'=>null,'messages'=>null];
$databaseError = '';
$listError = '';
$total = 0;
$page = max(1,(int)(filter_var($_GET['page'] ?? 1,FILTER_VALIDATE_INT) ?: 1));
$pages = 1;
$perPage = 12;
$search = field($_GET,'q');
if (length($search)>120) $search='';
$categoryFilter = field($_GET,'category');
if (!in_array($categoryFilter,['web','sistemas','desktop'],true)) $categoryFilter='';
$publicationFilter = field($_GET,'publication');
if (!in_array($publicationFilter,['published','draft'],true)) $publicationFilter='';
$messageFilter = field($_GET,'status');
if (!in_array($messageFilter,['unread','read'],true)) $messageFilter='';

try {
    $settings = config();
    $ready = !empty($settings['admin_user']) && !empty($settings['admin_password_hash']) && password_get_info($settings['admin_password_hash'])['algoName'] !== 'unknown';
} catch (Throwable $ex) {
    error_log('Portfolio admin setup: ' . $ex->getMessage());
}
function redirect_admin(string $suffix = ''): void {
    header('Location: ./' . $suffix,true,303);
    exit;
}
function admin_flash(string $message,string $target): void {
    $_SESSION['flash']=$message;
    redirect_admin('?view='.$target);
}
function parse_project_draft(array $data): array {
    return [
        'id'=>field($data,'id'),
        'title'=>field($data,'title'),
        'category'=>field($data,'category'),
        'description'=>field($data,'description'),
        'technologies'=>field($data,'technologies'),
        'code_url'=>field($data,'code_url'),
        'live_url'=>field($data,'live_url'),
        'image_url'=>field($data,'image_url'),
        'status'=>field($data,'status'),
        'sort_order'=>field($data,'sort_order'),
        'published'=>field($data,'published')==='1'?1:0,
    ];
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $action = field($_POST,'action');
    if (!csrf_valid($_POST['csrf'] ?? null)) {
        http_response_code(403);
        $error = 'Sessão inválida. Atualize a página e tente novamente.';
    } elseif ($action === 'login' && $ready) {
        $attempts = (int)($_SESSION['login_attempts'] ?? 0);
        if ((int)($_SESSION['login_started'] ?? 0) < time()-300) {
            $attempts=0;
            $_SESSION['login_started']=time();
        }
        if ($attempts >= 5) {
            $error='Muitas tentativas. Aguarde cinco minutos.';
        } else {
            $_SESSION['login_attempts']=$attempts+1;
            $user=field($_POST,'username');
            $password=is_string($_POST['password'] ?? null)?$_POST['password']:'';
            if (strlen($password)<=512 && password_verify($password,$settings['admin_password_hash']) && hash_equals((string)$settings['admin_user'],$user)) {
                session_regenerate_id(true);
                $_SESSION=['admin'=>true,'admin_seen'=>time()];
                csrf_token();
                redirect_admin();
            }
            $error='Usuário ou senha inválidos.';
        }
    } elseif (!is_admin()) {
        http_response_code(403);
        $error='Faça login para continuar.';
    } elseif ($action === 'logout') {
        $_SESSION=[];
        $params=session_get_cookie_params();
        setcookie(session_name(),'', ['expires'=>time()-3600,'path'=>$params['path'],'domain'=>$params['domain'],'secure'=>$params['secure'],'httponly'=>true,'samesite'=>'Strict']);
        session_destroy();
        redirect_admin();
    } else {
        if ($action === 'save_project') {
            $view='project';
            $draft=parse_project_draft($_POST);
        } elseif (in_array($action,['delete_project','toggle_project'],true)) {
            $view='projects';
        } elseif (in_array($action,['read_message','unread_message','delete_message'],true)) {
            $view='messages';
        }
        try {
            $pdo=database();
            $id=filter_var($_POST['id'] ?? '',FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
            if ($id===false) throw new InvalidArgumentException('Identificador inválido.');
            if ($action === 'save_project') {
                $sort=filter_var($draft['sort_order'],FILTER_VALIDATE_INT,['options'=>['min_range'=>-100000,'max_range'=>100000]]);
                if ($draft['title']==='' || length($draft['title'])>120 || !in_array($draft['category'],['web','sistemas','desktop'],true) ||
                    $draft['description']==='' || length($draft['description'])>2000 || length($draft['technologies'])>250 ||
                    length($draft['status'])>100 || $sort===false || !valid_url($draft['code_url']) || !valid_url($draft['live_url']) || !valid_url($draft['image_url'])) {
                    throw new InvalidArgumentException('Confira os campos obrigatórios, tamanhos, ordem e links HTTP/HTTPS.');
                }
                $values=[$draft['title'],$draft['category'],$draft['description'],$draft['technologies'],$draft['code_url'],$draft['live_url'],$draft['image_url'],$draft['status'],$draft['published'],$sort];
                if ($id>0) {
                    $exists=$pdo->prepare('SELECT id FROM portfolio_projects WHERE id=?');
                    $exists->execute([$id]);
                    if ($exists->fetchColumn()===false) {
                        $projectMissing=true;
                        throw new InvalidArgumentException('O projeto não existe mais.');
                    }
                    $values[]=$id;
                    $stmt=$pdo->prepare('UPDATE portfolio_projects SET title=?,category=?,description=?,technologies=?,code_url=?,live_url=?,image_url=?,status=?,published=?,sort_order=? WHERE id=?');
                } else {
                    $stmt=$pdo->prepare('INSERT INTO portfolio_projects (title,category,description,technologies,code_url,live_url,image_url,status,published,sort_order) VALUES (?,?,?,?,?,?,?,?,?,?)');
                }
                $stmt->execute($values);
                admin_flash('Projeto salvo com sucesso.','projects');
            } elseif ($id>0 && in_array($action,['delete_project','toggle_project','read_message','unread_message','delete_message'],true)) {
                $queries=[
                    'delete_project'=>'DELETE FROM portfolio_projects WHERE id=?',
                    'toggle_project'=>'UPDATE portfolio_projects SET published=CASE WHEN published=1 THEN 0 ELSE 1 END WHERE id=?',
                    'read_message'=>'UPDATE portfolio_messages SET is_read=1 WHERE id=?',
                    'unread_message'=>'UPDATE portfolio_messages SET is_read=0 WHERE id=?',
                    'delete_message'=>'DELETE FROM portfolio_messages WHERE id=?',
                ];
                $pdo->prepare($queries[$action])->execute([$id]);
                admin_flash('Alteração concluída.',in_array($action,['delete_project','toggle_project'],true)?'projects':'messages');
            } else {
                throw new InvalidArgumentException('Operação inválida.');
            }
        } catch (InvalidArgumentException $ex) {
            $error=$ex->getMessage();
        } catch (Throwable $ex) {
            error_log('Portfolio admin operation: '.$ex->getMessage());
            $error='Não foi possível concluir a operação. Confira a configuração e tente novamente.';
        }
    }
}

$authenticated=is_admin();
$csrf=csrf_token();
if ($authenticated) {
    try {
        $pdo=database();
    } catch (Throwable $ex) {
        error_log('Portfolio admin database: '.$ex->getMessage());
        $pdo=null;
        $databaseError='Não foi possível conectar ao banco de dados. Verifique a aba Database em Configurações.';
    }
    if ($pdo !== null) {
        try {
            $row=$pdo->query('SELECT COUNT(*) AS total, COALESCE(SUM(is_read=0),0) AS unread FROM portfolio_messages')->fetch();
            $summary['messages']=(int)$row['total'];
            $summary['unread']=(int)$row['unread'];
        } catch (Throwable $ex) { error_log('Portfolio admin message summary: '.$ex->getMessage()); }
        try {
            if ($view==='dashboard') {
                $row=$pdo->query('SELECT COUNT(*) AS total, COALESCE(SUM(published=1),0) AS published FROM portfolio_projects')->fetch();
                $summary['total']=(int)$row['total'];
                $summary['published']=(int)$row['published'];
                $summary['drafts']=$summary['total']-$summary['published'];
                $recentProjects=$pdo->query('SELECT id,title,category,published,created_at FROM portfolio_projects ORDER BY created_at DESC,id DESC LIMIT 5')->fetchAll();
            } elseif ($view==='projects') {
                $conditions=[];$parameters=[];
                if ($search!=='') {$conditions[]='(title LIKE ? OR description LIKE ? OR technologies LIKE ?)';$pattern='%'.$search.'%';array_push($parameters,$pattern,$pattern,$pattern);}
                if ($categoryFilter!=='') {$conditions[]='category=?';$parameters[]=$categoryFilter;}
                if ($publicationFilter!=='') {$conditions[]='published=?';$parameters[]=$publicationFilter==='published'?1:0;}
                $where=$conditions?' WHERE '.implode(' AND ',$conditions):'';
                $stmt=$pdo->prepare('SELECT COUNT(*) FROM portfolio_projects'.$where);$stmt->execute($parameters);$total=(int)$stmt->fetchColumn();
                $pages=max(1,(int)ceil($total/$perPage));$page=min($pages,$page);$offset=($page-1)*$perPage;
                $stmt=$pdo->prepare('SELECT id,title,category,technologies,published,sort_order,status FROM portfolio_projects'.$where.' ORDER BY sort_order ASC,id DESC LIMIT '.$perPage.' OFFSET '.$offset);
                $stmt->execute($parameters);$projects=$stmt->fetchAll();
            } elseif ($view==='project' && !((($_SERVER['REQUEST_METHOD'] ?? 'GET')==='POST') && field($_POST,'action')==='save_project')) {
                if ($projectRequested) {
                    if ($editId===false || $editId<1) {$projectMissing=true;}
                    else {
                        $stmt=$pdo->prepare('SELECT * FROM portfolio_projects WHERE id=?');$stmt->execute([$editId]);$row=$stmt->fetch();
                        if ($row) $draft=$row;
                        else $projectMissing=true;
                    }
                } else {
                    $draft['sort_order']=(int)$pdo->query('SELECT COALESCE(MAX(sort_order),0) FROM portfolio_projects')->fetchColumn()+10;
                    $draft['sort_order']=min(100000,$draft['sort_order']);
                }
            } elseif ($view==='messages') {
                $conditions=[];$parameters=[];
                if ($search!=='') {$conditions[]='(name LIKE ? OR email LIKE ? OR subject LIKE ? OR message LIKE ?)';$pattern='%'.$search.'%';array_push($parameters,$pattern,$pattern,$pattern,$pattern);}
                if ($messageFilter!=='') {$conditions[]='is_read=?';$parameters[]=$messageFilter==='read'?1:0;}
                $where=$conditions?' WHERE '.implode(' AND ',$conditions):'';
                $stmt=$pdo->prepare('SELECT COUNT(*) FROM portfolio_messages'.$where);$stmt->execute($parameters);$total=(int)$stmt->fetchColumn();
                $pages=max(1,(int)ceil($total/$perPage));$page=min($pages,$page);$offset=($page-1)*$perPage;
                $stmt=$pdo->prepare('SELECT * FROM portfolio_messages'.$where.' ORDER BY created_at DESC,id DESC LIMIT '.$perPage.' OFFSET '.$offset);
                $stmt->execute($parameters);$messages=$stmt->fetchAll();
            }
        } catch (Throwable $ex) {
            error_log('Portfolio admin page: '.$ex->getMessage());
            $listError='Não foi possível carregar o conteúdo desta seção. Verifique a estrutura do banco em Configurações.';
            if ($view==='project') $projectFormValid=false;
        }
        if ($view==='dashboard') {
            try {$recentMessages=$pdo->query('SELECT id,name,subject,is_read,created_at FROM portfolio_messages ORDER BY created_at DESC,id DESC LIMIT 5')->fetchAll();}
            catch (Throwable $ex) {error_log('Portfolio admin recent messages: '.$ex->getMessage());}
        }
    }
}
if (!$authenticated):
?>
<!DOCTYPE html><html lang="pt-BR"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Acesso · Miguel Almeida</title><link rel="icon" href="../api/branding.php?asset=favicon" data-brand-favicon><link rel="stylesheet" href="../assets/style.css"><link rel="stylesheet" href="../assets/admin.css?v=2"><link rel="stylesheet" href="../assets/admin-ui.css?v=1"><script defer src="../assets/branding.js"></script></head>
<body class="admin-body admin-v2"><main class="login-screen"><a href="../" class="admin-brand login-brand" data-brand-logo aria-label="Ver portfólio"><span class="logo-mark">m<span>.</span></span><span>Miguel Almeida</span></a><section class="login-card"><h1>Entrar no painel</h1><p>Acesse a administração do seu portfólio.</p>
<?php if($error): ?><p class="admin-alert error" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if(!$ready): ?><p class="admin-alert error">A instalação ainda não está concluída. Configure o banco de dados e o hash da senha conforme o README.</p><?php else: ?>
<form method="post" class="admin-form"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="login"><label>Usuário<input name="username" autocomplete="username" required maxlength="120"></label><label>Senha<input type="password" name="password" autocomplete="current-password" required maxlength="512"></label><button class="btn btn-primary" type="submit">Entrar no painel ↗</button></form>
<?php endif; ?><a class="text-link" href="../">← Voltar ao portfólio</a></section></main></body></html>
<?php
exit;
endif;
$label=['dashboard'=>'Dashboard','projects'=>'Projetos','project'=>(int)$draft['id']>0?'Editar projeto':'Novo projeto','messages'=>'Mensagens'][$view];
admin_navigation_start($view==='project'?'projects':$view,$label,$csrf,$summary['unread']);
if ($notice): ?><p class="admin-alert" role="status"><?= e($notice) ?></p><?php endif;
if ($error): ?><p class="admin-alert error" role="alert"><?= e($error) ?></p><?php endif;
if ($databaseError||$listError): ?><p class="admin-alert error" role="alert"><?= e($databaseError?:$listError) ?> <a href="settings.php?tab=database">Abrir Database ↗</a></p><?php endif;
?>
<?php if ($view==='dashboard'): ?>
<header class="workspace-heading">
  <div><h1>Dashboard</h1><p>Olá, Miguel. Acompanhe o conteúdo do seu portfólio em um só lugar.</p></div>
  <a href="index.php?view=project" class="btn btn-primary"><span aria-hidden="true">＋</span> Novo projeto</a>
</header>
<section class="dashboard-metrics" aria-label="Resumo do portfólio">
  <?php foreach ([
    ['Projetos',$summary['total'],'index.php?view=projects','Ver projetos','▦'],
    ['Publicados',$summary['published'],'index.php?view=projects&publication=published','Ver publicados','✓'],
    ['Rascunhos',$summary['drafts'],'index.php?view=projects&publication=draft','Ver rascunhos','◫'],
    ['Mensagens não lidas',$summary['unread'],'index.php?view=messages&status=unread','Abrir caixa de entrada','✉'],
  ] as [$metric,$value,$url,$link,$symbol]): ?>
  <article class="metric-card"><div class="metric-top"><span><?= e($metric) ?></span><span class="metric-icon" aria-hidden="true"><?= e($symbol) ?></span></div><strong><?= $value===null?'—':e($value) ?></strong><a href="<?= e($url) ?>"><?= e($link) ?> <span aria-hidden="true">↗</span></a></article>
  <?php endforeach; ?>
</section>
<div class="dashboard-columns">
  <section class="workspace-panel recent-panel">
    <div class="panel-header"><div><h2>Projetos recentes</h2><p>Últimos projetos cadastrados.</p></div><a href="index.php?view=projects" class="panel-link">Ver todos ↗</a></div>
    <?php if($summary['total']===null || $listError): ?><p class="empty-state">Conteúdo indisponível. Verifique a conexão e as tabelas.</p>
    <?php elseif(!$recentProjects): ?><div class="empty-state"><strong>Nenhum projeto ainda</strong><p>Cadastre seu primeiro trabalho para exibi-lo no portfólio.</p><a href="index.php?view=project" class="btn btn-primary">Cadastrar projeto</a></div>
    <?php else: ?><div class="recent-list">
      <?php foreach($recentProjects as $p): ?><a class="recent-row" href="index.php?view=project&amp;edit=<?= e($p['id']) ?>"><span class="project-avatar" aria-hidden="true"><?= e(['web'=>'WEB','sistemas'=>'SYS','desktop'=>'APP'][$p['category']]??'PRJ') ?></span><span class="recent-copy"><strong><?= e($p['title']) ?></strong><small><?= e(admin_category($p['category'])) ?></small></span><?php admin_project_badge($p); ?><span class="row-arrow" aria-hidden="true">↗</span></a><?php endforeach; ?>
    </div><?php endif; ?>
  </section>
  <section class="workspace-panel recent-panel">
    <div class="panel-header"><div><h2>Últimas mensagens</h2><p>Contatos enviados pelo site.</p></div><a href="index.php?view=messages" class="panel-link">Ver todas ↗</a></div>
    <?php if($summary['messages']===null): ?><p class="empty-state">Caixa de entrada indisponível.</p>
    <?php elseif(!$recentMessages): ?><div class="empty-state"><span class="empty-symbol" aria-hidden="true">✉</span><strong><?= $summary['messages']>0?'Não foi possível carregar os contatos recentes.':'Caixa de entrada vazia' ?></strong><p><?= $summary['messages']>0?'Tente abrir a página de mensagens.':'As novas mensagens do formulário aparecerão aqui.' ?></p><a class="panel-link" href="index.php?view=messages">Abrir mensagens ↗</a></div>
    <?php else: ?><div class="recent-list">
      <?php foreach($recentMessages as $m): ?><a class="recent-row message-row" href="index.php?view=messages&amp;q=<?= e(urlencode((string)$m['subject'])) ?>"><span class="message-indicator <?= (int)$m['is_read']===0?'unread':'' ?>" aria-hidden="true"></span><span class="recent-copy"><strong><?= e($m['subject']) ?></strong><small><?= e($m['name']) ?> · <?= (int)$m['is_read']===0?'Nova':'Lida' ?></small></span><span class="row-arrow" aria-hidden="true">↗</span></a><?php endforeach; ?>
    </div><?php endif; ?>
  </section>
</div>
<section class="workspace-panel quick-panel"><div><h2>Gerenciar conteúdo</h2><p>Textos, experiências, habilidades, currículo e certificados.</p></div><a href="cms.php" class="btn btn-outline">Abrir conteúdo ↗</a></section>
<section class="workspace-panel quick-panel"><div><h2>Analytics do portfólio</h2><p>Consulte visualizações e sessões registradas por dia.</p></div><a href="analytics.php" class="btn btn-outline">Ver Analytics ↗</a></section>
<section class="workspace-panel quick-panel"><div><h2>Configurações do site</h2><p>Atualize a identidade visual e acompanhe a saúde do banco de dados.</p></div><a href="settings.php" class="btn btn-outline">Abrir configurações ↗</a></section>

<?php elseif ($view==='projects'): ?>
<header class="workspace-heading"><div><h1>Projetos</h1><p>Gerencie, organize e publique os trabalhos do seu portfólio.</p></div><a href="index.php?view=project" class="btn btn-primary"><span aria-hidden="true">＋</span> Novo projeto</a></header>
<section class="workspace-panel">
  <div class="panel-header"><div><h2>Projetos cadastrados</h2><p><?= $databaseError||$listError?'Não foi possível consultar os projetos.':e($total).' '.($total===1?'projeto encontrado':'projetos encontrados') ?></p></div></div>
  <form class="filter-form" method="get" action="index.php"><input type="hidden" name="view" value="projects">
    <label>Buscar<input name="q" type="search" value="<?= e($search) ?>" maxlength="120" placeholder="Nome, descrição ou tecnologia"></label>
    <label>Categoria<select name="category"><option value="">Todas</option><?php foreach(['web'=>'Aplicação web','sistemas'=>'Sistema','desktop'=>'Desktop'] as $key=>$name): ?><option value="<?= e($key) ?>" <?= $categoryFilter===$key?'selected':'' ?>><?= e($name) ?></option><?php endforeach; ?></select></label>
    <label>Publicação<select name="publication"><option value="">Todas</option><option value="published" <?= $publicationFilter==='published'?'selected':'' ?>>Publicados</option><option value="draft" <?= $publicationFilter==='draft'?'selected':'' ?>>Rascunhos</option></select></label>
    <button class="btn btn-outline" type="submit">Filtrar</button>
    <?php if($search!==''||$categoryFilter!==''||$publicationFilter!==''): ?><a href="index.php?view=projects" class="panel-link filter-clear">Limpar</a><?php endif; ?>
  </form>
  <?php if ($databaseError||$listError): ?>
    <p class="empty-state">Os dados dos projetos estão indisponíveis neste momento.</p>
  <?php elseif (!$projects): ?>
    <div class="empty-state"><span class="empty-symbol" aria-hidden="true">▦</span><strong><?= $search!==''||$categoryFilter!==''||$publicationFilter!==''?'Nenhum resultado para os filtros':'Nenhum projeto cadastrado' ?></strong><p><?= $search!==''||$categoryFilter!==''||$publicationFilter!==''?'Ajuste a busca ou limpe os filtros.':'Adicione seu primeiro projeto para começar.' ?></p></div>
  <?php else: ?>
    <div class="table-scroll project-table-wrap"><table class="project-table"><thead><tr><th scope="col">Projeto</th><th scope="col">Categoria</th><th scope="col">Ordem</th><th scope="col">Visibilidade</th><th scope="col">Ações</th></tr></thead><tbody>
      <?php foreach($projects as $p): ?><tr>
        <td><div class="project-cell"><span class="project-avatar" aria-hidden="true"><?= e(['web'=>'WEB','sistemas'=>'SYS','desktop'=>'APP'][$p['category']]??'PRJ') ?></span><div><a class="project-name" href="index.php?view=project&amp;edit=<?= e($p['id']) ?>"><?= e($p['title']) ?></a><?php if($p['technologies']!==''): ?><small><?= e($p['technologies']) ?></small><?php endif; ?></div></div></td>
        <td><?= e(admin_category($p['category'])) ?></td><td class="order-cell"><?= e($p['sort_order']) ?></td><td><?php admin_project_badge($p); ?></td>
        <td><div class="action-group"><a class="action-btn" href="index.php?view=project&amp;edit=<?= e($p['id']) ?>">Editar</a>
          <form method="post" action="index.php?view=projects"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="toggle_project"><input type="hidden" name="id" value="<?= e($p['id']) ?>"><button type="submit" class="action-btn"><?= (int)$p['published']===1?'Ocultar':'Publicar' ?></button></form>
          <form method="post" action="index.php?view=projects" data-confirm="Excluir este projeto permanentemente?"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="delete_project"><input type="hidden" name="id" value="<?= e($p['id']) ?>"><button type="submit" class="action-btn action-danger">Excluir</button></form>
        </div></td>
      </tr><?php endforeach; ?>
    </tbody></table></div>
    <?php admin_pagination('projects',$page,$pages,['q'=>$search,'category'=>$categoryFilter,'publication'=>$publicationFilter]); ?>
  <?php endif; ?>
</section>

<?php elseif ($view==='project'): ?>
<header class="workspace-heading"><div><a href="index.php?view=projects" class="breadcrumb-link">← Projetos</a><h1><?= (int)$draft['id']>0?'Editar projeto':'Novo projeto' ?></h1><p><?= (int)$draft['id']>0?'Atualize as informações do trabalho.':'Preencha as informações para cadastrar um trabalho no portfólio.' ?></p></div><a href="index.php?view=projects" class="btn btn-outline">Voltar à lista</a></header>
<?php if($projectMissing): ?><div class="workspace-panel empty-state"><strong>Projeto não encontrado</strong><p>O registro pode ter sido removido.</p><a class="btn btn-outline" href="index.php?view=projects">Voltar aos projetos</a></div>
<?php elseif($databaseError||!$projectFormValid): ?><div class="workspace-panel empty-state"><strong>Formulário indisponível</strong><p>Recupere a conexão e tente novamente.</p><a href="settings.php?tab=database" class="btn btn-outline">Verificar Database</a></div>
<?php else: ?>
<form method="post" action="index.php?view=project" class="project-editor"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="save_project"><input type="hidden" name="id" value="<?= e($draft['id']) ?>">
  <div class="editor-main">
    <section class="workspace-panel editor-section"><div class="panel-header"><div><h2>Informações do projeto</h2><p>Título, categoria e descrição exibidos no portfólio.</p></div></div>
      <div class="admin-form">
        <div class="form-row"><label>Título<input name="title" required maxlength="120" value="<?= e($draft['title']) ?>" placeholder="Nome do projeto"></label><label>Categoria<select name="category"><?php foreach(['web'=>'Aplicação web','sistemas'=>'Sistema','desktop'=>'Desktop'] as $key=>$name): ?><option value="<?= e($key) ?>" <?= $draft['category']===$key?'selected':'' ?>><?= e($name) ?></option><?php endforeach; ?></select></label></div>
        <label>Descrição<textarea name="description" rows="5" required maxlength="2000" placeholder="Descreva o objetivo e sua atuação no projeto."><?= e($draft['description']) ?></textarea></label>
        <label>Tecnologias <span class="field-note">Separe as tecnologias por vírgula.</span><input name="technologies" maxlength="250" value="<?= e($draft['technologies']) ?>" placeholder="React, TypeScript, MySQL"></label>
      </div>
    </section>
    <section class="workspace-panel editor-section"><div class="panel-header"><div><h2>Links e imagem</h2><p>Informações opcionais para complementar o projeto.</p></div></div>
      <div class="admin-form">
        <div class="form-row"><label>Link do repositório<input type="url" name="code_url" maxlength="500" value="<?= e($draft['code_url']) ?>" placeholder="https://github.com/..."></label><label>Link do projeto<input type="url" name="live_url" maxlength="500" value="<?= e($draft['live_url']) ?>" placeholder="https://..."></label></div>
        <label>URL da imagem<input type="url" name="image_url" maxlength="500" value="<?= e($draft['image_url']) ?>" placeholder="https://..."></label>
      </div>
    </section>
  </div>
  <aside class="editor-side">
    <section class="workspace-panel editor-section"><div class="panel-header"><div><h2>Publicação</h2><p>Controle a visibilidade e a ordem do projeto.</p></div></div>
      <div class="admin-form">
        <label>Status do projeto<input name="status" maxlength="100" value="<?= e($draft['status']) ?>" placeholder="Ex.: Em produção"></label>
        <label>Ordem de exibição<input type="number" name="sort_order" required min="-100000" max="100000" value="<?= e($draft['sort_order']) ?>"><span class="field-note">O menor número aparece primeiro.</span></label>
        <label class="publish-checkbox check-label"><input type="checkbox" name="published" value="1" <?= (int)$draft['published']===1?'checked':'' ?>><span>Mostrar no site<small>Desmarque para salvar como rascunho.</small></span></label>
        <button class="btn btn-primary" type="submit">Salvar projeto</button><a class="btn btn-outline" href="index.php?view=projects">Cancelar</a>
      </div>
    </section>
  </aside>
</form>
<?php endif; ?>

<?php elseif ($view==='messages'): ?>
<header class="workspace-heading"><div><h1>Mensagens</h1><p><?= $summary['unread']===null?'Acompanhe os contatos recebidos pelo formulário.':e($summary['unread']).' '.($summary['unread']===1?'mensagem não lida':'mensagens não lidas').' na caixa de entrada.' ?></p></div><a href="../#contato" target="_blank" rel="noopener" class="btn btn-outline">Ver formulário ↗</a></header>
<section class="workspace-panel">
  <div class="panel-header"><div><h2>Caixa de entrada</h2><p><?= $databaseError||$listError?'Não foi possível consultar as mensagens.':e($total).' '.($total===1?'mensagem encontrada':'mensagens encontradas') ?></p></div></div>
  <form class="filter-form message-filter" method="get" action="index.php"><input type="hidden" name="view" value="messages">
    <label>Buscar<input name="q" type="search" value="<?= e($search) ?>" maxlength="120" placeholder="Nome, assunto, e-mail ou mensagem"></label>
    <label>Status<select name="status"><option value="">Todas</option><option value="unread" <?= $messageFilter==='unread'?'selected':'' ?>>Não lidas</option><option value="read" <?= $messageFilter==='read'?'selected':'' ?>>Lidas</option></select></label>
    <button class="btn btn-outline" type="submit">Filtrar</button><?php if($search!==''||$messageFilter!==''): ?><a href="index.php?view=messages" class="panel-link filter-clear">Limpar</a><?php endif; ?>
  </form>
  <?php if($databaseError||$listError): ?><p class="empty-state">A caixa de entrada está indisponível.</p>
  <?php elseif(!$messages): ?><div class="empty-state"><span class="empty-symbol" aria-hidden="true">✉</span><strong><?= $search!==''||$messageFilter!==''?'Nenhuma mensagem encontrada':'Nenhuma mensagem recebida' ?></strong><p><?= $search!==''||$messageFilter!==''?'Ajuste os filtros da busca.':'Quando alguém enviar o formulário de contato, a mensagem aparecerá aqui.' ?></p></div>
  <?php else: ?><div class="inbox-list">
    <?php foreach($messages as $m): ?><article class="inbox-card <?= (int)$m['is_read']===0?'unread':'' ?>">
      <div class="inbox-card-header"><div><span class="status-badge <?= (int)$m['is_read']===0?'status-live':'status-draft' ?>"><span aria-hidden="true"></span><?= (int)$m['is_read']===0?'Não lida':'Lida' ?></span><h3><?= e($m['subject']) ?></h3><p><?= e($m['name']) ?> · <?= e($m['email']) ?></p></div><time><?= e($m['created_at']) ?> (servidor)</time></div>
      <p class="message-content"><?= e($m['message']) ?></p>
      <div class="action-group inbox-actions">
        <a class="action-btn" href="mailto:<?= e(rawurlencode($m['email'])) ?>?subject=<?= e(rawurlencode('Re: '.$m['subject'])) ?>">Responder ↗</a>
        <form method="post" action="index.php?view=messages"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="<?= (int)$m['is_read']===0?'read_message':'unread_message' ?>"><input type="hidden" name="id" value="<?= e($m['id']) ?>"><button type="submit" class="action-btn"><?= (int)$m['is_read']===0?'Marcar como lida':'Marcar como não lida' ?></button></form>
        <form method="post" action="index.php?view=messages" data-confirm="Excluir esta mensagem permanentemente?"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="delete_message"><input type="hidden" name="id" value="<?= e($m['id']) ?>"><button type="submit" class="action-btn action-danger">Excluir</button></form>
      </div>
    </article><?php endforeach; ?>
  </div><?php admin_pagination('messages',$page,$pages,['q'=>$search,'status'=>$messageFilter]); ?><?php endif; ?>
</section>
<?php endif; admin_navigation_end(); ?>
