<header class="workspace-heading"><div><h1>Projetos</h1><p>Gerencie, organize e publique os trabalhos do seu portfólio.</p></div><a href="novo-projeto" class="btn btn-primary"><span aria-hidden="true">＋</span> Novo projeto</a></header>
<section class="workspace-panel">
  <div class="panel-header"><div><h2>Projetos cadastrados</h2><p><?= $databaseError||$listError?'Não foi possível consultar os projetos.':e($total).' '.($total===1?'projeto encontrado':'projetos encontrados') ?></p></div></div>
  <form class="filter-form" method="get" action="projetos">
    <label>Buscar<input name="q" type="search" value="<?= e($search) ?>" maxlength="120" placeholder="Nome, descrição ou tecnologia"></label>
    <label>Categoria<select name="category"><option value="">Todas</option><?php foreach(['web'=>'Aplicação web','sistemas'=>'Sistema','desktop'=>'Desktop'] as $key=>$name): ?><option value="<?= e($key) ?>" <?= $categoryFilter===$key?'selected':'' ?>><?= e($name) ?></option><?php endforeach; ?></select></label>
    <label>Publicação<select name="publication"><option value="">Todas</option><option value="published" <?= $publicationFilter==='published'?'selected':'' ?>>Publicados</option><option value="draft" <?= $publicationFilter==='draft'?'selected':'' ?>>Rascunhos</option></select></label>
    <button class="btn btn-outline" type="submit">Filtrar</button>
    <?php if($search!==''||$categoryFilter!==''||$publicationFilter!==''): ?><a href="projetos" class="panel-link filter-clear">Limpar</a><?php endif; ?>
  </form>
  <?php if ($databaseError||$listError): ?>
    <p class="empty-state">Os dados dos projetos estão indisponíveis neste momento.</p>
  <?php elseif (!$projects): ?>
    <div class="empty-state"><span class="empty-symbol" aria-hidden="true">▦</span><strong><?= $search!==''||$categoryFilter!==''||$publicationFilter!==''?'Nenhum resultado para os filtros':'Nenhum projeto cadastrado' ?></strong><p><?= $search!==''||$categoryFilter!==''||$publicationFilter!==''?'Ajuste a busca ou limpe os filtros.':'Adicione seu primeiro projeto para começar.' ?></p></div>
  <?php else: ?>
    <div class="table-scroll project-table-wrap"><table class="project-table"><thead><tr><th scope="col">Projeto</th><th scope="col">Categoria</th><th scope="col">Ordem</th><th scope="col">Visibilidade</th><th scope="col">Ações</th></tr></thead><tbody>
      <?php foreach($projects as $p): ?><tr>
        <td><div class="project-cell"><span class="project-avatar" aria-hidden="true"><?= e(['web'=>'WEB','sistemas'=>'SYS','desktop'=>'APP'][$p['category']]??'PRJ') ?></span><div><a class="project-name" href="editar-projeto?edit=<?= e($p['id']) ?>"><?= e($p['title']) ?></a><?php if($p['technologies']!==''): ?><small><?= e($p['technologies']) ?></small><?php endif; ?></div></div></td>
        <td><?= e(admin_category($p['category'])) ?></td><td class="order-cell"><?= e($p['sort_order']) ?></td><td><?php admin_project_badge($p); ?></td>
        <td><div class="action-group"><a class="action-btn" href="editar-projeto?edit=<?= e($p['id']) ?>">Editar</a>
          <form method="post" action="projetos"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="toggle_project"><input type="hidden" name="id" value="<?= e($p['id']) ?>"><button type="submit" class="action-btn"><?= (int)$p['published']===1?'Ocultar':'Publicar' ?></button></form>
          <form method="post" action="projetos" data-confirm="Excluir este projeto permanentemente?"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="delete_project"><input type="hidden" name="id" value="<?= e($p['id']) ?>"><button type="submit" class="action-btn action-danger">Excluir</button></form>
        </div></td>
      </tr><?php endforeach; ?>
    </tbody></table></div>
    <?php admin_pagination('projects',$page,$pages,['q'=>$search,'category'=>$categoryFilter,'publication'=>$publicationFilter]); ?>
  <?php endif; ?>
</section>

