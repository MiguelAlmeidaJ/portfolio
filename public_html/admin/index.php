<?php
declare(strict_types=1);
require dirname(__DIR__,2) . '/private/portfolio/bootstrap.php';
security_headers();
start_session();
$notice = '';
$error = '';
$projects = [];
$messages = [];
$editing = null;
$ready = false;
try {
    $settings = config();
    $ready = !empty($settings['admin_user']) && !empty($settings['admin_password_hash']) && password_get_info($settings['admin_password_hash'])['algoName'] !== 'unknown';
} catch (Throwable $ex) {
    error_log('Portfolio admin setup: ' . $ex->getMessage());
}
function redirect_admin(string $suffix = ''): void {
    header('Location: ./'.$suffix, true, 303);
    exit;
}
function flash(string $message): void {
    $_SESSION['flash'] = $message;
    redirect_admin();
}
$notice = (string)($_SESSION['flash'] ?? '');
unset($_SESSION['flash']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = field($_POST,'action');
    if (!csrf_valid($_POST['csrf'] ?? null)) {
        http_response_code(403);
        $error = 'Sessão inválida. Atualize a página e tente novamente.';
    } elseif ($action === 'login' && $ready) {
        // Limita tentativas dentro da sessão; recomenda-se proteção adicional na hospedagem.
        $attempts = (int)($_SESSION['login_attempts'] ?? 0);
        if ((int)($_SESSION['login_started'] ?? 0) < time()-300) {
            $attempts = 0;
            $_SESSION['login_started'] = time();
        }
        if ($attempts >= 5) {
            $error='Muitas tentativas. Aguarde cinco minutos.';
        } else {
            $_SESSION['login_attempts']=$attempts+1;
            $user=field($_POST,'username');
            $password=is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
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
        $error = 'Faça login para continuar.';
    } elseif ($action === 'logout') {
        $_SESSION=[];
        $params=session_get_cookie_params();
        setcookie(session_name(),'', ['expires'=>time()-3600,'path'=>$params['path'],'domain'=>$params['domain'],'secure'=>$params['secure'],'httponly'=>true,'samesite'=>'Strict']);
        session_destroy();
        redirect_admin();
    } else {
        try {
            $pdo=database();
            $id=filter_var($_POST['id'] ?? 0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
            if ($id===false) throw new InvalidArgumentException('Identificador inválido.');
            if ($action==='save_project') {
                $title=field($_POST,'title');
                $category=field($_POST,'category');
                $description=field($_POST,'description');
                $technologies=field($_POST,'technologies');
                $code=field($_POST,'code_url');
                $live=field($_POST,'live_url');
                $image=field($_POST,'image_url');
                $status=field($_POST,'status');
                $published=isset($_POST['published'])?1:0;
                $sort=filter_var($_POST['sort_order'] ?? 0,FILTER_VALIDATE_INT,['options'=>['min_range'=>-100000,'max_range'=>100000]]);
                if ($title==='' || length($title)>120 || !in_array($category,['web','sistemas','desktop'],true) || $description==='' || length($description)>2000 || length($technologies)>250 || length($status)>100 || $sort===false || !valid_url($code) || !valid_url($live) || !valid_url($image)) {
                    throw new InvalidArgumentException('Confira os campos obrigatórios, tamanhos e links HTTP/HTTPS.');
                }
                $values=[$title,$category,$description,$technologies,$code,$live,$image,$status,$published,$sort];
                if ($id>0) {
                    $values[]=$id;
                    $stmt=$pdo->prepare('UPDATE portfolio_projects SET title=?,category=?,description=?,technologies=?,code_url=?,live_url=?,image_url=?,status=?,published=?,sort_order=? WHERE id=?');
                } else {
                    $stmt=$pdo->prepare('INSERT INTO portfolio_projects (title,category,description,technologies,code_url,live_url,image_url,status,published,sort_order) VALUES (?,?,?,?,?,?,?,?,?,?)');
                }
                $stmt->execute($values);
                flash('Projeto salvo com sucesso.');
            } elseif ($id>0 && in_array($action,['delete_project','read_message','unread_message','delete_message'],true)) {
                $queries=[
                    'delete_project'=>'DELETE FROM portfolio_projects WHERE id=?',
                    'read_message'=>'UPDATE portfolio_messages SET is_read=1 WHERE id=?',
                    'unread_message'=>'UPDATE portfolio_messages SET is_read=0 WHERE id=?',
                    'delete_message'=>'DELETE FROM portfolio_messages WHERE id=?',
                ];
                $pdo->prepare($queries[$action])->execute([$id]);
                flash('Alteração concluída.');
            } else {
                throw new InvalidArgumentException('Operação inválida.');
            }
        } catch (InvalidArgumentException $ex) { $error=$ex->getMessage(); }
        catch (Throwable $ex) {
            error_log('Portfolio admin operation: '.$ex->getMessage());
            $error='Não foi possível concluir a operação. Confira a configuração e tente novamente.';
        }
    }
}
$authenticated = is_admin();
if ($authenticated) {
    try {
        $pdo=database();
        $projects=$pdo->query('SELECT * FROM portfolio_projects ORDER BY sort_order ASC,id DESC')->fetchAll();
        $messages=$pdo->query('SELECT * FROM portfolio_messages ORDER BY created_at DESC,id DESC')->fetchAll();
        $editId=filter_var($_GET['edit'] ?? 0,FILTER_VALIDATE_INT);
        if ($editId>0) {
            $stmt=$pdo->prepare('SELECT * FROM portfolio_projects WHERE id=?');
            $stmt->execute([$editId]);$editing=$stmt->fetch() ?: null;
        }
    } catch (Throwable $ex) {
        error_log('Portfolio admin database: '.$ex->getMessage());
        $error = 'Não foi possível acessar o banco de dados. Verifique as credenciais e a importação do SQL.';
    }
}
$draft = $editing ?? ['id'=>0,'title'=>'','category'=>'web','description'=>'','technologies'=>'','code_url'=>'','live_url'=>'','image_url'=>'','status'=>'','sort_order'=>0,'published'=>1];
if ($authenticated && $error !== '' && field($_POST,'action')==='save_project') {
    foreach (array_keys($draft) as $key) {
        if ($key==='published') $draft[$key]=isset($_POST[$key])?1:0;
        elseif (isset($_POST[$key]) && is_string($_POST[$key])) $draft[$key]=$_POST[$key];
    }
}
$csrf=csrf_token();
$unread=count(array_filter($messages,static fn($m)=>(int)$m['is_read']===0));
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex,nofollow"><title>Painel · Miguel Almeida</title><link rel="stylesheet" href="../assets/style.css"><link rel="icon" href="../api/branding.php?asset=favicon" data-brand-favicon><link rel="stylesheet" href="../assets/admin.css?v=2"><script defer src="../assets/admin.js"></script><script defer src="../assets/branding.js"></script></head>
<body class="admin-body">
<header class="site-header"><div class="container nav-wrap"><a href="../" class="brand" data-brand-logo aria-label="Ver portfólio"><span class="logo-mark">m<span>.</span></span><span>Meu portfólio / painel</span></a><?php if($authenticated): ?><form method="post"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="logout"><button class="btn btn-outline" type="submit">Sair</button></form><?php else: ?><a class="text-link" href="../">Ver portfólio ↗</a><?php endif; ?></div></header>
<main class="container admin-main">
<?php if($error): ?><p class="admin-alert error" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if($notice): ?><p class="admin-alert" role="status"><?= e($notice) ?></p><?php endif; ?>
<?php if(!$authenticated): ?>
<section class="admin-login">
<div class="eyebrow">ACESSO PRIVADO</div><h1>Entrar no painel</h1><p>Gerencie seus projetos e mensagens de contato.</p>
<?php if(!$ready): ?><p class="admin-alert error">A instalação ainda não está concluída. Configure o banco de dados e o hash da senha conforme o README.</p><?php else: ?>
<form method="post" class="admin-form"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="login"><label>Usuário<input name="username" autocomplete="username" required maxlength="120"></label><label>Senha<input type="password" name="password" autocomplete="current-password" required maxlength="512"></label><button class="btn btn-primary">Entrar ↗</button></form>
<?php endif; ?>
</section>
<?php else: ?>
<div class="admin-heading"><div><div class="eyebrow">PAINEL ADMINISTRATIVO</div><h1>Olá, Miguel.</h1><p>Gerencie o conteúdo do seu portfólio.</p></div><a class="btn btn-outline" href="../" target="_blank" rel="noopener">Ver site ↗</a></div>
<div class="admin-stats"><div><span>Projetos</span><strong><?= count($projects) ?></strong></div><div><span>Publicados</span><strong><?= count(array_filter($projects,static fn($p)=>(int)$p['published']===1)) ?></strong></div><div><span>Mensagens não lidas</span><strong><?= $unread ?></strong></div></div>
<nav class="admin-tabs"><a href="#projetos">Projetos</a><a href="#novo-projeto">Adicionar projeto</a><a href="#mensagens">Mensagens<?= $unread? ' ('.$unread.')':'' ?></a><a href="settings.php">Configurações</a></nav>
<section class="admin-panel" id="projetos"><h2>Projetos cadastrados</h2>
<?php if(!$projects): ?><p>Nenhum projeto cadastrado.</p><?php else: ?><div class="table-scroll"><table><thead><tr><th>Projeto</th><th>Categoria</th><th>Ordem</th><th>Publicação</th><th>Ações</th></tr></thead><tbody>
<?php foreach($projects as $p): ?><tr><td><?= e($p['title']) ?></td><td><?= e(['web'=>'Web','sistemas'=>'Sistemas','desktop'=>'Desktop'][$p['category']] ?? $p['category']) ?></td><td><?= e($p['sort_order']) ?></td><td><span class="admin-pill"><?= (int)$p['published']===1?'Publicado':'Rascunho' ?></span></td><td class="table-actions"><a class="text-link" href="?edit=<?= e($p['id']) ?>#novo-projeto">Editar</a><form method="post" data-confirm="Excluir este projeto permanentemente?"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="delete_project"><input type="hidden" name="id" value="<?= e($p['id']) ?>"><button type="submit" class="danger-link">Excluir</button></form></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?></section>
<section class="admin-panel" id="novo-projeto"><h2><?= $draft['id'] ?'Editar projeto':'Adicionar projeto' ?></h2>
<form method="post" class="admin-form"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="save_project"><input type="hidden" name="id" value="<?= e($draft['id']) ?>">
<div class="form-row"><label>Título<input name="title" required maxlength="120" value="<?= e($draft['title']) ?>"></label><label>Categoria<select name="category"><?php foreach(['web'=>'Aplicação web','sistemas'=>'Sistema','desktop'=>'Desktop'] as $key=>$label): ?><option value="<?= e($key) ?>" <?= $draft['category']===$key?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></label></div>
<label>Descrição<textarea name="description" rows="4" required maxlength="2000"><?= e($draft['description']) ?></textarea></label>
<label>Tecnologias (separadas por vírgula)<input name="technologies" maxlength="250" value="<?= e($draft['technologies']) ?>"></label>
<div class="form-row"><label>Link do repositório<input type="url" name="code_url" maxlength="500" value="<?= e($draft['code_url']) ?>" placeholder="https://..."></label><label>Link do projeto<input type="url" name="live_url" maxlength="500" value="<?= e($draft['live_url']) ?>" placeholder="https://..."></label></div>
<label>URL da imagem (opcional)<input type="url" name="image_url" maxlength="500" value="<?= e($draft['image_url']) ?>" placeholder="https://..."></label>
<div class="form-row"><label>Status do projeto<input name="status" maxlength="100" value="<?= e($draft['status']) ?>" placeholder="Ex.: Em produção"></label><label>Ordem (menor aparece primeiro)<input type="number" name="sort_order" required min="-100000" max="100000" value="<?= e($draft['sort_order']) ?>"></label></div>
<label class="check-label"><input type="checkbox" name="published" value="1" <?= (int)$draft['published']===1?'checked':'' ?>> Mostrar no site</label>
<div class="admin-form-buttons"><button class="btn btn-primary" type="submit">Salvar projeto</button><?php if($draft['id']): ?><a class="btn btn-outline" href="./#novo-projeto">Cancelar edição</a><?php endif; ?></div>
</form></section>
<section class="admin-panel" id="mensagens"><h2>Mensagens recebidas</h2>
<?php if(!$messages): ?><p>Nenhuma mensagem recebida até o momento.</p><?php endif; ?>
<?php foreach($messages as $m): ?><article class="inbox-message <?= (int)$m['is_read']===0?'unread':'' ?>"><div class="inbox-heading"><div><span class="admin-pill"><?= (int)$m['is_read']===0?'Nova':'Lida' ?></span><h3><?= e($m['subject']) ?></h3><p><?= e($m['name']) ?> · <?= e($m['email']) ?></p></div><time><?= e($m['created_at']) ?> (servidor)</time></div><p class="message-content"><?= e($m['message']) ?></p><div class="table-actions">
<a class="text-link" href="mailto:<?= e(rawurlencode($m['email'])) ?>?subject=<?= e(rawurlencode('Re: '.$m['subject'])) ?>">Responder por e-mail ↗</a>
<form method="post"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="<?= (int)$m['is_read']===0?'read_message':'unread_message' ?>"><input type="hidden" name="id" value="<?= e($m['id']) ?>"><button class="text-link" type="submit"><?= (int)$m['is_read']===0?'Marcar como lida':'Marcar como nova' ?></button></form>
<form method="post" data-confirm="Excluir esta mensagem permanentemente?"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="delete_message"><input type="hidden" name="id" value="<?= e($m['id']) ?>"><button type="submit" class="danger-link">Excluir</button></form></div></article><?php endforeach; ?>
</section>
<?php endif; ?>
</main></body></html>
