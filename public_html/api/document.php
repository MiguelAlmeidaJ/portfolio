<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/private/portfolio/bootstrap.php';
require dirname(__DIR__,2).'/private/portfolio/cms.php';
security_headers();start_session();
try {
    $kind=field($_GET,'kind');$id=field($_GET,'id');$pdo=database();$doc=null;$admin=is_admin();
    if($kind==='resume')$doc=cms_read($pdo,'resume')['data'];
    elseif($kind==='certificate'){
        $items=cms_read($pdo,'certificates')['data'];$idx=cms_find($items,$id);if($idx!==null)$doc=$items[$idx];
    }
    if(!$doc||(!$admin&&(int)$doc['published']!==1)||!cms_document_available((string)$doc['file'])){http_response_code(404);exit('Documento não encontrado.');}
    $path=cms_document_path((string)$doc['file']);$stream=fopen($path,'rb');if($stream===false){http_response_code(404);exit;}
    session_write_close();
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="'.($kind==='resume'?'curriculo-miguel-almeida.pdf':'certificado.pdf').'"');
    header('Content-Length: '.filesize($path));
    fpassthru($stream);fclose($stream);
}catch(Throwable $e){error_log('Portfolio document download: '.$e->getMessage());http_response_code(404);}
