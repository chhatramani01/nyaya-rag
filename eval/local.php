<?php
require __DIR__.'/../src/init.php';
$db=corpus();
foreach (['cases','challenge','transfer'] as $file) {
    $cases=json_decode(file_get_contents(__DIR__."/$file.json"),true);
    $t=$r=$rows=[];
    for($pass=0;$pass<3;$pass++)foreach ($cases as [$q,$cat,$gold]){
        $start=hrtime(true);
        $sources=retrieve($db,new Cloud,$q,$cat,false)['sources'];
        $ms=round((hrtime(true)-$start)/1e6,3); $t[]=$ms;
        $ids=array_values(array_unique(array_column($sources,'uid')));
        $idx=array_search($gold,array_slice($ids,0,5),true);
        if(!$pass) {
            $rank=$idx===false?null:$idx+1;
            $r[]=$rank;
            $rows[]=compact('q','cat','gold','ids','rank');
        }
    }
    sort($t);$n=count($r);
    $reports[$file]=['n'=>$n,'hit1'=>count(array_keys($r,1,true)),'hit5'=>count(array_filter($r)),
        'mrr5'=>array_sum(array_map(fn($rank)=>$rank?1/$rank:0,$r))/$n,
        'p50'=>$t[intdiv(count($t),2)],'p95'=>$t[ceil(.95*count($t))-1],'rows'=>$rows];
}
echo json_encode($reports,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n";
