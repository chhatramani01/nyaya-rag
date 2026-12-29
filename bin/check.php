<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit(1);
require dirname(__DIR__).'/src/init.php';
require ROOT.'/src/saas.php';
// Read-only deployment diagnostics. Never print credentials or user records.
$bad=0;
function verdict(string $message,bool $ok): void {
    global $bad;
    echo ($ok?'PASS  ':'FAIL  ').$message.PHP_EOL;
    if (!$ok) $bad++;
}
verdict('PHP 8.2 or newer',PHP_VERSION_ID>=80200);
foreach(['sodium','mbstring','curl','pdo_sqlite','pdo_mysql'] as $name) verdict($name,extension_loaded($name));
verdict('Application secret present',strlen(cfg('APP_SECRET'))>=32);
verdict('Private configuration permissions',!is_file(ROOT.'/.env')||(fileperms(ROOT.'/.env')&0077)===0);
verdict('Private writable state directory',is_writable(ROOT.'/var') && (fileperms(ROOT.'/var')&0077)===0);
verdict('Secure cookie policy',cfg('COOKIE_SECURE','1')==='1');
try {
    $db=corpus();
    verdict('Snapshot size',(int)$db->query('SELECT count(*) FROM chunks')->fetchColumn()===41217);
    $fast=impact($db,'constitution',['शिक्षा','शिक्षामा']);
    verdict('Matching accelerated index',($fast[0]['uid']??'')==='constitution-000:section-31');
} catch(Throwable) { verdict('Corpus availability',false); }
if(cfg('DB_NAME')!==''){
    try {
        $pdo=tenantDb();
        foreach(['users','entries','usage_month','matters','audit_log'] as $table)
            $pdo->query("SELECT 1 FROM $table LIMIT 0");
        verdict('MySQL schema accessible',true);
    }catch(Throwable){ verdict('MySQL access and schema',false); }
}
$keys=['google'=>'GEMINI','groq'=>'GROQ','openrouter'=>'OPENROUTER'];
foreach(providers() as $p) verdict($p.' configured',cfg($keys[$p].'_API_KEY')!=='');
if(providers()) verdict('Evidence selection enabled',cfg('ANSWER_MODE','evidence')==='evidence');
$mode=cfg('VECTOR_MODE','off');
if($mode!=='off'){
   verdict('Pinecone configuration',cfg('PINECONE_API_KEY')!=='' && (bool)preg_match('~^(?:https://)?[a-z0-9.-]+\.pinecone\.io/?$~iD',cfg('PINECONE_HOST')));
   verdict('Embedding configuration',$mode==='ri1' || ($mode==='gemini' && cfg('GEMINI_API_KEY')!=='') || ($mode==='embeddinggemma' && cfg('EG_TOKEN')!==''));
}
if(cfg('REDIS_HOST')!=='')verdict('Authenticated cache write',redisRequest(['SET','nyaya:health','ok','EX','10'])==='OK');
echo "No external model calls. Test TLS and provider availability separately.\n";
exit($bad?1:0);
