<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');

function respond(int $status, array $payload): void {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
try {
    require dirname(__DIR__,2) . '/private/portfolio/bootstrap.php';
    require dirname(__DIR__,2) . '/private/portfolio/cms.php';
    require dirname(__DIR__,2) . '/private/portfolio/analytics.php';
    security_headers();
    start_session();
    $action = $_GET['action'] ?? '';
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($action === 'init' && $method === 'GET') {
        $projects = database()->query('SELECT title,category,description,technologies,code_url,live_url,image_url,status FROM portfolio_projects WHERE published=1 ORDER BY sort_order ASC,id DESC')->fetchAll();
        $cms = null;
        try { $cms = cms_public(database()); } catch (Throwable $ex) { /* Old installations keep the static content until migrated. */ }
        respond(200,['ok'=>true,'projects'=>$projects,'csrf'=>csrf_token(),'cms'=>$cms]);
    }
    if ($action === 'visit' && $method === 'POST') {
        if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0)>1024) respond(413,['ok'=>false]);
        if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) respond(415,['ok'=>false]);
        $raw = file_get_contents('php://input',false,null,0,1025);
        $data = is_string($raw) && strlen($raw)<=1024 ? json_decode($raw,true) : null;
        if (!is_array($data) || !csrf_valid($data['csrf'] ?? null)) respond(403,['ok'=>false]);
        try { analytics_record(database()); } catch (Throwable $ex) { /* Analytics is optional and never blocks the site. */ }
        respond(200,['ok'=>true]);
    }
    if ($action !== 'contact' || $method !== 'POST') respond(404,['ok'=>false,'message'=>'Recurso não encontrado.']);
    if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0)>16000) respond(413,['ok'=>false,'message'=>'Mensagem muito grande.']);
    if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) respond(415,['ok'=>false,'message'=>'Formato inválido.']);
    $raw = file_get_contents('php://input',false,null,0,16001);
    if ($raw === false || strlen($raw)>16000) respond(413,['ok'=>false,'message'=>'Mensagem muito grande.']);
    $data = json_decode($raw,true);
    if (!is_array($data)) respond(400,['ok'=>false,'message'=>'Dados inválidos.']);
    if (!csrf_valid($data['csrf'] ?? null)) respond(403,['ok'=>false,'message'=>'Sessão expirada. Tente enviar novamente.']);
    if (field($data,'website')!=='') respond(400,['ok'=>false,'message'=>'Não foi possível processar a mensagem.']);
    if ((int)($_SESSION['last_contact'] ?? 0)>time()-60) respond(429,['ok'=>false,'message'=>'Aguarde um minuto antes de enviar outra mensagem.']);
    $name = field($data,'name');
    $email = field($data,'email');
    $subject = field($data,'subject');
    $message = field($data,'message');
    $subjects = ['Oportunidade profissional','Novo projeto','Parceria','Outro assunto'];
    if (length($name)<2 || length($name)>120 || length($email)>190 || !filter_var($email,FILTER_VALIDATE_EMAIL) || !in_array($subject,$subjects,true) || length($message)<10 || length($message)>2000) {
        respond(422,['ok'=>false,'message'=>'Confira o nome, e-mail, assunto e mensagem (10 a 2000 caracteres).']);
    }
    $stmt=database()->prepare('INSERT INTO portfolio_messages (name,email,subject,message) VALUES (?,?,?,?)');
    $stmt->execute([$name,$email,$subject,$message]);
    $_SESSION['last_contact']=time();
    respond(201,['ok'=>true,'message'=>'Mensagem enviada com sucesso! Obrigado pelo contato.']);
} catch (Throwable $error) {
    error_log('Portfolio API: ' . $error->getMessage());
    respond(503,['ok'=>false,'message'=>'Serviço temporariamente indisponível. Tente novamente mais tarde.']);
}
