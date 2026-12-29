<?php
declare(strict_types=1);
/** Retry only a model abstention inside one named law. Never relax an explicit locator. */
function additionalEvidence(PDO $db,string $question,array $previous):array {
    $doc=instrument($question);
    if(!$doc||!$previous||!str_starts_with($previous[0]['uid'],$doc.':')||plan($question,'')[1]!=='')return [];
    $words=preg_split('/[^\p{L}\p{N}\p{M}]+/u',$question,-1,PREG_SPLIT_NO_EMPTY);
    $terms=[];
    foreach($words as $w){
        $stem=preg_replace('/(बिना|बारे|हरूमाथि|को|बाट|ले|लाई|मा|का|अन्तर्गत|सम्बन्धी|द्वारा)$/u','',$w);
        if(mb_strlen($stem)<2||str_contains($previous[0]['law'],$stem)||in_array($stem,['कुन','के','हो','अनुसार','हुन्छ','गर्दा','गर्ने','सकिन्छ','मिल्छ','वा','कसरी','किन','कति']))continue;
        $terms[$stem]=true;
    }
    if(!$terms)return [];
    $items=rows($db,'SELECT uid,heading,substr(body,1,1000) body FROM units WHERE doc=? AND kind="section" LIMIT 1100',[$doc]);
    $df=[];$matrix=[];$scores=[];
    foreach($items as $r)foreach($terms as $w=>$_){
        $w=(string)$w;
        $h=str_contains($r['heading'],$w);
        $b=str_contains($r['body'],$w);
        if(!$h&&!$b)continue;
        $df[$w]=($df[$w]??0)+1;
        $matrix[$r['uid']][$w]=1+($h?.42:0)+($b?.35:0);
    }
    $skip=array_column(array_slice($previous,0,3),'uid');
    foreach($matrix as $uid=>$found){
        if(in_array($uid,$skip,true))continue;
        $score=0;
        foreach($found as $w=>$v)$score+=$v*log((1+count($items))/(.5+$df[$w]));
        $scores[$uid]=$score*sqrt(count($found));
    }
    arsort($scores);
    $out=[];
    foreach(array_slice(array_keys($scores),0,3) as $uid){
        $s=rows($db,'SELECT '.COLUMNS.' FROM chunks c JOIN units u USING(uid) WHERE c.uid=? ORDER BY c.pos LIMIT 1',[$uid]);
        if($s)$out[]=$s[0];
    }
    return $out;
}
function supportedQuantity(string $num,string $s):bool {
    if(preg_match('/(?<!\d)'.preg_quote($num,'/').'(?!\d)/',$s))return true;
    $words=['शून्य','एक','दुई','तीन','चार','पाँच','छ','सात','आठ','नौ','दश','एघार','बाह्र','तेह्र','चौध','पन्ध्र','सोह्र','सत्र','अठार','उन्नाइस','बीस','एक्काइस','बाइस','तेइस','चौबीस','पच्चीस','छब्बीस','सत्ताइस','अठ्ठाइस','उनन्तीस','तीस',40=>'चालीस',50=>'पचास',60=>'साठी',70=>'सत्तरी',80=>'असी',90=>'नब्बे'];
    if(!isset($words[$num]))return false;
    $qualifier=$num==='6'?'(?=\s+(?:दिन|वर्ष|महिना|घण्टा|हप्ता|मिटर|टन|जना|रुपैयाँ|प्रतिशत))':'';
    return preg_match('/(?<![\p{L}\p{M}])'.$words[$num].$qualifier.'(?=का|मा|देखि|सम्म|भन्दा|को|[^\p{L}\p{M}]|$)/u',$s)===1;
}
