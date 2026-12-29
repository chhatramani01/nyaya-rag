<?php
declare(strict_types=1);
function tenantDb(): PDO {
    if (cfg('DB_NAME')==='' || strlen(cfg('APP_SECRET'))<32) throw new RuntimeException('SaaS configuration missing');
    $dsn='mysql:host='.cfg('DB_HOST','127.0.0.1').';port='.(int)cfg('DB_PORT','3306').';dbname='.cfg('DB_NAME').';charset=utf8mb4';
    return new PDO($dsn,cfg('DB_USER'),cfg('DB_PASSWORD'),[
        PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::MYSQL_ATTR_MULTI_STATEMENTS=>false]);
}
function executeSql(PDO $db,string $sql,array $args): void {
    $db->prepare($sql)->execute($args);
}
function encryptField(int $owner,string $data): string {
    $key=hash_hmac('sha256','nyayarag:v1:'.$owner,cfg('APP_SECRET'),true);
    $nonce=random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    return base64_encode($nonce.sodium_crypto_secretbox($data,$nonce,$key));
}
function decryptField(int $owner,string $encoded): string {
    $key=hash_hmac('sha256','nyayarag:v1:'.$owner,cfg('APP_SECRET'),true);
    $value=base64_decode($encoded,true);
    $data=sodium_crypto_secretbox_open(substr($value,24),substr($value,0,24),$key);
    if ($data===false) throw new RuntimeException('Field authentication failed');
    return $data;
}
class Deny extends RuntimeException {}
function guard(bool $ok,string $reason='invalid',int $status=422): void {
    if (!$ok) throw new Deny($reason,$status);
}
function field(array $data,string $name,int $max,int $min=1): string {
    $s=$data[$name]??'';
    guard(is_string($s) && mb_strlen(trim($s))>=$min && mb_strlen($s)<=$max);
    return trim($s);
}
function account(PDO $db,int $id): array {
    $u=rows($db,'SELECT id,email,is_admin,active,plan_until,requested FROM users WHERE id=?',[$id])[0]??null;
    guard($u && (bool)$u['active'],'login',401);
    $u['pro']=($u['plan_until']??'')>=gmdate('Y-m-d');
    $u['limit']=$u['pro']?(int)cfg('PRO_MONTHLY','500'):(int)cfg('FREE_MONTHLY','20');
    $u['used']=(int)(rows($db,'SELECT calls FROM usage_month WHERE owner=? AND period=?',[$id,gmdate('Y-m')])[0]['calls']??0);
    return $u;
}
function consume(PDO $db,array $u): void {
    $args=[$u['id'],gmdate('Y-m')];
    executeSql($db,'INSERT INTO usage_month(owner,period) VALUES(?,?) ON DUPLICATE KEY UPDATE calls=calls',$args);
    $st=$db->prepare('UPDATE usage_month SET calls=calls+1 WHERE owner=? AND period=? AND calls<?');
    $st->execute([...$args,$u['limit']]);
    guard($st->rowCount()===1,'quota',429);
}
function entries(PDO $db,int $owner,int $matter): array {
    $list=rows($db,'SELECT e.* FROM entries e JOIN matters m ON e.matter=m.id WHERE m.owner=? AND m.id=? ORDER BY e.id DESC LIMIT 100',[$owner,$matter]);
    foreach ($list as &$row) $row['payload']=json_decode(decryptField($owner,$row['payload']),true,flags:JSON_THROW_ON_ERROR);
    return array_reverse($list);
}
function addEntry(PDO $db,int $owner,int $matter,string $kind,array $payload,?string $date=null): int {
    executeSql($db,'INSERT INTO entries(matter,kind,payload,due) SELECT id,?,?,? FROM matters WHERE owner=? AND id=?',[
        $kind,encryptField($owner,json($payload)),$date,$owner,$matter]);
    $id=(int)$db->lastInsertId();
    guard($id>0,'missing',404);
    executeSql($db,'UPDATE matters SET updated=CURRENT_TIMESTAMP WHERE id=? AND owner=?',[$matter,$owner]);
    return $id;
}
function isoDate(string $s): string {
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',$s);
    guard($d && $d->format('Y-m-d')===$s && $s>='1000-01-01');
    return $s;
}

