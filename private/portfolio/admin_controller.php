<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/admin_layout.php';
require __DIR__ . '/project_images.php';
security_headers();
start_session();

$notice = (string)($_SESSION['flash'] ?? '');
unset($_SESSION['flash']);
$error = '';
$ready = false;
$view = $routeView === 'dashboard' ? field($_GET, 'view') : $routeView;
if (!in_array($view,['dashboard','projects','project','messages'],true)) {
    $view = isset($_GET['edit']) ? 'project' : 'dashboard';
}
$editId = filter_var($_GET['edit'] ?? 0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
$projectRequested = isset($_GET['edit']) || ($view==='project'&&str_ends_with((string)parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH),'/editar-projeto'));
if (($_SERVER['REQUEST_METHOD']??'GET')==='GET') {
    $legacy = $routeView==='dashboard' && (isset($_GET['view'])||isset($_GET['edit']));
    $target = admin_route($view, $view==='project'&&$projectRequested ? ['edit'=>($editId?:0)] : array_intersect_key($_GET,array_flip(['q','category','publication','status','page'])));
    admin_legacy_redirect($target,$legacy);
}
$imageMode='none';$imageReady=false;$existingImage='';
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
    header('Location: ' . ($suffix!==''?$suffix:'./'),true,303);
    exit;
}
function admin_flash(string $message,string $target): void {
    $_SESSION['flash']=$message;
    redirect_admin(admin_route($target));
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
    if ($_POST===[] && (int)($_SERVER['CONTENT_LENGTH']??0)>0) {
        http_response_code(413);
        $error='O arquivo excedeu o limite de upload da hospedagem. Selecione uma imagem menor e tente novamente.';
    } elseif (!csrf_valid($_POST['csrf'] ?? null)) {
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
            $imageMode=field($_POST,'image_mode')?:'keep';
            if(in_array($imageMode,['upload','none'],true))$draft['image_url']='';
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
                project_save($pdo,$id,$draft,$sort,$imageMode,is_array($_FILES['image']??null)?$_FILES['image']:null);
                admin_flash('Projeto salvo com sucesso.','projects');
            } elseif ($id>0 && in_array($action,['delete_project','toggle_project','read_message','unread_message','delete_message'],true)) {
                $queries=[
                    'delete_project'=>'DELETE FROM portfolio_projects WHERE id=?',
                    'toggle_project'=>'UPDATE portfolio_projects SET published=CASE WHEN published=1 THEN 0 ELSE 1 END WHERE id=?',
                    'read_message'=>'UPDATE portfolio_messages SET is_read=1 WHERE id=?',
                    'unread_message'=>'UPDATE portfolio_messages SET is_read=0 WHERE id=?',
                    'delete_message'=>'DELETE FROM portfolio_messages WHERE id=?',
                ];
                if($action==='delete_project')project_delete($pdo,$id);else $pdo->prepare($queries[$action])->execute([$id]);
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
        if ($view==='project') {
            try {
                $imageReady=project_images_ready($pdo);
                if($imageReady&&(int)$draft['id']>0)$existingImage=project_image_get($pdo,(int)$draft['id']);
                if(!project_image_available($existingImage))$existingImage='';
            }catch(Throwable $ex){error_log('Portfolio project image editor: '.$ex->getMessage());$imageReady=false;}
            if(!(($_SERVER['REQUEST_METHOD']??'GET')==='POST'&&field($_POST,'action')==='save_project'))$imageMode=$existingImage!==''?'upload':($draft['image_url']!==''?'link':'none');
            if(!in_array($imageMode,['upload','link','none'],true))$imageMode=$existingImage!==''?'upload':($draft['image_url']!==''?'link':'none');
        }
        if ($view==='dashboard') {
            try {$recentMessages=$pdo->query('SELECT id,name,subject,is_read,created_at FROM portfolio_messages ORDER BY created_at DESC,id DESC LIMIT 5')->fetchAll();}
            catch (Throwable $ex) {error_log('Portfolio admin recent messages: '.$ex->getMessage());}
        }
    }
}
if (!$authenticated):
?>
<!DOCTYPE html><html lang="pt-BR"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Acesso · Miguel Almeida</title><link rel="icon" href="../api/branding?asset=favicon" data-brand-favicon><link rel="stylesheet" href="../assets/style.css"><link rel="stylesheet" href="../assets/admin.css?v=2"><link rel="stylesheet" href="../assets/admin-ui.css?v=1"><script defer src="../assets/branding.js?v=2"></script></head>
<body class="admin-body admin-v2"><main class="login-screen"><a href="../" class="admin-brand login-brand" data-brand-logo aria-label="Ver portfólio"><span class="logo-mark">m<span>.</span></span><span>Miguel Almeida</span></a><section class="login-card"><h1>Entrar no painel</h1><p>Acesse a administração do seu portfólio.</p>
<?php if($error): ?><p class="admin-alert error" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if(!$ready): ?><p class="admin-alert error">A instalação ainda não está concluída. Configure o banco de dados e o hash da senha conforme o README.</p><?php else: ?>
<form method="post" action="./" class="admin-form"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="login"><label>Usuário<input name="username" autocomplete="username" required maxlength="120"></label><label>Senha<input type="password" name="password" autocomplete="current-password" required maxlength="512"></label><button class="btn btn-primary" type="submit">Entrar no painel ↗</button></form>
<?php endif; ?><a class="text-link" href="../">← Voltar ao portfólio</a></section></main></body></html>
<?php
exit;
endif;
$label=['dashboard'=>'Dashboard','projects'=>'Projetos','project'=>(int)$draft['id']>0?'Editar projeto':'Novo projeto','messages'=>'Mensagens'][$view];
admin_navigation_start($view==='project'?'projects':$view,$label,$csrf,$summary['unread']);
if ($notice): ?><p class="admin-alert" role="status"><?= e($notice) ?></p><?php endif;
if ($error): ?><p class="admin-alert error" role="alert"><?= e($error) ?></p><?php endif;
if ($databaseError||$listError): ?><p class="admin-alert error" role="alert"><?= e($databaseError?:$listError) ?> <a href="configuracoes?tab=database">Abrir Database ↗</a></p><?php endif;
?>
<?php require __DIR__ . '/admin_views/' . $view . '.php'; admin_navigation_end(); ?>
