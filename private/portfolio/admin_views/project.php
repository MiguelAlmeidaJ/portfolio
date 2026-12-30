<header class="workspace-heading"><div><a href="projetos" class="breadcrumb-link">← Projetos</a><h1><?= (int)$draft['id']>0?'Editar projeto':'Novo projeto' ?></h1><p><?= (int)$draft['id']>0?'Atualize as informações do trabalho.':'Preencha as informações para cadastrar um trabalho no portfólio.' ?></p></div><a href="projetos" class="btn btn-outline">Voltar à lista</a></header>
<?php if($projectMissing): ?><div class="workspace-panel empty-state"><strong>Projeto não encontrado</strong><p>O registro pode ter sido removido.</p><a class="btn btn-outline" href="projetos">Voltar aos projetos</a></div>
<?php elseif($databaseError||!$projectFormValid): ?><div class="workspace-panel empty-state"><strong>Formulário indisponível</strong><p>Recupere a conexão e tente novamente.</p><a href="configuracoes?tab=database" class="btn btn-outline">Verificar Database</a></div>
<?php else: ?>
<form method="post" enctype="multipart/form-data" action="<?= e((int)$draft['id']>0?admin_route('project',['edit'=>(int)$draft['id']]):admin_route('project')) ?>" class="project-editor"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="save_project"><input type="hidden" name="id" value="<?= e($draft['id']) ?>">
  <div class="editor-main">
    <section class="workspace-panel editor-section"><div class="panel-header"><div><h2>Informações do projeto</h2><p>Título, categoria e descrição exibidos no portfólio.</p></div></div>
      <div class="admin-form">
        <div class="form-row"><label>Título<input name="title" required maxlength="120" value="<?= e($draft['title']) ?>" placeholder="Nome do projeto"></label><label>Categoria<select name="category"><?php foreach(['web'=>'Aplicação web','sistemas'=>'Sistema','desktop'=>'Desktop'] as $key=>$name): ?><option value="<?= e($key) ?>" <?= $draft['category']===$key?'selected':'' ?>><?= e($name) ?></option><?php endforeach; ?></select></label></div>
        <label>Descrição<textarea name="description" rows="5" required maxlength="2000" placeholder="Descreva o objetivo e sua atuação no projeto."><?= e($draft['description']) ?></textarea></label>
        <label>Tecnologias <span class="field-note">Separe as tecnologias por vírgula.</span><input name="technologies" maxlength="250" value="<?= e($draft['technologies']) ?>" placeholder="React, TypeScript, MySQL"></label>
      </div>
    </section>
    <section class="workspace-panel editor-section"><div class="panel-header"><div><h2>Links</h2><p>Informações opcionais para complementar o projeto.</p></div></div>
      <div class="admin-form">
        <div class="form-row"><label>Link do repositório<input type="url" name="code_url" maxlength="500" value="<?= e($draft['code_url']) ?>" placeholder="https://github.com/..."></label><label>Link do projeto<input type="url" name="live_url" maxlength="500" value="<?= e($draft['live_url']) ?>" placeholder="https://..."></label></div>

      </div>
    </section>
    <section class="workspace-panel editor-section project-image-section" data-project-image>
      <div class="panel-header"><div><h2>Imagem do projeto</h2><p>Escolha uma imagem para o cartão do projeto no portfólio.</p></div></div>
      <fieldset class="image-source"><legend>Origem da imagem</legend>
        <label><input type="radio" name="image_mode" value="upload" <?= $imageMode==='upload'?'checked':'' ?> <?= !$imageReady?'disabled':'' ?>><span><strong>Upload</strong><small>Enviar um arquivo</small></span></label>
        <label><input type="radio" name="image_mode" value="link" <?= $imageMode==='link'?'checked':'' ?>><span><strong>Link externo</strong><small>Usar uma URL</small></span></label>
        <label><input type="radio" name="image_mode" value="none" <?= $imageMode==='none'||(!$imageReady&&$imageMode==='upload')?'checked':'' ?>><span><strong>Sem imagem</strong><small>Apenas texto</small></span></label>
      </fieldset>
      <?php if(!$imageReady):?><p class="admin-alert">Para habilitar upload, execute a migration de imagens em <a href="configuracoes?tab=database">Database</a>. Links externos continuam disponíveis.</p><?php endif;?>
      <div class="image-editor-grid">
        <div class="image-preview" data-image-preview data-current-upload="<?= e($existingImage!==''?project_image_url((int)$draft['id'],true):'') ?>" aria-live="polite">
          <?php $preview=$imageMode==='upload'&&$existingImage!==''?project_image_url((int)$draft['id'],true):($imageMode==='link'&&valid_url($draft['image_url'])?$draft['image_url']:''); ?>
          <img data-preview-image alt="Pré-visualização da imagem do projeto" <?= $preview!==''?'src="'.e($preview).'"':'hidden' ?>>
          <div data-preview-placeholder <?= $preview!==''?'hidden':'' ?>><span aria-hidden="true">▧</span><strong>Pré-visualização</strong><small>Nenhuma imagem selecionada</small></div>
        </div>
        <div class="image-controls admin-form">
          <div data-image-upload>
            <label>Arquivo de imagem<input type="file" class="file-input" name="image" accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp" <?= !$imageReady?'disabled':'' ?>></label>
            <p class="field-note">JPG, PNG ou WebP · até 5 MB · máximo 4096 × 4096 px.</p>
            <?php if($existingImage!==''):?><p class="field-note">Imagem armazenada. Envie um novo arquivo apenas se desejar substituí-la.</p><?php endif;?>
          </div>
          <div data-image-link>
            <label>URL da imagem<input type="url" name="image_url" maxlength="500" value="<?= e($draft['image_url']) ?>" placeholder="https://exemplo.com/imagem.webp"></label>
            <p class="field-note">Use o endereço direto de uma imagem pública, não um link de compartilhamento do Drive.</p>
          </div>
          <p class="field-note" data-image-feedback role="status"></p>
          <?php if($existingImage!==''):?><p class="field-note">Ao salvar com Link externo ou Sem imagem, o arquivo enviado anteriormente será removido.</p><?php endif;?>
        </div>
      </div>
      <noscript><p class="field-note">Selecione a origem desejada antes de salvar. A pré-visualização de arquivos precisa de JavaScript.</p></noscript>
    </section>
  </div>
  <aside class="editor-side">
    <section class="workspace-panel editor-section"><div class="panel-header"><div><h2>Publicação</h2><p>Controle a visibilidade e a ordem do projeto.</p></div></div>
      <div class="admin-form">
        <label>Status do projeto<input name="status" maxlength="100" value="<?= e($draft['status']) ?>" placeholder="Ex.: Em produção"></label>
        <label>Ordem de exibição<input type="number" name="sort_order" required min="-100000" max="100000" value="<?= e($draft['sort_order']) ?>"><span class="field-note">O menor número aparece primeiro.</span></label>
        <label class="publish-checkbox check-label"><input type="checkbox" name="published" value="1" <?= (int)$draft['published']===1?'checked':'' ?>><span>Mostrar no site<small>Desmarque para salvar como rascunho.</small></span></label>
        <button class="btn btn-primary" type="submit">Salvar projeto</button><a class="btn btn-outline" href="projetos">Cancelar</a>
      </div>
    </section>
  </aside>
</form>
<?php endif; ?>

