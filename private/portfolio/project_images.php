<?php
declare(strict_types=1);

final class ProjectImageException extends InvalidArgumentException {}
const PROJECT_IMAGE_MAX_BYTES = 5 * 1024 * 1024;
const PROJECT_IMAGE_MAX_DIMENSION = 4096;

function project_images_ready(PDO $pdo): bool {
    try {
        $pdo->query('SELECT project_id,filename FROM portfolio_project_images LIMIT 0');
        return true;
    } catch (PDOException $ex) {
        // Before the optional migration, existing URL images still work.
        if ((string)$ex->getCode()==='42S02') return false;
        throw $ex;
    }
}
function project_image_path(string $filename): ?string {
    if (!preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/D',$filename)) return null;
    return __DIR__.'/project-images/'.$filename;
}
function project_image_available(string $filename): bool {
    $path=project_image_path($filename);
    return $path!==null&&is_file($path)&&is_readable($path);
}
function project_image_mime(string $filename): ?string {
    if(project_image_path($filename)===null)return null;
    return ['jpg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp'][pathinfo($filename,PATHINFO_EXTENSION)]??null;
}
/** Check actual image bytes; never trust the original name or browser MIME. */
function project_image_inspect(string $path): string {
    $size=filesize($path);
    if($size===false||$size<1||$size>PROJECT_IMAGE_MAX_BYTES)throw new ProjectImageException('A imagem deve ter até 5 MB.');
    $image=@getimagesize($path);
    if($image===false)throw new ProjectImageException('O arquivo não é uma imagem válida.');
    $types=[IMAGETYPE_JPEG=>['jpg','image/jpeg'],IMAGETYPE_PNG=>['png','image/png'],IMAGETYPE_WEBP=>['webp','image/webp']];
    $type=$types[(int)($image[2]??0)]??null;
    if($type===null||!class_exists('finfo')||(new finfo(FILEINFO_MIME_TYPE))->file($path)!==$type[1])throw new ProjectImageException('Use uma imagem JPG, PNG ou WebP válida.');
    if($image[0]<1||$image[1]<1||$image[0]>PROJECT_IMAGE_MAX_DIMENSION||$image[1]>PROJECT_IMAGE_MAX_DIMENSION)throw new ProjectImageException('A imagem deve ter até 4096 × 4096 pixels.');
    return $type[0];
}
function project_image_upload(array $upload): string {
    if(($upload['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK)throw new ProjectImageException('Não foi possível enviar a imagem. Confira os limites de upload da hospedagem.');
    $tmp=$upload['tmp_name']??null;
    if(!is_string($tmp)||!is_uploaded_file($tmp))throw new ProjectImageException('Upload inválido.');
    $ext=project_image_inspect($tmp);
    $dir=__DIR__.'/project-images';
    if(!is_dir($dir)&&!@mkdir($dir,0700,true)&&!is_dir($dir))throw new ProjectImageException('Não foi possível criar a pasta privada de imagens.');
    $name=bin2hex(random_bytes(16)).'.'.$ext;
    if(!move_uploaded_file($tmp,project_image_path($name)))throw new ProjectImageException('Não foi possível armazenar a imagem.');
    @chmod(project_image_path($name),0600);
    return $name;
}
function project_image_remove_file(string $filename): void {
    $path=project_image_path($filename);
    if($path!==null&&is_file($path)&&!@unlink($path))error_log('Portfolio project images: falha ao remover arquivo antigo.');
}
function project_image_get(PDO $pdo,int $id): string {
    $stmt=$pdo->prepare('SELECT filename FROM portfolio_project_images WHERE project_id=?');
    $stmt->execute([$id]);return (string)($stmt->fetchColumn()?:'');
}
function project_image_store(PDO $pdo,int $id,string $filename): void {
    if($filename===''){$pdo->prepare('DELETE FROM portfolio_project_images WHERE project_id=?')->execute([$id]);return;}
    // The parent project row is locked within the caller's transaction.
    $pdo->prepare('INSERT INTO portfolio_project_images (project_id,filename) VALUES (?,?) ON DUPLICATE KEY UPDATE filename=VALUES(filename)')->execute([$id,$filename]);
}
function project_image_url(int $id,bool $admin=false): string {
    return ($admin?'../':'').'api/imagem-projeto?id='.$id;
}

/** File and database lifecycle: lock the project; clean up only after the outcome is known. */
function project_save(PDO $pdo,int $id,array $draft,int $sort,string $mode,?array $upload): int {
    if(!in_array($mode,['keep','upload','link','none'],true))throw new ProjectImageException('Escolha uma origem de imagem válida.');
    $ready=project_images_ready($pdo);$oldFile='';$newFile='';$nextFile='';
    if($mode==='upload'&&!$ready)throw new ProjectImageException('Execute a migration de imagens em Configurações → Database.');
    if($mode==='link'&&$draft['image_url']==='')throw new ProjectImageException('Informe a URL da imagem ou selecione Sem imagem.');
    if($mode==='upload'&&$upload!==null&&($upload['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE)$newFile=project_image_upload($upload);
    try {
        $pdo->beginTransaction();
        if($id>0){
            $stmt=$pdo->prepare('SELECT id FROM portfolio_projects WHERE id=? FOR UPDATE');$stmt->execute([$id]);
            if($stmt->fetchColumn()===false)throw new ProjectImageException('O projeto não existe mais.');
            if($ready)$oldFile=project_image_get($pdo,$id);
        }
        $nextFile=$mode==='upload' ? ($newFile!==''?$newFile:$oldFile) : ($mode==='keep'?$oldFile:'');
        if($mode==='upload'&&!project_image_available($nextFile))throw new ProjectImageException('Selecione uma imagem para enviar.');
        $imageUrl=in_array($mode,['upload','none'],true)?'':$draft['image_url'];
        $values=[$draft['title'],$draft['category'],$draft['description'],$draft['technologies'],$draft['code_url'],$draft['live_url'],$imageUrl,$draft['status'],$draft['published'],$sort];
        if($id>0){
            $values[]=$id;
            $stmt=$pdo->prepare('UPDATE portfolio_projects SET title=?,category=?,description=?,technologies=?,code_url=?,live_url=?,image_url=?,status=?,published=?,sort_order=? WHERE id=?');
            $stmt->execute($values);
        }else{
            $stmt=$pdo->prepare('INSERT INTO portfolio_projects (title,category,description,technologies,code_url,live_url,image_url,status,published,sort_order) VALUES (?,?,?,?,?,?,?,?,?,?)');
            $stmt->execute($values);$id=(int)$pdo->lastInsertId();
        }
        if($ready&&$mode!=='keep')project_image_store($pdo,$id,$nextFile);
        $pdo->commit();
    }catch(Throwable $ex){
        if($pdo->inTransaction())$pdo->rollBack();
        if($newFile!=='')project_image_remove_file($newFile);
        throw $ex;
    }
    if($oldFile!==''&&$oldFile!==$nextFile)project_image_remove_file($oldFile);
    return $id;
}
function project_delete(PDO $pdo,int $id): void {
    $ready=project_images_ready($pdo);$oldFile='';
    $pdo->beginTransaction();
    try{
        $stmt=$pdo->prepare('SELECT id FROM portfolio_projects WHERE id=? FOR UPDATE');$stmt->execute([$id]);
        if($stmt->fetchColumn()===false)throw new ProjectImageException('O projeto não existe mais.');
        if($ready){$oldFile=project_image_get($pdo,$id);project_image_store($pdo,$id,'');}
        $pdo->prepare('DELETE FROM portfolio_projects WHERE id=?')->execute([$id]);
        $pdo->commit();
    }catch(Throwable $ex){if($pdo->inTransaction())$pdo->rollBack();throw $ex;}
    if($oldFile!=='')project_image_remove_file($oldFile);
}
/** Keep the original external URL fallback on older or partially migrated installations. */
function public_projects(PDO $pdo): array {
    $projects=$pdo->query('SELECT id,title,category,description,technologies,code_url,live_url,image_url,status FROM portfolio_projects WHERE published=1 ORDER BY sort_order ASC,id DESC')->fetchAll();
    try {
        if(project_images_ready($pdo)){
            $files=$pdo->query('SELECT i.project_id,i.filename FROM portfolio_project_images i JOIN portfolio_projects p ON p.id=i.project_id WHERE p.published=1')->fetchAll();
            $map=[];foreach($files as $row)if(project_image_available($row['filename']))$map[(int)$row['project_id']]=true;
            foreach($projects as &$project)if(isset($map[(int)$project['id']]))$project['image_url']=project_image_url((int)$project['id']);
            unset($project);
        }
    } catch(Throwable $ex){error_log('Portfolio public project images: '.$ex->getMessage());}
    return $projects;
}
