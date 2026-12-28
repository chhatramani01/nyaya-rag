<?php
// Deliberately restricted experiment. Use the same candidate pool in all three arms.
require __DIR__.'/../src/init.php';
if (cfg('VECTOR_MODE')!=='embeddinggemma') throw new RuntimeException('Start EmbeddingGemma 2 first');
$db=corpus();
$api=new Cloud;
$cases=json_decode(file_get_contents(__DIR__.'/challenge.json'),true,flags:JSON_THROW_ON_ERROR);
$docs=['act-033','act-312','act-359','rules-004','rules-006','constitution-000'];
$pool=rows($db,'SELECT '.COLUMNS." FROM chunks c JOIN units u ON u.uid=c.uid WHERE u.doc IN (?,?,?,?,?,?) AND u.kind='section' AND c.pos=0 ORDER BY c.id",$docs);
$bank=[];
foreach (array_chunk($pool,4) as $batch) {
    foreach (vectorRecords($api,$batch) as $v) $bank[$v['uid']]=$v['embedding'];
}
$report=['scope'=>$docs,'candidates'=>count($pool),'cases'=>[]];
foreach ($cases as [$q,$type,$gold]) {
    if (!isset($bank[$gold])) throw new Exception($gold);
    $v=$api->embed(['task: search result | query: '.$q])[0];
    [,,$tokens]=plan($q,$type);
    $scores=[];
    foreach ($pool as $row) {
        if ($row['category']!==$type) continue;
        $uid=$row['uid'];
        $scores[$uid]=array_sum(array_map(fn($a,$b)=>$a*$b,$v,$bank[$uid]));
    }
    arsort($scores);
    $dense=array_keys($scores);
    $sparse=[];
    if ($tokens) {
        $match=implode(' OR ',array_map(fn($t)=>'"'.$t.'"',$tokens));
        $sparse=array_column(rows($db,"SELECT c.uid FROM terms JOIN chunks c ON c.id=terms.rowid JOIN units u ON u.uid=c.uid WHERE terms MATCH ? AND u.category=? AND u.doc IN (?,?,?,?,?,?) AND u.kind='section' AND c.pos=0 ORDER BY bm25(terms,5.0,10.0,1.0),c.id LIMIT 30",[$match,$type,...$docs]),'uid');
    }
    $fused=[];
    foreach ([$sparse,array_slice($dense,0,30)] as $list) {
        foreach ($list as $i=>$id) $fused[$id]=($fused[$id]??0)+1/(61+$i);
    }
    arsort($fused);
    $result=compact('q','gold');
    foreach (['bm25'=>$sparse,'dense'=>$dense,'rrf'=>array_keys($fused)] as $name=>$ids) {
        $pos=array_search($gold,array_slice($ids,0,5),true);
        $result[$name]=$pos===false?null:$pos+1;
    }
    $report['cases'][]=$result;
}
foreach (['bm25','dense','rrf'] as $name) {
    $a=array_column($report['cases'],$name);
    $report[$name]=['hit@1'=>count(array_filter($a,fn($x)=>$x===1))/count($a),
        'hit@5'=>count(array_filter($a))/count($a),'MRR@5'=>array_sum(array_map(fn($x)=>$x?1/$x:0,$a))/count($a)];
}
echo json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE),"\n";
