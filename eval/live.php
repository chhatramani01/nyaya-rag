<?php
require __DIR__.'/../src/init.php';
if (($argv[1]??'')!=='--allow-provider-calls'||!providers()||cfg('VECTOR_MODE','off')==='off') exit(2);
$tests=json_decode(file_get_contents(__DIR__.'/challenge.json'),true);
$db=corpus();
$answers=[];
foreach ($tests as [$q,$type,$gold]) {
    $start=microtime(true);$api=new Cloud($start+75);
    $r=ask($db,$api,$q,$type,'ne',true);
    $answers[]=$r+['ms'=>(int)((microtime(true)-$start)*1000),'attempts'=>$api->attempts,'expected'=>$gold,'first'=>$r['sources'][0]['uid']??null,'question'=>$q];
    file_put_contents(ROOT.'/var/live.json',json($answers),LOCK_EX);
    sleep(2);
}
echo "Inspect var/live.json for degraded paths and abstentions before reporting results.\n";