function workspace(PDO $db,array $u,array $in): array {
    $owner=(int)$u['id'];
    $op=$in['op']??'';
    if ($op==='list') {
        $matters=rows($db,'SELECT id,title,remember,updated FROM matters WHERE owner=? ORDER BY updated DESC,id DESC',[$owner]);
        foreach ($matters as &$m) $m['title']=decryptField($owner,$m['title']);
        return compact('matters');
    }
    if ($op==='create') {
        $name=field($in,'title',120);
        $db->beginTransaction();
        rows($db,'SELECT id FROM users WHERE id=? FOR UPDATE',[$owner]);
        guard(count(rows($db,'SELECT id FROM matters WHERE owner=?',[$owner]))<($u['pro']?100:5),'matter_limit',409);
        executeSql($db,'INSERT INTO matters(owner,title,memory) VALUES(?,?,?)',[$owner,encryptField($owner,$name),encryptField($owner,'')]);
        $id=(int)$db->lastInsertId();
        $db->commit();
        return compact('id');
    }
    if ($op==='upgrade') {
        executeSql($db,'UPDATE users SET requested=1 WHERE id=?',[$owner]);
        return ['requested'=>true];
    }
    if ($op==='admin' || $op==='plan') {
        guard((bool)$u['is_admin'],'forbidden',403);
        if ($op==='plan') {
            $until=field($in,'until',10,0);
            $who=(int)($in['user']??0);
            $db->beginTransaction();
            executeSql($db,'UPDATE users SET requested=0,plan_until=? WHERE id=?',[$until===''?null:isoDate($until),$who]);
            executeSql($db,'INSERT INTO audit_log(actor,operation,target) VALUES(?,?,?)',[$owner,'plan:'.$until,$who]);
            $db->commit();
        }
        return ['users'=>rows($db,'SELECT id,email,plan_until,requested FROM users ORDER BY requested DESC,id DESC LIMIT 250')];
    }
    if ($op==='evaluation') {
        $reports=[];
        foreach (['lexical','dense','challenge-lexical','comparison','quotes'] as $key)
            $reports[$key]=json_decode(file_get_contents(ROOT.'/eval/'.$key.'.json'),true);
        if (is_file(ROOT.'/eval/v3/live-scores.json')) {
            $reports['hosted']=json_decode(file_get_contents(ROOT.'/eval/v3/live-scores.json'),true,flags:JSON_THROW_ON_ERROR);
        }
        return $reports;
    }
    $mid=(int)($in['matter']??0);
    $m=rows($db,'SELECT * FROM matters WHERE id=? AND owner=?',[$mid,$owner])[0]??null;
    guard((bool)$m,'missing',404);
    if ($op==='open') {
        return ['memory'=>decryptField($owner,$m['memory']),'remember'=>(bool)$m['remember'],'entries'=>entries($db,$owner,$mid)];
    }
    if ($op==='delete') {
        executeSql($db,'DELETE FROM matters WHERE id=? AND owner=?',[$mid,$owner]);
        return ['deleted'=>true];
    }
    if ($op==='memory') {
        executeSql($db,'UPDATE matters SET remember=?,memory=? WHERE owner=? AND id=?',[
            (int)(($in['remember']??false)===true),encryptField($owner,field($in,'text',1200,0)),$owner,$mid]);
        return ['saved'=>true];
    }
    if ($op==='clear') {
        $db->beginTransaction();
        executeSql($db,"DELETE e FROM entries e INNER JOIN matters m ON e.matter=m.id WHERE m.owner=? AND m.id=? AND e.kind='chat'",[$owner,$mid]);
        executeSql($db,'UPDATE matters SET remember=0,memory=? WHERE owner=? AND id=?',[encryptField($owner,''),$owner,$mid]);
        $db->commit();
        return ['cleared'=>true];
    }
    if ($op==='save') {
        $kind=$in['kind']??null;
        guard(in_array($kind,['note','draft','task'],true));
        return ['id'=>addEntry($db,$owner,$mid,$kind,['title'=>field($in,'title',140),'text'=>field($in,'text',16000,0)],
            $kind==='task'?isoDate(field($in,'date',10)):null)];
    }
    if (in_array($op,['remove','toggle','edit'],true)) {
        $id=(int)($in['entry']??0);
        $entry=rows($db,'SELECT kind FROM entries WHERE matter=? AND id=?',[$mid,$id])[0]??null;
        guard((bool)$entry,'missing',404);
        if ($op==='remove') executeSql($db,'DELETE FROM entries WHERE id=? AND matter=?',[$id,$mid]);
        if ($op==='toggle') {
            guard($entry['kind']==='task');
            executeSql($db,'UPDATE entries SET completed=1-completed WHERE id=? AND matter=?',[$id,$mid]);
        }
        if ($op==='edit') {
            guard(in_array($entry['kind'],['note','draft'],true));
            executeSql($db,'UPDATE entries SET payload=? WHERE id=? AND matter=?',[
                encryptField($owner,json(['title'=>field($in,'title',140),'text'=>field($in,'text',16000,0)])),$id,$mid]);
        }
        return ['saved'=>true];
    }
    if ($op==='chat') {
        $q=field($in,'question',600,2);
        $lang=($in['lang']??'ne')==='en'?'en':'ne';
        $online=($in['online']??false)===true;
        $cat=$in['category']??'';
        guard(in_array($cat,['',...CATEGORIES],true));
        $context='';
        if ($m['remember']) {
            $context=decryptField($owner,$m['memory']);
            $prev=rows($db,"SELECT payload FROM entries WHERE matter=? AND kind='chat' ORDER BY id DESC LIMIT 2",[$mid]);
            foreach ($prev as $p) $context.="\n".json_decode(decryptField($owner,$p['payload']),true)['question'];
        }
        if ($online) {
            guard(providers()!==[] || cfg('VECTOR_MODE','off')!=='off','configure_provider',409);
            charge(state(),'ai',(int)cfg('DAILY_AI','100'),86400);
            consume($db,$u);
        }
        $api=new Cloud(microtime(true)+webBudget());
        $result=ask(corpus(),$api,$q,$cat,$lang,$online,$context);
        $payload=['question'=>$q,'result'=>$result,'usedMemory'=>trim($context)!==''];
        return ['id'=>addEntry($db,$owner,$mid,'chat',$payload),'payload'=>$payload];
    }
    throw new Deny('invalid',422);
}
