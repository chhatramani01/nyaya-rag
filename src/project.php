<?php
declare(strict_types=1);
function randomIndex(array $tokens):array {
    $db=new PDO('sqlite:'.ROOT.'/var/retrieval.sqlite',null,null,[PDO::SQLITE_ATTR_OPEN_FLAGS=>PDO::SQLITE_OPEN_READONLY]);
    $meta=$db->query('SELECT rev,version FROM meta')->fetch(PDO::FETCH_ASSOC);
    if($meta['rev']!=='2149d57ac280cdac87393b51a77f1c3d4ad263ee'||$meta['version']!=1)throw new ServiceFailure('Projection mismatch');
    $v=array_fill(0,768,0.0);
    $add=function($key,$scale)use(&$v){
        $h=hash('sha256',$key,true);
        for($i=0;$i<24;$i+=3){
            $j=(ord($h[$i])*256+ord($h[$i+1]))%768;
            $v[$j]+=(ord($h[$i+2])&1)?$scale:-$scale;
        }
    };
    $seen=0;
    foreach(array_unique($tokens) as $t){
        $term=rows($db,'SELECT idf,postings FROM terms WHERE term=?',[$t])[0]??null;
        if(!$term)continue;
        $rows=array_merge(...array_values(json_decode($term['postings'],true,flags:JSON_THROW_ON_ERROR)));
        $scale=sqrt(array_sum(array_map(fn($e)=>$e[0]*$e[0],$rows)))?:1;
        $idf=min(6,max(.35,$term['idf']));
        $add('t:'.$t,$idf);$seen++;
        foreach($rows as [$w,$doc])$add('d:'.$doc,.65*$idf*$w/$scale);
    }
    $norm=sqrt(array_sum(array_map(fn($x)=>$x*$x,$v)));
    if(!$seen || !$norm)throw new ServiceFailure('No in-vocabulary terms');
    return array_map(fn($x)=>round($x/$norm,7),$v);
}
