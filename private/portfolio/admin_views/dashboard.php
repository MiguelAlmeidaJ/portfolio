<header class="workspace-heading">
  <div><h1>Dashboard</h1><p>Olá, Miguel. Acompanhe o conteúdo do seu portfólio em um só lugar.</p></div>
  <a href="novo-projeto" class="btn btn-primary"><span aria-hidden="true">＋</span> Novo projeto</a>
</header>
<section class="dashboard-metrics" aria-label="Resumo do portfólio">
  <?php foreach ([
    ['Projetos',$summary['total'],'projetos','Ver projetos','▦'],
    ['Publicados',$summary['published'],'projetos?publication=published','Ver publicados','✓'],
    ['Rascunhos',$summary['drafts'],'projetos?publication=draft','Ver rascunhos','◫'],
    ['Mensagens não lidas',$summary['unread'],'mensagens?status=unread','Abrir caixa de entrada','✉'],
  ] as [$metric,$value,$url,$link,$symbol]): ?>
  <article class="metric-card"><div class="metric-top"><span><?= e($metric) ?></span><span class="metric-icon" aria-hidden="true"><?= e($symbol) ?></span></div><strong><?= $value===null?'—':e($value) ?></strong><a href="<?= e($url) ?>"><?= e($link) ?> <span aria-hidden="true">↗</span></a></article>
  <?php endforeach; ?>
</section>
<div class="dashboard-columns">
  <section class="workspace-panel recent-panel">
    <div class="panel-header"><div><h2>Projetos recentes</h2><p>Últimos projetos cadastrados.</p></div><a href="projetos" class="panel-link">Ver todos ↗</a></div>
    <?php if($summary['total']===null || $listError): ?><p class="empty-state">Conteúdo indisponível. Verifique a conexão e as tabelas.</p>
    <?php elseif(!$recentProjects): ?><div class="empty-state"><strong>Nenhum projeto ainda</strong><p>Cadastre seu primeiro trabalho para exibi-lo no portfólio.</p><a href="novo-projeto" class="btn btn-primary">Cadastrar projeto</a></div>
    <?php else: ?><div class="recent-list">
      <?php foreach($recentProjects as $p): ?><a class="recent-row" href="editar-projeto?edit=<?= e($p['id']) ?>"><span class="project-avatar" aria-hidden="true"><?= e(['web'=>'WEB','sistemas'=>'SYS','desktop'=>'APP'][$p['category']]??'PRJ') ?></span><span class="recent-copy"><strong><?= e($p['title']) ?></strong><small><?= e(admin_category($p['category'])) ?></small></span><?php admin_project_badge($p); ?><span class="row-arrow" aria-hidden="true">↗</span></a><?php endforeach; ?>
    </div><?php endif; ?>
  </section>
  <section class="workspace-panel recent-panel">
    <div class="panel-header"><div><h2>Últimas mensagens</h2><p>Contatos enviados pelo site.</p></div><a href="mensagens" class="panel-link">Ver todas ↗</a></div>
    <?php if($summary['messages']===null): ?><p class="empty-state">Caixa de entrada indisponível.</p>
    <?php elseif(!$recentMessages): ?><div class="empty-state"><span class="empty-symbol" aria-hidden="true">✉</span><strong><?= $summary['messages']>0?'Não foi possível carregar os contatos recentes.':'Caixa de entrada vazia' ?></strong><p><?= $summary['messages']>0?'Tente abrir a página de mensagens.':'As novas mensagens do formulário aparecerão aqui.' ?></p><a class="panel-link" href="mensagens">Abrir mensagens ↗</a></div>
    <?php else: ?><div class="recent-list">
      <?php foreach($recentMessages as $m): ?><a class="recent-row message-row" href="mensagens?q=<?= e(urlencode((string)$m['subject'])) ?>"><span class="message-indicator <?= (int)$m['is_read']===0?'unread':'' ?>" aria-hidden="true"></span><span class="recent-copy"><strong><?= e($m['subject']) ?></strong><small><?= e($m['name']) ?> · <?= (int)$m['is_read']===0?'Nova':'Lida' ?></small></span><span class="row-arrow" aria-hidden="true">↗</span></a><?php endforeach; ?>
    </div><?php endif; ?>
  </section>
</div>
<section class="workspace-panel quick-panel"><div><h2>Gerenciar conteúdo</h2><p>Textos, experiências, habilidades, currículo e certificados.</p></div><a href="conteudo" class="btn btn-outline">Abrir conteúdo ↗</a></section>
<section class="workspace-panel quick-panel"><div><h2>Analytics do portfólio</h2><p>Consulte visualizações e sessões registradas por dia.</p></div><a href="analytics" class="btn btn-outline">Ver Analytics ↗</a></section>
<section class="workspace-panel quick-panel"><div><h2>Configurações do site</h2><p>Atualize a identidade visual e acompanhe a saúde do banco de dados.</p></div><a href="configuracoes" class="btn btn-outline">Abrir configurações ↗</a></section>

