<?php
declare(strict_types=1);
// Opt-in. Keep all credentials in environment variables or the private .env.
require __DIR__.'/../src/init.php';
if (PHP_SAPI!=='cli'||($argv[1]??'')!=='--confirm-temporary-write') {
    fwrite(STDERR,"Use --confirm-temporary-write to permit embeddings, generation and temporary test records.\n");
    exit(2);
}
$db=corpus();
$ns='check-'.bin2hex(random_bytes(12));
$api=new Cloud;
$batch=rows($db,'SELECT '.COLUMNS." FROM chunks c JOIN units u ON u.uid=c.uid WHERE c.pos=0 AND c.uid IN ('constitution-000:section-30','constitution-000:section-31') ORDER BY c.uid");
$success=false;
$ids=[];
try {
    $vectors=vectorRecords($api,$batch);
    $q='आधारभूत शिक्षामा पहुँचको हक कसलाई छ?';
    $vector=$api->embed(['task: search result | query: '.$q])[0];
    echo "PASS embeddings\n";
    $ids=array_column($vectors,'_id');
    $api->upsert($ns,$vectors);
    for ($i=0;$i<12;$i++) {
        sleep(2);
        $hits=$api->search($ns,$vector,2);
        if (count($hits)===2) break;
    }
    if (count($hits)!==2 || $hits[0]['_id']!==$ids[1]) throw new RuntimeException('Unexpected ranking');
    echo "PASS Pinecone\n";
    if (!providers()) putenv('PROVIDERS=google');
    $response=synthesize($api,$q,'ne',[$batch[1]]);
    if (!$response['claims'] || !str_contains(json($response['claims']),'नागरिक')) throw new RuntimeException('Citation gate failed');
    echo "PASS ".$response['provider']." generation with exact quote\n";
    $success=true;
} catch (Throwable $e) {
    fwrite(STDERR,'FAIL '.get_class($e).' code '.$e->getCode()."\n");
} finally {
    echo 'Provider attempts '.json($api->attempts).PHP_EOL;
    if ($ids) {
        try {
            $api->removeTestDocuments($ns,$ids);
            for ($i=0;$i<12;$i++) {
                sleep(2);
                if ($api->search($ns,$vector,2)===[]) break;
            }
            if ($i===12) throw new RuntimeException('Deletion delayed');
            echo "PASS cleanup\n";
        } catch (Throwable) {
            fwrite(STDERR,"Check test namespace $ns manually\n");
            $success=false;
        }
    }
}
exit($success?0:1);
