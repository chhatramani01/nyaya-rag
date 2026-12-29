<?php
declare(strict_types=1);
require __DIR__.'/../src/init.php';
if (PHP_SAPI!=='cli') exit(1);
$db=corpus();
if(cfg('VECTOR_MODE')==='ri1'){
    echo "RI1 uses python3 bin/project.py --write and the isolated nyaya-v4-ri1 snapshot.
";
    exit(($argv[1]??'')==='--write'?2:0);
}
$size=(int)$db->query('SELECT passages FROM meta')->fetchColumn();
$ns=space($db);
if (($argv[1]??'')!=='--write') {
    echo "Dry run. $size embeddings to $ns. Use --write N [milliseconds_between_batches] to process at most N.\n";
    exit;
}
$count=(int)($argv[2]??0);
if ($count<1 || cfg('VECTOR_MODE','off')==='off') exit(2);
$lock=fopen(ROOT.'/var/index.lock','c');
if (!flock($lock,LOCK_EX|LOCK_NB)) exit(3);
$state=state(); $api=new Cloud;
$key=hash('sha256','documents-v1|'.cfg('PINECONE_HOST').'|'.$ns);
$cursor=(int)(rows($state,'SELECT cursor FROM checkpoints WHERE name=?',[$key])[0]['cursor']??0);
$delay=max(0,min(60000,(int)($argv[3]??500)));
while ($count>0 && $cursor<$size) {
    $limit=min($count,cfg('VECTOR_MODE')==='embeddinggemma'?4:1);
    $batch=rows($db,'SELECT c.*,u.category FROM chunks c JOIN units u ON u.uid=c.uid WHERE c.id>? ORDER BY c.id LIMIT '.$limit,[$cursor]);
    for ($attempt=0;;$attempt++) {
        try {
            $vectors ??= vectorRecords($api,$batch);
            $api->upsert($ns,$vectors);
            unset($vectors);
            break;
        } catch (ServiceFailure $e) {
            if ($attempt>=3 || !in_array($e->getCode(),[0,408,429,500,502,503,504],true)) {
                fwrite(STDERR,"Stopped after $cursor. ".$e->getMessage()."\n");
                exit(1);
            }
            usleep((2**$attempt)*1000000+random_int(0,200000));
        }
    }
    $cursor=end($batch)['id'];
    $state->prepare('INSERT OR REPLACE INTO checkpoints VALUES (?,?)')->execute([$key,$cursor]);
    $count-=count($batch);
    echo "$ns $cursor/$size\n";
    usleep(1000*$delay);
}
