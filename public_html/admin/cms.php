<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/private/portfolio/bootstrap.php';
require dirname(__DIR__,2).'/private/portfolio/admin_layout.php';
require dirname(__DIR__,2).'/private/portfolio/cms.php';
security_headers();start_session();
admin_legacy_redirect(admin_route('cms',array_intersect_key($_GET,array_flip(['tab','edit','days']))));
if(!is_admin()){header('Location: ./',true,303);exit;}
$tabs=['content'=>'Textos do site','experience'=>'Experiências','skills'=>'Habilidades','resume'=>'Currículo','certificates'=>'Certificados'];
$tab=field($_GET,'tab');if(!isset($tabs[$tab]))$tab='content';
$notice=(string)($_SESSION['cms_notice']??'');unset($_SESSION['cms_notice']);
$error='';$record=null;$edit=null;$editRequested=isset($_GET['edit']);$editId=field($_GET,'edit');
$listTab=in_array($tab,['experience','skills','certificates'],true);
function cms_redirect(string $tab,string $message): void {
    $_SESSION['cms_notice']=$message;header('Location: conteudo?tab='.rawurlencode($tab),true,303);exit;
}
function cms_hidden(string $csrf,int $revision,string $action,string $id=''): void {
    ?><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="revision" value="<?=e($revision)?>"><input type="hidden" name="action" value="<?=e($action)?>"><input type="hidden" name="id" value="<?=e($id)?>"><?php
}
function cms_field_view(string $name,string $label,$value,int $limit,string $type='text',bool $required=true): void {
    ?><label><?=e($label)?><?php if($type==='textarea'):?><textarea name="<?=e($name)?>" rows="3" maxlength="<?=e($limit)?>" <?= $required?'required':''?>><?=e($value)?></textarea><?php else:?><input name="<?=e($name)?>" type="<?=e($type)?>" value="<?=e($value)?>" maxlength="<?=e($limit)?>" <?= $required?'required':''?>><?php endif;?></label><?php
}
function cms_checkbox(string $name,string $label,bool $checked): void {
    ?><label class="check-label cms-check"><input name="<?=e($name)?>" type="checkbox" value="1" <?=$checked?'checked':''?>> <?=e($label)?></label><?php
}
try{
    $pdo=database();
    $record=cms_read($pdo,$tab);
    if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
        $newFile='';$oldFile='';
        try{
            if($_POST===[]&&(int)($_SERVER['CONTENT_LENGTH']??0)>0)throw new CmsException('O arquivo excedeu o limite da hospedagem.');
            if(!csrf_valid($_POST['csrf']??null)){http_response_code(403);throw new CmsException('Sessão inválida. Atualize a página.');}
            $revision=cms_revision($_POST);if($revision!==$record['revision'])throw new CmsException('O conteúdo mudou em outra aba. Atualize a página antes de salvar.');
            $action=field($_POST,'action');$data=$record['data'];
            if($tab==='content'&&$action==='save'){
                $next=[];
                foreach(cms_text_fields() as $key=>$f){
                    $next[$key]=cms_required($_POST,$key,$f[2],$f[3]!=='url');
                    if($f[3]==='url'&&!valid_url($next[$key]))throw new CmsException('Confira os links: use HTTP ou HTTPS.');
                }
                cms_write($pdo,$tab,$next,$revision);cms_redirect($tab,'Textos do site atualizados.');
            }elseif($tab==='resume'&&$action==='save'){
                $next=['title'=>cms_required($_POST,'title',120),'published'=>field($_POST,'published')==='1'?1:0,'file'=>$data['file']];
                if(field($_POST,'remove_file')==='1'){$oldFile=(string)$next['file'];$next['file']='';}
                if(isset($_FILES['pdf'])&&($_FILES['pdf']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){
                    $newFile=cms_upload_pdf($_FILES['pdf']);$oldFile=(string)$data['file'];$next['file']=$newFile;
                }
                if($next['published']&&!cms_document_available((string)$next['file']))throw new CmsException('Envie um PDF antes de publicar o currículo, ou desmarque a publicação.');
                cms_write($pdo,$tab,$next,$revision);
                if($oldFile!==$next['file'])cms_delete_file($oldFile);
                cms_redirect($tab,'Currículo atualizado.');
            }elseif($listTab&&in_array($action,['save','delete','toggle'],true)){
                $id=field($_POST,'id');$idx=cms_find($data,$id);
                if($id!==''&&$idx===null)throw new CmsException('Registro não encontrado.');
                if($action==='save'){
                    if($idx===null&&count($data)>=100)throw new CmsException('Limite de 100 registros por seção.');
                    $previous=$idx===null?[]:$data[$idx];$item=cms_item($tab,$_POST,$previous);
                    if($tab==='certificates'){
                        if(field($_POST,'remove_file')==='1'){$oldFile=(string)$item['file'];$item['file']='';}
                        if(isset($_FILES['pdf'])&&($_FILES['pdf']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){
                            $newFile=cms_upload_pdf($_FILES['pdf']);$oldFile=(string)($previous['file']??'');$item['file']=$newFile;
                        }
                    }
                    if($idx===null)$data[]=$item;else $data[$idx]=$item;
                }elseif($idx===null)throw new CmsException('Registro não encontrado.');
                elseif($action==='toggle')$data[$idx]['published']=(int)$data[$idx]['published']===1?0:1;
                else {if($tab==='certificates')$oldFile=(string)($data[$idx]['file']??'');array_splice($data,$idx,1);}
                cms_write($pdo,$tab,$data,$revision);
                if($oldFile!==$newFile)cms_delete_file($oldFile);
                cms_redirect($tab,'Alteração salva com sucesso.');
            }else throw new CmsException('Operação inválida.');
        }catch(CmsException $ex){cms_delete_file($newFile);$error=$ex->getMessage();}
        catch(Throwable $ex){cms_delete_file($newFile);error_log('Portfolio CMS save: '.$ex->getMessage());$error='Não foi possível salvar. Confira a conexão, permissões e migrações.';}
    }
    if($listTab&&$editRequested&&$editId!=='new'){
        $idx=cms_find($record['data'],$editId);
        if($idx===null){$editRequested=false;$error=$error?:'Registro não encontrado.';}else $edit=$record['data'][$idx];
    }
}catch(Throwable $ex){error_log('Portfolio CMS read: '.$ex->getMessage());$record=null;$error='Conteúdo indisponível. Execute as migrações pendentes em Configurações → Database.';}
$csrf=csrf_token();admin_navigation_start('cms','Conteúdo',$csrf);
?>
<header class="workspace-heading"><div><h1>Conteúdo</h1><p>Atualize o portfólio sem editar o código-fonte.</p></div><a class="btn btn-outline" href="../" target="_blank" rel="noopener">Ver site ↗</a></header>
<nav class="cms-tabs" aria-label="Seções de conteúdo"><?php foreach($tabs as $key=>$label):?><a href="conteudo?tab=<?=e($key)?>" <?=$key===$tab?'class="active" aria-current="page"':''?>><?=e($label)?></a><?php endforeach;?></nav>
<?php if($notice):?><p class="admin-alert" role="status"><?=e($notice)?></p><?php endif;?>
<?php if($error):?><p class="admin-alert error" role="alert"><?=e($error)?></p><?php endif;?>
<?php if(!$record):?>
<section class="workspace-panel empty-state"><strong>Configuração necessária</strong><p>Os dados existentes do site continuam disponíveis. Faça backup e aplique as migrações para habilitar o CMS.</p><a class="btn btn-primary" href="configuracoes?tab=database">Abrir Database ↗</a></section>
<?php elseif($tab==='content'):?>
<form method="post" class="cms-text-form"><?php cms_hidden($csrf,$record['revision'],'save');?>
<?php
$groups=[
'Apresentação e metadados'=>['page_title','meta_description','hero_intro','hero_line1','hero_line2','hero_line3','hero_line4','hero_description','location'],
'Projetos e sobre'=>['projects_title','projects_description','about_title1','about_title2','about_paragraph1','about_paragraph2'],
'Carreira e contato'=>['career_title','career_description','contact_title1','contact_title2','contact_description'],
'Redes sociais'=>['github','linkedin','instagram'],
];
$fields=cms_text_fields();
foreach($groups as $heading=>$keys):?>
<section class="workspace-panel"><div class="panel-header"><h2><?=e($heading)?></h2></div><div class="cms-field-grid"><?php foreach($keys as $key):$f=$fields[$key];?><div class="<?=$f[3]==='textarea'?'cms-span':''?>"><?php cms_field_view($key,$f[0],$record['data'][$key],$f[2],$f[3],$f[3]!=='url');?></div><?php endforeach;?></div></section>
<?php endforeach;?>
<div class="cms-save-bar"><p>As alterações serão exibidas na página pública após salvar.</p><button class="btn btn-primary" type="submit">Salvar textos</button></div></form>
<?php elseif($tab==='resume'): $data=$record['data'];?>
<section class="workspace-panel"><div class="panel-header"><div><h2>Currículo em PDF</h2><p>O botão de download ficará disponível no hero do portfólio quando publicado.</p></div><span class="status-badge <?=(int)$data['published']===1?'status-live':'status-draft'?>"><span></span><?=(int)$data['published']===1?'Publicado':'Oculto'?></span></div>
<form method="post" enctype="multipart/form-data" class="admin-form cms-document-form"><?php cms_hidden($csrf,$record['revision'],'save');?>
<?php cms_field_view('title','Nome do currículo',$data['title'],120);?>
<?php if(cms_document_available((string)$data['file'])):?><div class="cms-file-row"><div><strong>PDF cadastrado</strong><p>Faça o download para conferir o arquivo atual.</p></div><a class="btn btn-outline" href="../<?=e(cms_doc_url('resume'))?>">Baixar PDF</a></div><?php cms_checkbox('remove_file','Remover o arquivo atual',false);?><?php endif;?>
<label>Enviar novo PDF<input type="file" name="pdf" accept="application/pdf,.pdf"></label><p class="cms-help">Até 8 MB. Publique somente informações que deseja tornar públicas; evite documentos pessoais e endereço completo.</p>
<?php cms_checkbox('published','Disponibilizar currículo no site',(int)$data['published']===1);?>
<button class="btn btn-primary" type="submit">Salvar currículo</button></form></section>
<?php else:
$data=cms_sorted($record['data']);$singular=['experience'=>'experiência','skills'=>'grupo de habilidades','certificates'=>'certificado'][$tab];$formTitle=$edit?'Editar '.$singular:'Novo registro';?>
<?php if($editRequested):
$v=$edit??['id'=>'','title'=>'','order'=>count($data)?min(100000,(int)end($data)['order']+10):10,'published'=>1];?>
<section class="workspace-panel"><div class="panel-header"><div><h2><?=e($formTitle)?></h2><p>Use a ordem para controlar a posição no site.</p></div><a class="panel-link" href="conteudo?tab=<?=e($tab)?>">← Voltar</a></div>
<form method="post" enctype="multipart/form-data" class="admin-form"><?php cms_hidden($csrf,$record['revision'],'save',(string)$v['id']);?>
<div class="cms-field-grid">
<?php cms_field_view('title',$tab==='experience'?'Cargo':($tab==='skills'?'Nome do grupo':'Título do certificado'),$v['title'],120);?>
<?php if($tab==='experience'):cms_field_view('organization','Empresa ou organização',$v['organization']??'',120);cms_field_view('period','Período (ex.: 2025 — presente)',$v['period']??'',75);?>
<div class="cms-span"><?php cms_field_view('description','Descrição da experiência',$v['description']??'',1500,'textarea');?></div><?php cms_checkbox('current','Experiência atual',!empty($v['current']));?>
<?php elseif($tab==='skills'):?><div class="cms-span"><?php cms_field_view('description','Descrição do grupo',$v['description']??'',250,'textarea');cms_field_view('technologies','Tecnologias (separadas por vírgula)',$v['technologies']??'',400);?></div>
<?php else:cms_field_view('issuer','Instituição emissora',$v['issuer']??'',120);cms_field_view('issued','Mês e ano de conclusão',$v['issued']??'',7,'month',false);?>
<div class="cms-span"><?php cms_field_view('credential_url','Link de validação (opcional)',$v['credential_url']??'',500,'url',false);?>
<?php if(!empty($v['file'])&&cms_document_available((string)$v['file'])):?><div class="cms-file-row"><strong>PDF cadastrado</strong><a class="btn btn-outline" href="../<?=e(cms_doc_url('certificate',$v['id']))?>">Baixar PDF</a></div><?php cms_checkbox('remove_file','Remover PDF atual',false);endif;?>
<label>Arquivo PDF (opcional, até 8 MB)<input type="file" name="pdf" accept="application/pdf,.pdf"></label></div>
<?php endif;?>
<label>Ordem de exibição<input type="number" name="order" min="-100000" max="100000" required value="<?=e($v['order'])?>"></label>
</div>
<?php cms_checkbox('published','Mostrar no portfólio',(int)$v['published']===1);?>
<div class="admin-form-buttons"><button class="btn btn-primary" type="submit">Salvar</button><a class="btn btn-outline" href="conteudo?tab=<?=e($tab)?>">Cancelar</a></div>
</form></section>
<?php else:?>
<section class="workspace-panel"><div class="panel-header"><div><h2><?=e($tabs[$tab])?></h2><p><?=e(count($data))?> registros · <?=e(count(cms_public_items($data)))?> publicados</p></div><a class="btn btn-primary" href="conteudo?tab=<?=e($tab)?>&amp;edit=new">＋ Adicionar</a></div>
<?php if(!$data):?><div class="empty-state"><strong>Nenhum registro cadastrado</strong><p>Adicione seu primeiro registro para exibi-lo no portfólio.</p></div><?php else:?>
<div class="cms-list"><?php foreach($data as $item):?><article class="cms-list-row"><div class="cms-list-name"><h3><?=e($item['title'])?></h3><p><?=e($item['organization']??$item['technologies']??$item['issuer']??'')?><?php if(!empty($item['period'])):?> · <?=e($item['period'])?><?php endif;?></p></div><span class="cms-order">Ordem <?=e($item['order'])?></span><div><?php admin_project_badge($item);?></div><div class="action-group"><a class="action-btn" href="conteudo?tab=<?=e($tab)?>&amp;edit=<?=e($item['id'])?>">Editar</a><form method="post"><?php cms_hidden($csrf,$record['revision'],'toggle',$item['id']);?><button class="action-btn" type="submit"><?=(int)$item['published']===1?'Ocultar':'Publicar'?></button></form><form method="post" data-confirm="Excluir este registro permanentemente?"><?php cms_hidden($csrf,$record['revision'],'delete',$item['id']);?><button class="action-btn action-danger" type="submit">Excluir</button></form></div></article><?php endforeach;?></div>
<?php endif;?></section>
<?php endif;endif;admin_navigation_end();?>
