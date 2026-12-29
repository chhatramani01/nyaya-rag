<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/init.php';
require ROOT.'/src/saas.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
function reply(array $data,int $code=200): never {
    http_response_code($code);
    echo json($data);
    exit;
}
try {
    guard($_SERVER['REQUEST_METHOD']==='POST','post_only',405);
    guard(strtolower(trim(explode(';',$_SERVER['CONTENT_TYPE']??'')[0]))==='application/json','json_only',415);
    guard(($_SERVER['HTTP_SEC_FETCH_SITE']??'')!=='cross-site','forbidden',403);
    $raw=file_get_contents('php://input',false,null,0,100001);
    guard(strlen($raw)<=100000,'large',413);
    $in=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
    guard(is_array($in));
    $op=field($in,'op',30);
    guard(strlen(cfg('APP_SECRET'))>=32,'setup_required',503);
    $client=hash_hmac('sha256',$_SERVER['REMOTE_ADDR']??'',cfg('APP_SECRET'));
    charge(state(),'workspace:'.$client,150,60);
    if (!is_dir(ROOT.'/var/sessions') && !mkdir(ROOT.'/var/sessions',0700) && !is_dir(ROOT.'/var/sessions')) throw new RuntimeException('Session storage');
    session_save_path(ROOT.'/var/sessions');
    session_name('NYAYASESSION');
    session_start(['use_strict_mode'=>1,'use_only_cookies'=>1,'cookie_secure'=>cfg('COOKIE_SECURE','1')==='1',
        'cookie_httponly'=>1,'cookie_samesite'=>'Lax','cookie_path'=>rtrim(dirname($_SERVER['SCRIPT_NAME']),'/').'/']);
    if (time()-($_SESSION['seen']??time())>1800) $_SESSION=[];
    $_SESSION['seen']=time();
    $_SESSION['csrf']??=bin2hex(random_bytes(32));
    if ($op==='boot') {
        $user=isset($_SESSION['owner'])?account(tenantDb(),$_SESSION['owner']):null;
        reply(['timeout'=>webBudget(),'csrf'=>$_SESSION['csrf'],'user'=>$user,'enabled'=>cfg('DB_NAME')!=='',
            'invite'=>cfg('INVITE_CODE')!=='','providers'=>providers(),'vector'=>cfg('VECTOR_MODE','off')]);
    }
    guard(hash_equals($_SESSION['csrf'],$_SERVER['HTTP_X_CSRF_TOKEN']??''),'expired',403);
    if ($op==='logout') {
        $_SESSION=[]; session_destroy(); reply(['ok'=>true]);
    }
    $db=tenantDb();
    if (in_array($op,['signup','login'],true)) {
        charge(state(),'auth:'.$client,(int)cfg('AUTH_LIMIT','12'),300);
        $email=strtolower(field($in,'email',190));
        $pw=$in['password']??null;
        guard(filter_var($email,FILTER_VALIDATE_EMAIL)!==false && is_string($pw) && strlen($pw)>=12 && strlen($pw)<=72,'credentials');
        charge(state(),'identity:'.hash_hmac('sha256',$email,cfg('APP_SECRET')),20,300);
        if ($op==='signup') {
            guard(cfg('INVITE_CODE')===''||hash_equals(cfg('INVITE_CODE'),field($in,'invite',200,0)),'invite',403);
            try {
                executeSql($db,'INSERT INTO users(email,pass_hash) VALUES(?,?)',[$email,password_hash($pw,PASSWORD_DEFAULT)]);
            } catch (PDOException $e) {
                if ($e->getCode()==='23000') throw new Deny('signup',409);
                throw $e;
            }
        }
        $u=rows($db,'SELECT id,pass_hash,active FROM users WHERE email=?',[$email])[0]??null;
        guard($u && password_verify($pw,$u['pass_hash']) && $u['active'],'credentials',401);
        session_regenerate_id(true);
        $_SESSION=['owner'=>(int)$u['id'],'seen'=>time(),'csrf'=>bin2hex(random_bytes(32))];
        reply(['ok'=>true]);
    }
    guard(isset($_SESSION['owner']),'login',401);
    $user=account($db,$_SESSION['owner']);
    if ($op==='erase_account') {
        guard(!$user['is_admin'],'forbidden',403);
        charge(state(),'erase:'.$user['id'],5,300);
        $pw=$in['password']??'';
        $hash=rows($db,'SELECT pass_hash FROM users WHERE id=?',[$user['id']])[0]['pass_hash'];
        guard(is_string($pw) && strlen($pw)<=72 && password_verify($pw,$hash),'credentials',401);
        $stmt=$db->prepare('DELETE FROM users WHERE id=? AND is_admin=0');
        $stmt->execute([$user['id']]);
        guard($stmt->rowCount()===1,'forbidden',403);
        $_SESSION=[];session_destroy();reply(['ok'=>true]);
    }
    if ($op==='chat') {
        charge(state(),'chat:'.$client,(int)cfg('PER_IP_MINUTE','10'),60);
        charge(state(),'global',(int)cfg('GLOBAL_MINUTE','45'),60);
    }
    reply(workspace($db,$user,$in));
} catch (Deny $e) {
    reply(['error'=>$e->getMessage()],$e->getCode());
} catch (Throttled $e) {
    header('Retry-After: '.$e->getCode()); reply(['error'=>'rate_limit'],429);
} catch (JsonException) {
    reply(['error'=>'json'],400);
} catch (Throwable $e) {
    $id=bin2hex(random_bytes(6));
    error_log("Desk $id ".get_class($e).' '.basename($e->getFile()).':'.$e->getLine());
    reply(['error'=>'unavailable','request_id'=>$id],503);
}
