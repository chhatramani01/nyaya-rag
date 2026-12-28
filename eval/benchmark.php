<?php
require __DIR__.'/../src/init.php';
$db=corpus();
$api=new Cloud;
$cases=json_decode(file_get_contents(__DIR__.(in_array('--challenge',$argv,true)?'/challenge.json':'/cases.json')),true,flags:JSON_THROW_ON_ERROR);
$local=in_array('--embeddinggemma',$argv,true);
$live=in_array('--pinecone',$argv,true);
$bank=[];
if ($local) {
    if (cfg('VECTOR_MODE')!=='embeddinggemma') exit(2);
    // Restricted dense evaluation. One passage per provision; exact cosine, no Pinecone.
    $pool=rows($db,"SELECT c.*,u.category FROM chunks c JOIN units u ON u.uid=c.uid WHERE u.category='constitution' AND c.pos=0 AND u.kind='section' ORDER BY c.id");
    foreach (array_chunk($pool,4) as $batch) {
        foreach (vectorRecords($api,$batch) as $v) $bank[$v['uid']]=$v['embedding'];
    }
}
function cosine(array $a,array $b): float {
    $dot=$na=$nb=0;
    foreach ($a as $i=>$x) { $dot+=$x*$b[$i]; $na+=$x*$x; $nb+=$b[$i]*$b[$i]; }
    return $dot/sqrt($na*$nb);
}
$report=[];$times=[];$total=0;$mrr=0;$hits=0;$first=0;
foreach ($cases as [$q,$type,$gold]) {
    if ($local && $type!=='constitution') continue;
    $start=hrtime(true);
    if ($local) {
        $v=$api->embed(['task: search result | query: '.$q])[0];
        $scores=array_map(fn($vec)=>cosine($vec,$v),$bank);
        arsort($scores);
        $ids=array_keys($scores);
    } else {
        $r=retrieve($db,$api,$q,$type,$live);
        if ($live && $r['mode']!=='hybrid') throw new RuntimeException('Hybrid retrieval unavailable');
        $ids=array_values(array_unique(array_column($r['sources'],'uid')));
    }
    $times[]=(hrtime(true)-$start)/1e6;
    $index=array_search($gold,array_slice($ids,0,5),true);
    $rank=$index===false?null:$index+1;
    $total++; $hits+=(int)($rank!==null); $first+=(int)($rank===1); $mrr+=$rank ? 1/$rank : 0;
    $report[]=compact('q','gold','rank')+['first'=>$ids[0]??null];
}
sort($times);
echo json_encode(['mode'=>$local?'embeddinggemma-local':($live?'hybrid':'lexical'),'questions'=>$total,
    'pool'=>$local?count($bank):(int)$db->query('SELECT units FROM meta')->fetchColumn(),
    'hit@1'=>$first/$total,'hit@5'=>$hits/$total,'MRR@5'=>$mrr/$total,
    'p95_ms'=>round($times[(int)ceil(.95*$total)-1],2),'cases'=>$report],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE),"\n";
if (!in_array('--challenge',$argv,true) && !$local && !$live && $hits/$total<.80) exit(1);
