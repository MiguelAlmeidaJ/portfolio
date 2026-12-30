<?php
declare(strict_types=1);
final class CmsException extends RuntimeException {}

/** Default data matches the public page; a saved empty list stays empty. */
function cms_text_fields(): array {
    return [
        'page_title'=>['Título da aba','Miguel Almeida | Desenvolvedor Full Stack',100,'text'],
        'meta_description'=>['Descrição do site','Miguel Almeida, desenvolvedor Full Stack. Conheça meus projetos, experiências profissionais e tecnologias.',180,'textarea'],
        'hero_intro'=>['Cargo / apresentação','Desenvolvedor Full Stack',65,'text'],
        'hero_line1'=>['Título do hero · linha 1','Eu transformo',30,'text'],
        'hero_line2'=>['Título do hero · linha 2','ideias em',30,'text'],
        'hero_line3'=>['Título do hero · destaque','soluções',30,'text'],
        'hero_line4'=>['Título do hero · linha 4','digitais',30,'text'],
        'hero_description'=>['Descrição do hero','Sou Miguel Almeida. Desenvolvo aplicações web com foco em interfaces bem construídas, arquitetura, integrações e experiências que funcionam de ponta a ponta.',350,'textarea'],
        'location'=>['Localização','Brasil',60,'text'],
        'projects_title'=>['Título de projetos','Trabalhos selecionados',65,'text'],
        'projects_description'=>['Descrição de projetos','Sistemas, aplicações web e iniciativas que representam minha experiência na prática.',200,'textarea'],
        'about_title1'=>['Sobre · título','Entender o problema.',65,'text'],
        'about_title2'=>['Sobre · destaque','Construir a solução.',65,'text'],
        'about_paragraph1'=>['Sobre · primeiro parágrafo','Sou desenvolvedor Full Stack e cofundador da ANOAR. Minha trajetória reúne desenvolvimento frontend, construção de sistemas e integração entre aplicações, APIs e bancos de dados.',1000,'textarea'],
        'about_paragraph2'=>['Sobre · segundo parágrafo','Gosto de transformar desafios complexos em soluções claras. Busco evoluir continuamente em arquitetura de software, boas práticas de desenvolvimento e qualidade de código.',1000,'textarea'],
        'career_title'=>['Título da experiência','Trajetória profissional',65,'text'],
        'career_description'=>['Descrição da experiência','Experiências que moldaram minha visão de tecnologia, colaboração e desenvolvimento.',200,'textarea'],
        'contact_title1'=>['Contato · primeira linha','Vamos',30,'text'],
        'contact_title2'=>['Contato · segunda linha','conversar',30,'text'],
        'contact_description'=>['Descrição do contato','Tem uma oportunidade profissional, um projeto ou quer conversar sobre tecnologia? Será um prazer conhecer sua ideia.',350,'textarea'],
        'github'=>['GitHub','https://github.com/MiguelAlmeidaJ',500,'url'],
        'linkedin'=>['LinkedIn','https://www.linkedin.com/in/miguelalmeida-dev/',500,'url'],
        'instagram'=>['Instagram','https://www.instagram.com/miguelalmeida.dev/',500,'url'],
    ];
}
function cms_defaults(string $section): array {
    switch ($section) {
        case 'content':
            $result=[];foreach(cms_text_fields() as $key=>$f)$result[$key]=$f[1];return $result;
        case 'experience':
            return [
                ['id'=>'exp1','title'=>'Desenvolvedor Full Stack','organization'=>'Nível 3 TI','period'=>'2025 — presente','description'=>'Desenvolvimento e manutenção de sistemas, com atuação em frontend, backend e bancos de dados.','current'=>1,'published'=>1,'order'=>10],
                ['id'=>'exp2','title'=>'Desenvolvedor Frontend','organization'=>'ACRIE','period'=>'2021 — 2025','description'=>'Implementação de interfaces e evolução de aplicações web, com foco na experiência de utilização.','current'=>0,'published'=>1,'order'=>20],
                ['id'=>'exp3','title'=>'Serviço militar','organization'=>'Exército Brasileiro','period'=>'2020 — 2021','description'=>'Experiência que contribuiu para minha disciplina, responsabilidade e trabalho em equipe.','current'=>0,'published'=>1,'order'=>30],
            ];
        case 'skills':
            return [
                ['id'=>'skill1','title'=>'Frontend','description'=>'Interfaces responsivas e experiências web.','technologies'=>'TypeScript, React, Next.js','published'=>1,'order'=>10],
                ['id'=>'skill2','title'=>'Backend','description'=>'APIs, integrações e regras de negócio.','technologies'=>'Node.js, NestJS, Linux','published'=>1,'order'=>20],
                ['id'=>'skill3','title'=>'Dados','description'=>'Modelagem, consultas e bancos relacionais.','technologies'=>'MySQL, PostgreSQL, SQL Server','published'=>1,'order'=>30],
            ];
        case 'resume': return ['title'=>'Currículo de Miguel Almeida','file'=>'','published'=>0];
        case 'certificates': return [];
        default: throw new CmsException('Seção inválida.');
    }
}
function cms_read(PDO $pdo,string $section): array {
    $default=cms_defaults($section);
    $stmt=$pdo->prepare('SELECT payload,revision,updated_at FROM portfolio_cms WHERE section=?');
    $stmt->execute([$section]);$row=$stmt->fetch();
    if (!$row) return ['data'=>$default,'revision'=>0,'updated_at'=>null];
    $data=json_decode((string)$row['payload'],true,512,JSON_THROW_ON_ERROR);
    if (!is_array($data)) throw new CmsException('Conteúdo inválido. Verifique o banco de dados.');
    if ($section==='content'||$section==='resume') $data=array_replace($default,$data);
    return ['data'=>$data,'revision'=>(int)$row['revision'],'updated_at'=>$row['updated_at']];
}
/** Atomic optimistic write: no other administrator's changes are silently overwritten. */
function cms_write(PDO $pdo,string $section,array $data,int $revision): void {
    cms_defaults($section);
    $payload=json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
    if(strlen($payload)>500000)throw new CmsException('Conteúdo muito grande.');
    if($revision===0){
        try {
            $stmt=$pdo->prepare('INSERT INTO portfolio_cms (section,payload,revision) VALUES (?,?,1)');
            $stmt->execute([$section,$payload]);
        } catch(PDOException $ex){
            if((string)$ex->getCode()==='23000')throw new CmsException('O conteúdo mudou em outra aba. Atualize a página antes de salvar.');
            throw $ex;
        }
    } else {
        $stmt=$pdo->prepare('UPDATE portfolio_cms SET payload=?,revision=revision+1 WHERE section=? AND revision=?');
        $stmt->execute([$payload,$section,$revision]);
        if($stmt->rowCount()!==1)throw new CmsException('O conteúdo mudou em outra aba. Atualize a página antes de salvar.');
    }
}
function cms_required(array $input,string $key,int $limit,bool $required=true): string {
    $v=field($input,$key);
    if(($required&&$v==='')||length($v)>$limit)throw new CmsException('Revise os campos obrigatórios e os limites de caracteres.');
    return $v;
}
function cms_revision(array $input): int {
    $rev=filter_var($input['revision']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
    if($rev===false)throw new CmsException('Versão do formulário inválida.');
    return $rev;
}
function cms_order(array $input): int {
    $n=filter_var($input['order']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>-100000,'max_range'=>100000]]);
    if($n===false)throw new CmsException('Informe uma ordem válida.');
    return $n;
}
function cms_sorted(array $items): array {
    usort($items,static fn(array $a,array $b):int=>((int)$a['order']<=>(int)$b['order'])?:strcmp((string)$a['id'],(string)$b['id']));
    return $items;
}
function cms_public_items(array $items): array {
    return array_values(array_filter(cms_sorted($items),static fn(array $i):bool=>(int)$i['published']===1));
}
function cms_find(array $items,string $id): ?int {
    foreach($items as $k=>$item)if($item['id']===$id)return $k;
    return null;
}
function cms_item(string $section,array $input,array $previous=[]): array {
    $item=['id'=>$previous['id']??bin2hex(random_bytes(12)),'title'=>cms_required($input,'title',120),'published'=>field($input,'published')==='1'?1:0,'order'=>cms_order($input)];
    if($section==='experience'){
        $item+=['organization'=>cms_required($input,'organization',120),'period'=>cms_required($input,'period',75),'description'=>cms_required($input,'description',1500),'current'=>field($input,'current')==='1'?1:0];
    }elseif($section==='skills'){
        $item+=['description'=>cms_required($input,'description',250),'technologies'=>cms_required($input,'technologies',400)];
    }elseif($section==='certificates'){
        $url=cms_required($input,'credential_url',500,false);
        if(!valid_url($url))throw new CmsException('Use um link de certificado HTTP ou HTTPS válido.');
        $issued=cms_required($input,'issued',7,false);
        if($issued!==''&&!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D',$issued))throw new CmsException('Informe um mês e ano válidos.');
        $item+=['issuer'=>cms_required($input,'issuer',120),'issued'=>$issued,'credential_url'=>$url,'file'=>$previous['file']??''];
    }else throw new CmsException('Seção inválida.');
    return $item;
}

function cms_document_path(string $name): ?string {
    if(!preg_match('/^[a-f0-9]{32}\.pdf$/D',$name))return null;
    return __DIR__.'/documents/'.$name;
}
function cms_document_available(string $name): bool {
    $path=cms_document_path($name);return $path!==null&&is_file($path)&&is_readable($path);
}
function cms_delete_file(string $name): void {
    $path=cms_document_path($name);if($path!==null&&is_file($path)&&!@unlink($path))error_log('Portfolio documents: arquivo antigo não removido.');
}
function cms_upload_pdf(array $upload): string {
    $error=$upload['error']??UPLOAD_ERR_NO_FILE;
    if($error!==UPLOAD_ERR_OK)throw new CmsException('Falha no upload. Confira os limites da hospedagem.');
    $tmp=$upload['tmp_name']??null;
    if(!is_string($tmp)||!is_uploaded_file($tmp))throw new CmsException('Upload inválido.');
    $size=filesize($tmp);
    if($size===false||$size<8||$size>8*1024*1024)throw new CmsException('Envie um PDF de até 8 MB.');
    if(!class_exists('finfo')||(new finfo(FILEINFO_MIME_TYPE))->file($tmp)!=='application/pdf'||file_get_contents($tmp,false,null,0,5)!=='%PDF-')throw new CmsException('O arquivo precisa ser um PDF válido.');
    $dir=__DIR__.'/documents';
    if(!is_dir($dir)&&!@mkdir($dir,0700,true)&&!is_dir($dir))throw new CmsException('A pasta privada de documentos não pôde ser criada.');
    $name=bin2hex(random_bytes(16)).'.pdf';$path=cms_document_path($name);
    if(!move_uploaded_file($tmp,$path))throw new CmsException('Não foi possível gravar o documento.');
    @chmod($path,0600);
    return $name;
}
function cms_doc_url(string $kind,string $id=''): string {
    return 'api/document.php?kind='.rawurlencode($kind).($id!==''?'&id='.rawurlencode($id):'');
}
/** Only published data, with file tokens stripped from the public response. */
function cms_public(PDO $pdo): array {
    $data=[];
    foreach(['content','experience','skills','resume','certificates'] as $section){
        $row=cms_read($pdo,$section)['data'];
        if($section==='experience'||$section==='skills')$row=cms_public_items($row);
        elseif($section==='resume'){
            $row=(int)$row['published']===1&&cms_document_available((string)$row['file'])?['title'=>$row['title'],'url'=>cms_doc_url('resume')]:null;
        }elseif($section==='certificates'){
            $row=array_map(static function(array $i): array {
                $i['download_url']=cms_document_available((string)$i['file'])?cms_doc_url('certificate',$i['id']):'';
                unset($i['file']);return $i;
            },cms_public_items($row));
        }
        $data[$section]=$row;
    }
    return $data;
}
