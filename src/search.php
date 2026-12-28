<?php
declare(strict_types=1);

function plan(string $question,string $category): array {
    $q = strtr(mb_strtolower($question),array_combine(mb_str_split('०१२३४५६७८९'),str_split('0123456789')));
    $num = '';
    if (preg_match('/(article|धारा|section|दफा|rule|नियम)\s*(?:नं\.?\s*)?([0-9]+[क-ह]?)/u',$q,$m)) {
        $num = $m[2];
        $category = $category ?: match($m[1]) {
            'article','धारा'=>'constitution','rule','नियम'=>'rules',default=>'act'
        };
        $q = str_replace($m[0],' ',$q);
    }
    if (!$category && preg_match('/constitution|संविधान/u',$q)) $category='constitution';
    $lexicon = [
        'education'=>'शिक्षा शिक्षामा','equality'=>'समानता समानताको','privacy'=>'गोपनीयता गोपनीयताको',
        'health'=>'स्वास्थ्य','environment'=>'वातावरण','citizenship'=>'नागरिकता','consumer'=>'उपभोक्ता उपभोक्ताको',
        'protection'=>'संरक्षण','labour'=>'श्रम','labor'=>'श्रम','maternity'=>'प्रसूति','sick'=>'बिरामी',
        'leave'=>'बिदा','child'=>'बालबालिका बालबालिकाको','children'=>'बालबालिका बालबालिकाको',
        'information'=>'सूचना सूचनाको','freedom'=>'स्वतन्त्रता स्वतन्त्रताको','property'=>'सम्पत्ति सम्पत्तिको',
        'employment'=>'रोजगारी','tourist'=>'पर्यटक','study'=>'अध्ययन','visa'=>'भिसा','immigration'=>'अध्यागमन',
        'food'=>'खाद्य','inspector'=>'निरीक्षक','language'=>'भाषा','religion'=>'धर्म धार्मिक',
        'discrimination'=>'भेदभाव','parliament'=>'संसद','election'=>'निर्वाचन','housing'=>'आवास',
    ];
    $tokens = [];
    foreach (preg_split('/[^\p{L}\p{M}\p{N}]+/u',$q,-1,PREG_SPLIT_NO_EMPTY) as $word) {
        if (isset($lexicon[$word])) array_push($tokens,...explode(' ',$lexicon[$word]));
        if (!preg_match('/[\x{0900}-\x{097F}]/u',$word) || mb_strlen($word)<2 ||
            in_array($word,explode(' ','को के छ छन् कसरी कुन केके बारे के हो मा र तथा वा लागि अनुसार नेपालको संविधान संविधानको ऐन ऐनमा ऐनको सम्बन्धी नियमावली अधिकार हक व्यवस्था दफा धारा कति हुन्छ पाउने केछ मलाई दिनुहोस् भन्नुहोस् गरिएको केस्ता सम्बन्धमा बारेमा रहेको केके'),true)) continue;
        $tokens[] = $word;
        $stem = preg_replace('/(हरूको|हरुमा|सम्बन्धी|हरु|हरू|लाई|बाट|मा|को|का|ले|सँग)$/u','',$word);
        if (mb_strlen($stem)>=3) {
            $tokens[]=$stem;
        }
    }
    return [$category,$num,array_slice(array_values(array_unique($tokens)),0,14)];
}

