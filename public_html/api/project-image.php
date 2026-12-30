<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/private/portfolio/bootstrap.php';
require dirname(__DIR__,2).'/private/portfolio/project_images.php';
security_headers();
start_session();
try {
    $id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if($id===false||$id===null)throw new RuntimeException('Imagem inexistente.');
    $admin=is_admin();
    session_write_close();
    $pdo=database();
    $stmt=$pdo->prepare('SELECT i.filename FROM portfolio_project_images i JOIN portfolio_projects p ON p.id=i.project_id WHERE p.id=?'.($admin?'':' AND p.published=1'));
    $stmt->execute([$id]);
    $filename=(string)($stmt->fetchColumn()?:'');
    if(!project_image_available($filename))throw new RuntimeException('Imagem inexistente.');
    $path=project_image_path($filename);$stream=fopen($path,'rb');
    if($stream===false)throw new RuntimeException('Imagem indisponível.');
    $stat=fstat($stream);
    header('Content-Type: '.project_image_mime($filename));
    header('Content-Disposition: inline');
    if(is_array($stat))header('Content-Length: '.$stat['size']);
    if(($_SERVER['REQUEST_METHOD']??'GET')!=='HEAD')fpassthru($stream);
    fclose($stream);
} catch(Throwable $ex) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Imagem não encontrada.';
}
