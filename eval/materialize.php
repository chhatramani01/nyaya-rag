<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
require __DIR__.'/../src/init.php';
$db=corpus();
$bench=[];
foreach(file(__DIR__.'/v4/questions.tsv',FILE_IGNORE_NEW_LINES) as $i=>$line){
    [$doc,$num,$anchor,$q]=explode("\t",$line);
    $target=$doc==='-'?null:$doc.':section-'.$num;
    $bench[]=[$q,$doc==='-'?'':explode('-',$doc)[0],$target,$anchor,$i%2?'en':'ne'];
}
foreach(json_decode(file_get_contents(__DIR__.'/challenge.json'),true) as [$q,$type,$target]){
    $bench[]=[$q,$type,$target,'',preg_match('/[अ-ह]/u',$q)?'ne':'en'];
}
$backup=($argv[1]??'')==='--fallback';
$residual=$backup||($argv[1]??'')==='--residual';
$retry=$residual||($argv[1]??'')==='--retry';
$raw=json_decode(file_get_contents($retry?__DIR__.'/v4/retest.json':($argv[1]??__DIR__.'/v4/live.json')),true,flags:JSON_THROW_ON_ERROR);
if(count($raw)!==($retry?100:112))throw new Exception('Unexpected record count');
if($residual){
    $extra=json_decode(file_get_contents(__DIR__.($backup?'/v4/fallback.json':'/v4/residual.json')),true,flags:JSON_THROW_ON_ERROR);
    $todo=array_values(array_filter($raw,fn($r)=>$r['retry']&&$r['status']==='provider_unavailable'));
    if(array_column($extra,'id')!==array_column($todo,'id'))throw new Exception('Unexpected additional retries');
    foreach($extra as $item)$raw[$item['id']-1]=$item;
}
$saved=json_decode(file_get_contents(__DIR__.'/v4/outputs.json'),true,flags:JSON_THROW_ON_ERROR);
$out=[];
foreach($raw as $i=>$row){
    [$question,$category,$target,$anchor,$lang]=$bench[$i];
    if($i+1!==$row['id'])throw new Exception('Unexpected row order');
    if($residual&&!in_array($row['id'],array_column($extra,'id'),true))continue;
    if($retry&&!$backup&&$row['retry'])$row['provider']='groq';
    $sources=[];
    foreach(($retry?$row['ids']:$row['sources']) as $id){
        $s=rows($db,'SELECT '.COLUMNS.' FROM chunks c JOIN units u USING(uid) WHERE c.id=?',[$id])[0]??null;
        if(!$s||($category!=='' && $category!==$s['category']))throw new Exception('Invalid document');
        $sources[]=$s;
    }
    $gold=$target?rows($db,'SELECT body,heading,law,url FROM units WHERE uid=?',[$target])[0]:null;
    if($target&&!str_contains($gold['body'],$anchor))throw new Exception('Missing reference');
    if($retry){
        $n=$row['choice'];
        if($n!==null&&(!$row['retry']||!isset($sources[$n-1])))throw new Exception('Bad source');
        $claims=$n===null?[]:extractAnswer($sources,$n,'groq','model_selected',$question,$lang)['claims'];
        if((bool)$claims!==($row['status']==='answered'))throw new Exception('Invalid claim status');
    }else $claims=$saved[$i];
    foreach($claims as $claim)if(!isset($sources[$claim['source']-1])||!str_contains($sources[$claim['source']-1]['passage'],$claim['quote']))throw new Exception('Quote mismatch');
    if(hash('sha256',json($claims))!==$row['proof'])throw new Exception('Output drift at '.($i+1));
    $out[]=array_merge($row,compact('sources','question','category','target','anchor','lang','gold','claims'));
}
echo json($out);