const COLUMNS = 'c.id,c.uid,c.pos,c.law,c.heading,c.passage,u.category,u.kind,u.num,u.chapter,u.url,u.inferred,u.prev,u.next,length(u.body) as total';
function lexical(PDO $db,string $category,string $num,array $tokens): array {
    // A constitutional article number identifies a unique unit. Unmatched
    // morphology in the rest of the question must not hide that article.
    if ($num!=='' && $category==='constitution') $tokens=[];
    $params = [];
    $where = [];
    $join = '';
    $order = 'c.id';
    if ($category!=='') { $where[]='u.category=?'; $params[]=$category; }
    if ($num!=='') { $where[]="u.kind='section' AND u.num=?"; $params[]=$num; }
    if ($tokens) {
        $join = 'JOIN terms ON terms.rowid=c.id';
        $where[]='terms MATCH ?';
        $params[] = implode(' OR ',array_map(fn($t)=>'"'.$t.'"',$tokens));
        $order = 'bm25(terms,5.0,10.0,1.0),c.id';
    } elseif (!$num || $category!=='constitution') return [];
    $sql = 'SELECT '.COLUMNS.' FROM chunks c JOIN units u ON u.uid=c.uid '.$join.' WHERE '.implode(' AND ',$where).' ORDER BY '.$order.' LIMIT 40';
    $ranked=rows($db,$sql,$params);
    // Resolve near ties by coverage of query terms in the law and heading.
    $weight=[];
    foreach ($ranked as $i=>$row) {
        $score=1/(12+$i);
        foreach ($tokens as $word) {
            if (str_ends_with($word,"को") && in_array(mb_substr($word,0,-2),$tokens,true)) continue;
            if (preg_match('/(?:^|[^\p{L}\p{M}])'.preg_quote($word,'/').'/u',$row['heading'])) $score+=0.045;
            if (preg_match('/(?:^|[^\p{L}\p{M}])'.preg_quote($word,'/').'/u',$row['law'])) $score+=0.075;
        }
        $weight[$row['id']]=$score;
    }
    usort($ranked,fn($a,$b)=>$weight[$b['id']]<=>$weight[$a['id']]);
    return $ranked;
}
function dense(PDO $db, Cloud $api,string $query,string $category,string $num): array {
    $vector = $api->embed(['task: search result | query: '.$query])[0];
    $hits=$api->search(space($db),$vector,30,$category);
    $out = [];
    foreach (array_slice($hits,0,30) as $hit) {
        if (!preg_match('/^c(\d+)$/D',$hit['_id']??'',$m)) continue;
        $r = rows($db,'SELECT '.COLUMNS.' FROM chunks c JOIN units u ON u.uid=c.uid WHERE c.id=?',[$m[1]])[0]??null;
        if (!$r || ($hit['uid']??null)!==$r['uid'] || ($category && $r['category']!==$category) ||
            ($num!=='' && ($r['kind']!=='section'||$r['num']!==$num))) continue;
        $out[]=$r;
    }
    return $out;
}
function fuse(array $lists,int $k=6): array {
    $scores=$docs=[];
    foreach ($lists as $list) {
        foreach ($list as $rank=>$row) {
            $id=$row['id'];
            $scores[$id]=($scores[$id]??0)+1/(60+$rank+1);
            $docs[$id]=$row;
        }
    }
    arsort($scores);
    $result=$seen=[];
    foreach ($scores as $id=>$_) {
        $row=$docs[$id];
        $uid=$row['uid'];
        if (($seen[$uid]??0)>=2) continue;
        $seen[$uid]=($seen[$uid]??0)+1;
        $result[]=$row;
        if (count($result)===$k) break;
    }
    return $result;
}
function retrieve(PDO $db,Cloud $api,string $question,string $category,bool $online): array {
    [$type,$num,$tokens]=plan($question,$category);
    $lex=lexical($db,$type,$num,$tokens);
    $vec=[]; $mode='lexical';
    if ($online && cfg('VECTOR_MODE','off')!=='off') {
        try {
            $vec=dense($db,$api,$question,$type,$num);
            $mode=$vec ? 'hybrid' : 'no_vector_match';
        } catch (ServiceFailure) { $mode='vector_unavailable'; }
    }
    return ['sources'=>fuse([$lex,$vec]),'mode'=>$mode];
}
// Inspect the remainder of the best matching provision for limitations.
// Keep offsets into the same immutable source and do not invent cross-references.
function expand(PDO $db,array $sources): array {
    if (!$sources) return [];
    $top=$sources[0];
    $others=rows($db,'SELECT '.COLUMNS.' FROM chunks c JOIN units u ON u.uid=c.uid WHERE c.uid=? AND c.id<>? ORDER BY c.pos LIMIT 150',[$top['uid'],$top['id']]);
    $extra=[];
    foreach ($others as $r) {
        if (preg_match('/तर[ ,।]|बाहेक|प्रतिबन्ध|अपवाद|स्पष्टीकरण|नहुने/u',$r['passage'])) $extra[]=$r;
    }
    $merged=[];
    foreach (array_merge([$top],array_slice($extra ?: $others,0,2),$sources) as $r) $merged[$r['id']]=$r;
    return array_slice(array_values($merged),0,6);
}
