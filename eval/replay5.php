<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
require __DIR__.'/../src/init.php';
if(($argv[1]??'')==='--instruction'){echo answerInstruction();exit;}
$db=corpus();
function readrun($key){return json_decode(file_get_contents(__DIR__."/v5/$key.json"),true,flags:JSON_THROW_ON_ERROR);}
$inputs=readrun('prompts');$rank=readrun('ranks');

$gen=($argv[1]??'')==='--packets'?null:readrun('generation');
$cases=[];
foreach($rank as $i=>$row){
    $x=$inputs[$i];
    if($row['id']!==$i+1||$x['id']!==$i+1)throw new Exception('Order');
    $src=[];
    foreach($row['docs'] as $id)$src[]=rows($db,'SELECT '.COLUMNS.' FROM chunks c JOIN units u USING(uid) WHERE c.id=?',[$id])[0];
    $packet=evidencePacket($x['question'],$x['lang'],$src);
    if($row['hash']!==hash('sha256',json($packet)))throw new Exception('Drift');
    if(!$gen){$cases[]=['id'=>$i+1]+$packet;continue;}
    $a=$gen[$i];if($a['id']!==$i+1)throw new Exception('Generation misalignment');
    $accepted=acceptGrounded($packet,$a,$a['model']);
    $n=$a['source']??0;
    $cite=$n>=1&&$n<=3?($src[$n-1]??null):null;
    $quote=$packet['evidence'][$n-1]['text']??'';
    if($cite&&!str_contains($cite['passage'],$quote))throw new Exception('Quote');
    $cases[]=$x+['raw'=>$a,'cite'=>$cite,'quote'=>$quote,'shown'=>$accepted['status']==='answered','uids'=>array_column($src,'uid'),'mode'=>$row['mode'],'ms'=>$row['ms']];
}
echo json($cases);
