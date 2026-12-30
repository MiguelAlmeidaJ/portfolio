<?php
declare(strict_types=1);
function analytics_today(): string {
    return (new DateTimeImmutable('now',new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d');
}
/** Aggregate only; no stored IP, user agent, cookies beyond the existing PHP session, or visitor IDs. */
function analytics_record(PDO $pdo): bool {
    if(is_admin()||($_SERVER['HTTP_DNT']??'')==='1'||($_SERVER['HTTP_SEC_GPC']??'')==='1')return false;
    $ua=(string)($_SERVER['HTTP_USER_AGENT']??'');
    if($ua===''||preg_match('/bot|crawler|spider|headless|preview|curl|wget/i',$ua))return false;
    $day=analytics_today();
    if(($_SESSION['analytics_day']??'')===$day && (int)($_SESSION['analytics_last']??0)>time()-10)return false;
    $newDay=($_SESSION['analytics_day']??'')!==$day?1:0;
    $stmt=$pdo->prepare('INSERT INTO portfolio_analytics_daily (visit_date,page_views,daily_sessions) VALUES (?,1,?) ON DUPLICATE KEY UPDATE page_views=page_views+1,daily_sessions=daily_sessions+VALUES(daily_sessions)');
    $stmt->execute([$day,$newDay]);
    $_SESSION['analytics_day']=$day;$_SESSION['analytics_last']=time();
    return true;
}
function analytics_report(PDO $pdo,int $days): array {
    if(!in_array($days,[7,30,90],true))$days=30;
    $end=new DateTimeImmutable(analytics_today(),new DateTimeZone('America/Sao_Paulo'));
    $start=$end->modify('-'.($days-1).' days');
    $stmt=$pdo->prepare('SELECT visit_date,page_views,daily_sessions FROM portfolio_analytics_daily WHERE visit_date BETWEEN ? AND ? ORDER BY visit_date');
    $stmt->execute([$start->format('Y-m-d'),$end->format('Y-m-d')]);$map=[];
    foreach($stmt->fetchAll() as $r)$map[$r['visit_date']]=$r;
    $rows=[];$views=0;$sessions=0;$active=0;
    for($date=$start;$date<=$end;$date=$date->modify('+1 day')){
        $key=$date->format('Y-m-d');$v=(int)($map[$key]['page_views']??0);$s=(int)($map[$key]['daily_sessions']??0);
        $rows[]=['date'=>$key,'views'=>$v,'sessions'=>$s];$views+=$v;$sessions+=$s;if($v>0)$active++;
    }
    return ['rows'=>$rows,'views'=>$views,'sessions'=>$sessions,'active'=>$active,'today'=>end($rows)['views']];
}
