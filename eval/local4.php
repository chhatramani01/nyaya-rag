<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require dirname(__DIR__).'/src/init.php';
$db=corpus();$answers=[];$time=[];
foreach(file(__DIR__.'/v4/questions.tsv',FILE_IGNORE_NEW_LINES) as $i=>$line){
    [$doc,$num,,$q]=explode("\t",$line);
    if($doc==='-')continue;
    $gold=$doc.':section-'.$num;
    $t=hrtime(true);
    $ranked=retrieve($db,new Cloud,$q,explode('-',$doc)[0],false)['sources'];
    $time[]=(hrtime(true)-$t)/1000000;
    $ids=array_slice(array_values(array_unique(array_column($ranked,'uid'))),0,5);
    $index=array_search($gold,$ids,true);
    $answers[]=['id'=>$i+1,'rank'=>$index===false?null:$index+1,'ids'=>$ids];
}
sort($time);$n=count($answers);$ranks=array_filter(array_column($answers,'rank'));
echo json_encode(['n'=>$n,'first'=>count(array_keys($ranks,1,true)),'hit5'=>count($ranks),'mrr5'=>array_sum(array_map(fn($r)=>1/$r,$ranks))/$n,'p95'=>round($time[(int)ceil(.95*$n)-1],3),'rows'=>$answers],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n";
