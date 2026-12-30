<header class="workspace-heading"><div><h1>Mensagens</h1><p><?= $summary['unread']===null?'Acompanhe os contatos recebidos pelo formulário.':e($summary['unread']).' '.($summary['unread']===1?'mensagem não lida':'mensagens não lidas').' na caixa de entrada.' ?></p></div><a href="../#contato" target="_blank" rel="noopener" class="btn btn-outline">Ver formulário ↗</a></header>
<section class="workspace-panel">
  <div class="panel-header"><div><h2>Caixa de entrada</h2><p><?= $databaseError||$listError?'Não foi possível consultar as mensagens.':e($total).' '.($total===1?'mensagem encontrada':'mensagens encontradas') ?></p></div></div>
  <form class="filter-form message-filter" method="get" action="mensagens">
    <label>Buscar<input name="q" type="search" value="<?= e($search) ?>" maxlength="120" placeholder="Nome, assunto, e-mail ou mensagem"></label>
    <label>Status<select name="status"><option value="">Todas</option><option value="unread" <?= $messageFilter==='unread'?'selected':'' ?>>Não lidas</option><option value="read" <?= $messageFilter==='read'?'selected':'' ?>>Lidas</option></select></label>
    <button class="btn btn-outline" type="submit">Filtrar</button><?php if($search!==''||$messageFilter!==''): ?><a href="mensagens" class="panel-link filter-clear">Limpar</a><?php endif; ?>
  </form>
  <?php if($databaseError||$listError): ?><p class="empty-state">A caixa de entrada está indisponível.</p>
  <?php elseif(!$messages): ?><div class="empty-state"><span class="empty-symbol" aria-hidden="true">✉</span><strong><?= $search!==''||$messageFilter!==''?'Nenhuma mensagem encontrada':'Nenhuma mensagem recebida' ?></strong><p><?= $search!==''||$messageFilter!==''?'Ajuste os filtros da busca.':'Quando alguém enviar o formulário de contato, a mensagem aparecerá aqui.' ?></p></div>
  <?php else: ?><div class="inbox-list">
    <?php foreach($messages as $m): ?><article class="inbox-card <?= (int)$m['is_read']===0?'unread':'' ?>">
      <div class="inbox-card-header"><div><span class="status-badge <?= (int)$m['is_read']===0?'status-live':'status-draft' ?>"><span aria-hidden="true"></span><?= (int)$m['is_read']===0?'Não lida':'Lida' ?></span><h3><?= e($m['subject']) ?></h3><p><?= e($m['name']) ?> · <?= e($m['email']) ?></p></div><time><?= e($m['created_at']) ?> (servidor)</time></div>
      <p class="message-content"><?= e($m['message']) ?></p>
      <div class="action-group inbox-actions">
        <a class="action-btn" href="mailto:<?= e(rawurlencode($m['email'])) ?>?subject=<?= e(rawurlencode('Re: '.$m['subject'])) ?>">Responder ↗</a>
        <form method="post" action="mensagens"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="<?= (int)$m['is_read']===0?'read_message':'unread_message' ?>"><input type="hidden" name="id" value="<?= e($m['id']) ?>"><button type="submit" class="action-btn"><?= (int)$m['is_read']===0?'Marcar como lida':'Marcar como não lida' ?></button></form>
        <form method="post" action="mensagens" data-confirm="Excluir esta mensagem permanentemente?"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="delete_message"><input type="hidden" name="id" value="<?= e($m['id']) ?>"><button type="submit" class="action-btn action-danger">Excluir</button></form>
      </div>
    </article><?php endforeach; ?>
  </div><?php admin_pagination('messages',$page,$pages,['q'=>$search,'status'=>$messageFilter]); ?><?php endif; ?>
</section>
