<?php
declare(strict_types=1);
// Minimal, bounded RESP2 client for GET and SET EX, only on loopback or a private Compose network.
function redisRequest(array $cmd):?string {
    $host=cfg('REDIS_HOST');
    if(!in_array($host,['redis','127.0.0.1'],true))return null;
    $port=(int)cfg('REDIS_PORT','6379');
    if($port<1||$port>65535)return null;
    $f=@stream_socket_client("tcp://$host:$port",$no,$description,.15);
    if(!$f)return null;
    stream_set_timeout($f,0,200000);
    try{
        $pass=cfg('REDIS_PASSWORD');
        if($pass==='')return null;
        foreach([['AUTH',$pass],$cmd] as $row){
            $packet='*'.count($row)."\r\n";
            foreach($row as $s)$packet.='$'.strlen($s)."\r\n".$s."\r\n";
            if(@fwrite($f,$packet)!==strlen($packet))return null;
            $line=@fgets($f,128);
            if(!$line || str_starts_with($line,'-'))return null;
            if($row[0]==='AUTH' && $line!=="+OK\r\n")return null;
        }
        if($line==="+OK\r\n")return 'OK';
        if(!preg_match('/^\$(\d{1,6})\r\n$/D',$line,$m)||($n=(int)$m[1])>196608)return null;
        $body=@stream_get_contents($f,$n);
        return is_string($body)&&strlen($body)===$n?$body:null;
    }finally{fclose($f);}
}
function cacheIdentity(string $q,string $cat,string $lang,bool $online):array {
    $config=[];
    foreach(['ANSWER_MODE','ANSWER_STYLE','PINECONE_HOST','PINECONE_NAMESPACE','VECTOR_MODE','PROVIDERS','GOOGLE_MODEL',
      'OPENROUTER_MODEL','GROQ_MODEL','GROQ_FALLBACK_MODEL','GRAPH_PYTHON','AGENT_REWRITE','REVIEW_CLAIMS','EXACT_LOOKUP'] as $k)$config[$k]=cfg($k);
    $id='nyaya:research:'.hash_hmac('sha256',json(['v5.0.0','2149d57ac280',$q,$cat,$lang,$online,$config]),cfg('APP_SECRET'));
    return [$id,hash_hmac('sha256','value:'.$id,cfg('APP_SECRET'),true)];
}
function researchQuery(PDO $db,Cloud $api,string $q,string $cat,string $lang,bool $online):array {
    // Never invoked by the MySQL workspace. Never store private chat, memory or prompt text.
    $ttl=min(900,max(0,(int)cfg('CACHE_SECONDS','0')));
    if(!$ttl||!cfg('REDIS_HOST')||questionGuard($q)||strlen(cfg('APP_SECRET'))<32)
        return ask($db,$api,$q,$cat,$lang,$online);
    [$id,$key]=cacheIdentity($q,$cat,$lang,$online);
    $payload=redisRequest(['GET',$id]);
    if($payload!==null && strlen($payload)>40){
        $raw=sodium_crypto_secretbox_open(substr($payload,24),substr($payload,0,24),$key);
        if($raw!==false){
            $obj=json_decode($raw,true);
            if(($obj['expiry']??0)>time() && is_array($obj['value']??null)){
                $r=$obj['value'];$r['cache']='hit';$r['timings']=[];unset($r['retrieval_ms']);return $r;
            }
        }
    }
    $r=ask($db,$api,$q,$cat,$lang,$online);
    if(in_array($r['status'],['answered','sources_only'],true)&&$r['mode']!=='vector_unavailable'){
        $nonce=random_bytes(24);
        $blob=$nonce.sodium_crypto_secretbox(json(['expiry'=>time()+$ttl,'value'=>$r]),$nonce,$key);
        if(strlen($blob)<=196608 && redisRequest(['SET',$id,$blob,'EX',(string)$ttl])==='OK')$r['cache']='miss';
    }
    return $r;
}
