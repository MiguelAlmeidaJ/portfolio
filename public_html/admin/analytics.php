<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/private/portfolio/bootstrap.php';
require dirname(__DIR__,2).'/private/portfolio/admin_layout.php';
require dirname(__DIR__,2).'/private/portfolio/analytics.php';
security_headers();start_session();
admin_legacy_redirect(admin_route('analytics',array_intersect_key($_GET,array_flip(['tab','edit','days']))));
if(!is_admin()){header('Location: ./',true,303);exit;}
$days=(int)($_GET['days']??30);if(!in_array($days,[7,30,90],true))$days=30;
$report=null;
try{$report=analytics_report(database(),$days);}catch(Throwable $e){error_log('Portfolio analytics report: '.$e->getMessage());}
admin_navigation_start('analytics','Analytics',csrf_token());
?>
<header class="workspace-heading"><div><h1>Analytics</h1><p>Acompanhe as visualizações registradas no portfólio.</p></div></header>
<?php if(!$report):?><section class="workspace-panel empty-state"><strong>Analytics indisponível</strong><p>Execute as migrações pendentes e confirme a conexão com o banco.</p><a class="btn btn-primary" href="configuracoes?tab=database">Abrir Database ↗</a></section>
<?php else:?>
<nav class="cms-tabs" aria-label="Período do relatório"><?php foreach([7,30,90] as $v):?><a href="?days=<?=$v?>" <?=$days===$v?'class="active" aria-current="page"':''?>><?=$v?> dias</a><?php endforeach;?></nav>
<section class="dashboard-metrics" aria-label="Resumo de visitas"><?php foreach([['Visualizações','views'],['Sessões por dia (soma)','sessions'],['Visualizações hoje','today'],['Dias com atividade','active']] as [$label,$key]):?><article class="metric-card"><div class="metric-top"><?=e($label)?></div><strong><?=e(number_format($report[$key],0,',','.'))?></strong></article><?php endforeach;?></section>
<section class="workspace-panel"><div class="panel-header"><div><h2>Visualizações por dia</h2><p>Fuso horário de Brasília · últimos <?=$days?> dias</p></div></div>
<?php if(!$report['views']):?><div class="empty-state"><strong>Ainda não há visualizações registradas</strong><p>Os números começarão a aparecer conforme o site receber acessos após a atualização.</p></div><?php else:
$scale=max(1,max(array_column($report['rows'],'views')));
?><div class="analytics-scale"><span><?=e(number_format($scale,0,',','.'))?> visualizações</span></div><div class="analytics-chart" data-days="<?=e($days)?>" role="img" aria-label="Histórico de visualizações diárias; valores exatos na tabela abaixo"><?php foreach($report['rows'] as $r):?><div class="analytics-bar" title="<?=e($r['date'].' · '.$r['views'].' visualizações')?>"><meter min="0" max="<?=$scale?>" value="<?=e($r['views'])?>" aria-label="<?=e($r['date'])?>"></meter></div><?php endforeach;?></div><div class="analytics-axis"><span><?=e($report['rows'][0]['date'])?></span><span><?=e(end($report['rows'])['date'])?></span></div><?php endif;?>
<details class="analytics-details"><summary>Consultar valores diários</summary><div class="table-scroll"><table><thead><tr><th>Data</th><th>Visualizações</th><th>Sessões diárias</th></tr></thead><tbody><?php foreach(array_reverse($report['rows']) as $r):?><tr><td><?=e($r['date'])?></td><td><?=e($r['views'])?></td><td><?=e($r['sessions'])?></td></tr><?php endforeach;?></tbody></table></div></details>
</section>
<section class="workspace-panel analytics-note"><h2>Como os dados são contabilizados</h2><p>Somente acessos com JavaScript e sessão ativa, limitados a um registro por sessão a cada 10 segundos. A soma de sessões diárias pode contar o mesmo visitante em dias diferentes; não equivale a pessoas únicas. Acessos do administrador autenticado, robôs conhecidos e pedidos com preferência de não rastreamento são ignorados. O banco guarda somente totais diários, sem IP, identificação individual ou histórico anterior à ativação.</p></section>
<?php endif;admin_navigation_end();?>
