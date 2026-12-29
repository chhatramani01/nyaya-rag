<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
require __DIR__.'/../src/init.php';
putenv('ANSWER_STYLE=grounded');putenv('ANSWER_MODE=evidence');putenv('PROVIDERS=');putenv('VECTOR_MODE=ri1');putenv('PINECONE_NAMESPACE=nyaya-v4');
$db=corpus();
$qs=json_decode(file_get_contents(__DIR__.'/v5/prompts.json'),true,flags:JSON_THROW_ON_ERROR);
if(count($qs)!==100)exit(3);
foreach($qs as $x){
    $q=$x['question'];$lang=$x['lang'];
    $started=microtime(true);
    $r=ask($db,new Cloud($started+9),$q,'',$lang,true);
    $packet=evidencePacket($q,$lang,$r['sources']);
    echo 'RETRIEVED '.json(['id'=>$x['id'],'docs'=>array_column($r['sources'],'id'),'mode'=>$r['mode'],'ms'=>(int)(1000*(microtime(true)-$started)),'hash'=>hash('sha256',json($packet))])."\n";
}
