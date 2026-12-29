<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/init.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
function respond(array $data, int $status=200): never {
    http_response_code($status);
    echo json($data);
    exit;
}
try {
    $secret=cfg('APP_SECRET');
    if (strlen($secret)<32) respond(['error'=>'setup_required'],503);
    if ($_SERVER['REQUEST_METHOD']!=='POST') {
        header('Allow: POST'); respond(['error'=>'post_only'],405);
    }
    if (cfg('API_TOKEN')!=='' && !hash_equals('Bearer '.cfg('API_TOKEN'),$_SERVER['HTTP_AUTHORIZATION']??''))
        respond(['error'=>'unauthorized'],401);
    if (trim(strtolower(explode(';',$_SERVER['CONTENT_TYPE']??'')[0]))!=='application/json') respond(['error'=>'json_only'],415);
    if (($_SERVER['HTTP_SEC_FETCH_SITE']??'')==='cross-site') respond(['error'=>'cross_site'],403);
    $raw=file_get_contents('php://input',false,null,0,8193);
    if (strlen($raw)>8192) respond(['error'=>'too_large'],413);
    $input=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
    if (!is_array($input)) respond(['error'=>'invalid_request'],400);
    $state=state();
    $ip=hash_hmac('sha256',$_SERVER['REMOTE_ADDR']??'unknown',$secret);
    charge($state,'all:'.$ip,90,60);
    $db=corpus();
    $publicAI=cfg('DB_NAME')==='' && (cfg('PUBLIC_AI','0')==='1' || cfg('API_TOKEN')!=='');
    $op=$input['op']??'ask';
    if ($op==='info') {
        respond(['timeout'=>webBudget(),'snapshot'=>$db->query('SELECT * FROM meta')->fetch(PDO::FETCH_ASSOC),
            'providers'=>!$publicAI?[]:providers(),'vectors'=>!$publicAI?'off':cfg('VECTOR_MODE','off')]);
    }
    if ($op==='unit') {
        if (!is_string($input['uid']??null)) respond(['error'=>'invalid_id'],400);
        $r=rows($db,'SELECT * FROM units WHERE uid=?',[$input['uid']]);
        if (!$r) respond(['error'=>'missing_unit'],404);
        respond($r[0]);
    }
    if ($op==='laws') {
        respond(['laws'=>rows($db,'SELECT doc,law,category,count(*) AS n,min(rowid) AS start FROM units GROUP BY doc ORDER BY law')]);
    }
    if ($op==='contents') {
        if (!is_string($input['doc']??null)) respond(['error'=>'invalid_id'],400);
        respond(['units'=>rows($db,'SELECT uid,kind,category,num,heading,inferred FROM units WHERE doc=? ORDER BY rowid',[$input['doc']])]);
    }
    $q=$input['question']??null; $cat=$input['category']??''; $lang=$input['lang']??'ne';
    $online=$input['online']??false;
    if ($op!=='ask'||!is_string($q)||mb_strlen(trim($q))<2||mb_strlen($q)>600||
        !in_array($cat,['',...CATEGORIES],true)||!in_array($lang,['ne','en'],true)||!is_bool($online))
        respond(['error'=>'invalid_request'],422);
    if($online && !$publicAI) respond(['error'=>'login_required'],401);
    charge($state,'ip:'.$ip,(int)cfg('PER_IP_MINUTE','10'),60);
    charge($state,'global',(int)cfg('GLOBAL_MINUTE','45'),60);
    if ($online) charge($state,'ai',(int)cfg('DAILY_AI','100'),86400);
    $start=microtime(true);
    $result=researchQuery($db,new Cloud($start+webBudget()),trim($q),$cat,$lang,$online);
    respond($result+['ms'=>(int)round((microtime(true)-$start)*1000)]);
} catch (Throttled $e) {
    header('Retry-After: '.$e->getCode()); respond(['error'=>'rate_limit'],429);
} catch (JsonException) {
    respond(['error'=>'invalid_json'],400);
} catch (Throwable $e) {
    $id=bin2hex(random_bytes(6));
    error_log("NyayaRAG $id ".get_class($e).' '.basename($e->getFile()).':'.$e->getLine());
    respond(['error'=>'service_unavailable','request_id'=>$id],503);
}
