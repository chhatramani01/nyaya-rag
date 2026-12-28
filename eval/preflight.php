<?php
declare(strict_types=1);
// Real providers, public questions only. Never use a production namespace here.
require __DIR__.'/../src/init.php';
if (PHP_SAPI!=='cli' || ($argv[1]??'')!=='--allow-live-test') exit(2);
$names=[];
foreach (['google'=>'GEMINI','groq'=>'GROQ','openrouter'=>'OPENROUTER'] as $n=>$prefix)
    if (cfg($prefix.'_API_KEY')!=='') $names[]=$n;
if (!in_array('google',$names,true)) throw new RuntimeException('Google key required');
putenv('PROVIDERS='.implode(',',$names));
putenv('VECTOR_MODE=gemini');
putenv('PINECONE_NAMESPACE=check-'.bin2hex(random_bytes(10)));
$db=corpus();
$ns=space($db);
echo 'START '.json(['providers'=>$names,'test_namespace'=>$ns]).PHP_EOL;
$api=new Cloud;
$cases=json_decode(file_get_contents(__DIR__.'/challenge.json'),true,flags:JSON_THROW_ON_ERROR);
$pool=[];
$pick=function(string $uid) use ($db,&$pool) {
    $r=rows($db,'SELECT '.COLUMNS.' FROM chunks c JOIN units u ON u.uid=c.uid WHERE c.uid=? ORDER BY c.id LIMIT 1',[$uid])[0];
    $pool[$r['id']]=$r;
};
$pick('constitution-000:section-31');
$pick('constitution-000:section-30');
foreach ($cases as [$q,$type,$gold]) {
    $pick($gold);
    foreach (array_slice(lexical($db,...plan($q,$type)),0,2) as $row) $pool[$row['id']]=$row;
}
$ids=[];$passed=false;$clean=false;
try {
    $probe=$api->embed(['task: search result | query: आधारभूत शिक्षामा पहुँचको हक कसलाई छ?'])[0];
    foreach (array_chunk($pool,4) as $batch) {
        $v=vectorRecords($api,$batch);
        array_push($ids,...array_column($v,'_id'));
        $api->upsert($ns,$v);
    }
    for ($i=0;$i<12;$i++) {
        sleep(2);
        $matches=$api->search($ns,$probe,count($ids));
        if (count($matches)===count($ids)) break;
    }
    if (count($matches)!==count($ids)) throw new RuntimeException('Readiness incomplete');
    $first=$api->search($ns,$probe,2,'constitution')[0]??[];
    if (($first['uid']??null)!=='constitution-000:section-31') throw new RuntimeException('Bad education retrieval');
    echo 'READY '.count($ids).PHP_EOL;
    $smoke=new Cloud(microtime(true)+85);
    $answer=synthesize($smoke,'आधारभूत शिक्षामा पहुँचको हक कसलाई छ?','ne',[reset($pool)]);
    echo 'SMOKE '.json([$answer['status'],$answer['provider'],$smoke->attempts]).PHP_EOL;
    $answered=0;$hybrid=0;
    foreach ($cases as $idx=>[$question,$category,$expected]) {
        $start=microtime(true);
        $one=new Cloud($start+85);
        $r=ask($db,$one,$question,$category,'ne',true);
        $r['sources']=array_map(fn($x)=>['uid'=>$x['uid'],'id'=>$x['id']],$r['sources']);
        $answered+=(int)($r['status']==='answered');
        $hybrid+=(int)($r['mode']==='hybrid');
        $stats=['case'=>$idx,'ms'=>(int)((microtime(true)-$start)*1000),'attempts'=>$one->attempts]+$r;
        // Prefix untrusted answer text with JSON. Never log credentials or raw network exceptions.
        echo 'RESULT '.json($stats).PHP_EOL;
        sleep(2);
    }
    $passed=$hybrid===count($cases) && $answered>0;
    echo 'SUMMARY '.json(compact('answered','hybrid')).PHP_EOL;
} catch (Throwable $e) {
    echo 'FAILED '.get_class($e).' '.basename($e->getFile()).':'.$e->getLine().' code '.$e->getCode().PHP_EOL;
} finally {
    if ($ids) {
        try {
            $api->removeTestDocuments($ns,$ids);
            for ($i=0;$i<12;$i++) {
                sleep(2);
                if ($api->search($ns,$probe,1)===[]) { $clean=true; break; }
            }
        } catch (Throwable $e) { echo 'DELETE HTTP '.$e->getCode().PHP_EOL; }
    }
    echo $clean?"CLEAN verified\n":"CLEAN unconfirmed\n";
}
exit($passed && $clean ? 0 : 1);
