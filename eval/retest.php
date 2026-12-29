<?php
declare(strict_types=1);
require __DIR__.'/../src/init.php';
if(PHP_SAPI!=='cli'||!in_array($argv[1]??'',['--check','--residual','--fallback'],true))exit(2);
$backup=$argv[1]==='--fallback';
$residual=$backup||$argv[1]==='--residual';
$pending=$residual?json_decode(file_get_contents(__DIR__.'/v4/retest.json'),true,flags:JSON_THROW_ON_ERROR):[];
putenv('GROQ_FALLBACK_MODEL=');putenv('RECORD_EVAL=1');putenv('ANSWER_MODE=evidence');
putenv('PINECONE_NAMESPACE=nyaya-v4');putenv('VECTOR_MODE=ri1');
putenv('PROVIDERS=groq');putenv('GROQ_MODEL='.($backup?'openai/gpt-oss-120b':'qwen/qwen3.8-27b'));
$first=json_decode(file_get_contents(__DIR__.'/v4/live.json'),true,flags:JSON_THROW_ON_ERROR);
$db=corpus();
$attempts=0;
foreach(file(__DIR__.'/v4/questions.tsv',FILE_IGNORE_NEW_LINES) as $i=>$line){
    if($residual&&(!$pending[$i]['retry']||$pending[$i]['status']!=='provider_unavailable'))continue;
    [$doc,,,$q]=explode("\t",$line);
    $cat=$doc==='-'?'':explode('-',$doc)[0];
    $lang=$i%2?'en':'ne';
    $prior=$first[$i];
    $retry=($i<90 && ($prior['status']!=='answered'||($prior['method']??'')==='editorial'));
    $time=microtime(true);$client=new Cloud($time+15);
    putenv('PROVIDERS='.($retry?($backup?'groq,openrouter,google':'groq'):''));
    $r=ask($db,$client,$q,$cat,$lang,true);
    $result=['id'=>$i+1,'retry'=>$retry,'ms'=>round((microtime(true)-$time)*1000),'mode'=>$r['mode'],'status'=>$r['status'],'ids'=>array_column($r['sources'],'id'),'choice'=>$r['claims'][0]['source']??null,'draft'=>$client->auditDraft,'attempts'=>$client->attempts,'proof'=>hash('sha256',json($r['claims']))];
    if($backup)$result['provider']=$r['provider']??null;
    echo 'RECHECK '.json($result)."\n";
    if($client->attempts){
        $attempts++;
        sleep(in_array(429,array_column($client->attempts,'code'))?28:($residual?14:6));
    }
}
echo 'SUMMARY '.json(compact('attempts'))."\n";
