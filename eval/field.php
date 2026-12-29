<?php
declare(strict_types=1);
require __DIR__.'/../src/init.php';
if(PHP_SAPI!=='cli'||($argv[1]??'')!=='--public-questions')exit(2);
putenv('GROQ_FALLBACK_MODEL=');putenv('GROQ_MODEL=openai/gpt-oss-20b');putenv('RECORD_EVAL=1');
putenv('PINECONE_NAMESPACE=nyaya-v4');putenv('VECTOR_MODE=ri1');putenv('ANSWER_MODE=evidence');
putenv('PROVIDERS=groq,openrouter,google');
$db=corpus();
$cases=[];
foreach(file(__DIR__.'/v4/questions.tsv',FILE_IGNORE_NEW_LINES) as $i=>$line){
    [$doc,,,$q]=explode("\t",$line);
    $cases[]=[$q,$doc==='-'?'':explode('-',$doc)[0],$i%2?'en':'ne'];
}
if(count($cases)!==100)exit(1);
foreach(json_decode(file_get_contents(__DIR__.'/challenge.json'),true) as [$q,$cat])$cases[]=[$q,$cat,preg_match('/[अ-ह]/u',$q)?'ne':'en'];
$accepted=$hybrid=0;
foreach($cases as $i=>[$q,$category,$lang]){
    $time=microtime(true);$api=new Cloud($time+webBudget());
    $r=ask($db,$api,$q,$category,$lang,true);
    $ms=round((microtime(true)-$time)*1000);
    $r['sources']=array_column($r['sources'],'id');
    $r['choice']=$r['claims'][0]['source']??null;
    $r['draft']=$api->auditDraft;
    $r['proof']=hash('sha256',json($r['claims']));
    unset($r['claims']);
    $r['attempts']=$api->attempts;
    $accepted+=(int)($r['status']==='answered');$hybrid+=(int)($r['mode']==='hybrid');
    echo 'CASE '.json(['id'=>$i+1,'ms'=>$ms]+$r)."\n";
    if($api->attempts)sleep(in_array(429,array_column($api->attempts,'code'))?14:4);
}
echo 'SUMMARY '.json(compact('accepted','hybrid'))."\n";
