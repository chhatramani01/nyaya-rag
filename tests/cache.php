<?php
declare(strict_types=1);
require __DIR__.'/../src/init.php';
function verify(bool $ok):void{if(!$ok)throw new RuntimeException('Cache test failed');}
putenv('CACHE_SECONDS=60');
putenv('APP_SECRET='.bin2hex(random_bytes(32)));
$db=corpus();
function sample(PDO $db,string $lang='ne'):array{return researchQuery($db,new Cloud,'धारा ३१','constitution',$lang,false);}
$a=sample($db);
$b=sample($db);
verify($a['cache']==='miss' && $b['cache']==='hit' && $a['sources']===$b['sources']);
verify(sample($db,'en')['cache']==='miss');
[$id]=cacheIdentity('धारा ३१','constitution','ne',false);
$val=redisRequest(['GET',$id]);
verify(!str_contains($val,'धारा')&&!str_contains($val,'constitution-000'));
$val[27]=chr(ord($val[27])^1);
redisRequest(['SET',$id,$val,'EX','10']);
verify(sample($db)['cache']==='miss');
class CacheModelFixture extends Cloud {
    public int $count=0;
    public function generate(string $name,string $prompt):string {
        $this->count++;return '{"source":1,"draft":"SHOULD NEVER REACH A CLIENT"}';
    }
}
putenv('PROVIDERS=groq');
putenv('VECTOR_MODE=off');
$model=new CacheModelFixture();
$x=researchQuery($db,$model,'Article 31','constitution','en',true);
$y=researchQuery($db,$model,'Article 31','constitution','en',true);
verify($model->count===1 && $y['cache']==='hit' && $x['claims']===$y['claims'] && !str_contains(json($y),'SHOULD NEVER'));
putenv('GROQ_MODEL=revision-behind-test');
$z=researchQuery($db,$model,'Article 31','constitution','en',true);
verify($model->count===2 && $z['cache']==='miss');
putenv('REDIS_PORT=1');
verify(!isset(sample($db)['cache']));
echo "Redis cache hit, language isolation, encryption, tampering and outage tests passed\n";
