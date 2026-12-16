<?php
declare(strict_types=1);
// Only aggregate daily radio/podcast duration survives the detail retention window.
// A setting is explicit; absence or invalidity means the existing 30-day policy.
const SN_STATS_RETENTION=['30','365','forever'];

function sn_stats_retention(array $home): string {
    $value=$home['stats_retention']??'30';
    return in_array($value,SN_STATS_RETENTION,true)?$value:'30';
}
function sn_stats_day_valid(mixed $day): bool {
    return is_string($day)&&preg_match('/^\d{4}-\d{2}-\d{2}$/D',$day)
        && checkdate((int)substr($day,5,2),(int)substr($day,8,2),(int)substr($day,0,4));
}
function sn_stats_seconds(mixed $v): int {
    return is_int($v)||is_float($v)?max(0,min(86400,(int)$v)):0;
}
function sn_stats_totals(array $row): array {
    return ['radio'=>sn_stats_seconds($row['radio']??0),'podcast'=>sn_stats_seconds($row['podcast']??0)];
}
function sn_stats_archive(array &$h,int $now): void {
    $retention=sn_stats_retention($h);
    $today=gmdate('Y-m-d',$now);
    $detail=gmdate('Y-m-d',$now-29*86400);
    if ($retention==='30') unset($h['stats_archive']);
    else {
        $cut=$retention==='365'?gmdate('Y-m-d',$now-364*86400):'0001-01-01';
        $archive=[];
        // No names, identifiers, per-hour patterns or individual episodes.
        foreach ([$h['stats_archive']??[],$h['days']??[]] as $source)
            foreach ($source as $day=>$row) {
                if (!sn_stats_day_valid($day)||$day<$cut||$day>=$detail||!is_array($row)) continue;
                $totals=sn_stats_totals($row);
                if ($totals['radio']||$totals['podcast']) $archive[$day]=$totals;
            }
        ksort($archive);
        $h['stats_archive']=$archive;
    }
    // Hours are optional measurements, not inferred from delayed server receipt.
    $hourNow=intdiv($now,3600);$hourCut=intdiv($now,86400)*24-29*24;
    $hours=[];
    foreach ($h['stats_hours']??[] as $hour=>$row)
        if (is_int($hour)&&$hour>=$hourCut&&$hour<=$hourNow&&is_array($row))
            $hours[$hour]=['radio'=>max(0,min(3600,(int)($row['radio']??0))),
                'podcast'=>max(0,min(3600,(int)($row['podcast']??0)))];
    if ($hours) $h['stats_hours']=$hours; else unset($h['stats_hours']);
}
function sn_stats_accept_hour(array &$h,array $r,int $now): void {
    $hour=$r['hour']??null;
    if (!is_int($hour)||$hour<intdiv($now,86400)*24-29*24||$hour>intdiv($now,3600)) return;
    $kind=$r['kind'];
    if (!in_array($kind,['radio','podcast'],true)) return;
    $h['stats_hours'][$hour][$kind]=min(3600,(int)($h['stats_hours'][$hour][$kind]??0)+$r['seconds']);
}
function sn_stats_set_retention(array &$u,string $choice,int $now): void {
    if (!in_array($choice,SN_STATS_RETENTION,true)) throw new RadioAccountError('Plazo de estadísticas no válido.',400);
    $h=&$u['home'];$h??=[];
    // Apply the OLD policy before changing it: never resurrect expired data.
    sn_stats_archive($h,$now);
    $cut=gmdate('Y-m-d',$now-29*86400);
    $h['days']=array_filter($h['days']??[],static fn($day)=>sn_stats_day_valid($day)&&$day>=$cut&&$day<=gmdate('Y-m-d',$now),ARRAY_FILTER_USE_KEY);
    if (sn_stats_retention($h)!==$choice) {
        $h['stats_retention']=$choice;
        $h['stats_retention_changed']=$now;
    }
    sn_stats_archive($h,$now);
}
function sn_stats_report(array $u,?int $now=null): array {
    $now??=time();$h=$u['home']??[];
    sn_stats_archive($h,$now);
    $today=gmdate('Y-m-d',$now);$cut=gmdate('Y-m-d',$now-29*86400);
    $days=[];
    foreach ($h['days']??[] as $day=>$row) {
        if (!sn_stats_day_valid($day)||$day<$cut||$day>$today||!is_array($row)) continue;
        // The current account already stores these aggregate counters for 30 days.
        $days[$day]=sn_stats_totals($row)+array_intersect_key($row,array_flip(['stations','podcasts','podcast_names']));
    }
    ksort($days);
    $completed=[];
    // Actual automatic playback progress, never a manually selected "done" label.
    // These are unique current episode records with finished=true, not lifetime totals.
    foreach ($u['episode_states']??[] as $state) {
        $p=$state['progress']??null;
        if (!is_array($p)||($p['finished']??false)!==true||!empty($p['preview'])||!is_int($p['at']??null)) continue;
        $day=gmdate('Y-m-d',intdiv($p['at'],1000));
        if ($day<$cut||$day>$today) continue;
        $completed[$day]=($completed[$day]??0)+1;
    }
    return ['today'=>$today,'detailCut'=>$cut,'retention'=>sn_stats_retention($h),
        'retentionChanged'=>$h['stats_retention_changed']??null,'tracking'=>($h['tracking']??false)===true,
        'days'=>(object)$days,'archive'=>(object)($h['stats_archive']??[]),
        'hours'=>(object)($h['stats_hours']??[]),'completed'=>(object)$completed];
}
function sn_stats_range(array $report,string $period): array {
    $today=$report['today'];$now=strtotime($today.'T00:00:00Z');
    $retention=$report['retention'];
    if (!in_array($period,['7','30','90','365','month','year','all'],true)) throw new RadioAccountError('Periodo desconocido.',400);
    if ($retention==='30'&&in_array($period,['90','365','year','all'],true)) throw new RadioAccountError('Amplía antes el plazo de conservación.',400);
    if ($period==='all'&&$retention!=='forever') throw new RadioAccountError('Periodo no disponible.',400);
    $cut=$retention==='30'?$report['detailCut']:($retention==='365'?gmdate('Y-m-d',$now-364*86400):'0001-01-01');
    $rows=array_replace((array)$report['archive'],(array)$report['days']);
    $keys=array_keys($rows);sort($keys,SORT_STRING);
    $start=match($period) {
        'month'=>substr($today,0,7).'-01','year'=>substr($today,0,4).'-01-01',
        'all'=>$keys[0]??$today,
        default=>gmdate('Y-m-d',$now-((int)$period-1)*86400)
    };
    $start=max($start,$cut);
    $out=array_filter($rows,static fn($key)=>$key>=$start&&$key<=$today,ARRAY_FILTER_USE_KEY);
    ksort($out);
    return [$start,$today,$out];
}
function sn_stats_csv(array $report,string $period): string {
    [$start,$end,$rows]=sn_stats_range($report,$period);
    $csv="\xEF\xBB\xBFfecha;radio_segundos;podcasts_segundos;total_segundos\r\n";
    foreach ($rows as $day=>$row) {
        $t=sn_stats_totals($row);
        $csv.=$day.';'.$t['radio'].';'.$t['podcast'].';'.($t['radio']+$t['podcast'])."\r\n";
    }
    return $csv;
}
function sn_stats_download(array $fields): never {
    $period=$fields['period']??'30';
    if (!is_string($period)) throw new RadioAccountError('Periodo no válido.',400);
    $csv=sn_stats_csv(sn_stats_report(radio_listener()),$period);
    header('Cache-Control: no-store');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="Sintonauta-estadisticas-'.gmdate('Y-m-d').'.csv"');
    echo $csv;exit;
}
