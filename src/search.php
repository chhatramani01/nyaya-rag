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
        'buyer'=>'उपभोक्ता उपभोक्ताको', 'purchaser'=>'उपभोक्ता', 'customer'=>'उपभोक्ता',
        'defective'=>'त्रुटिपूर्ण', 'product'=>'वस्तु वस्तुको', 'damages'=>'क्षतिपूर्ति क्षतिपूर्तिको',
        'compensation'=>'क्षतिपूर्ति क्षतिपूर्तिको', 'claim'=>'दाबी','caste'=>'जात जाति',
        'discriminate'=>'भेदभाव समानता','state'=>'राज्यले','records'=>'अभिलेख अभिलेखमा',
        'sensitive'=>'गोपनीयता','withhold'=>'प्रवाह','public'=>'सार्वजनिक','request'=>'निवेदन',
        'fee'=>'दस्तुर शुल्क','fees'=>'दस्तुर शुल्क','hours'=>'समय घण्टा','work'=>'काम श्रम',
        'employee'=>'श्रमिक कर्मचारी','overtime'=>'अतिरिक्त समय','wages'=>'पारिश्रमिक',
        'salary'=>'पारिश्रमिक तलब','employer'=>'रोजगारदाता','payment'=>'भुक्तानी',
        'weekly'=>'साप्ताहिक','holiday'=>'बिदा','return'=>'फिर्ता','seller'=>'बिक्रेताको',
        'obligations'=>'दायित्व','duty'=>'कर्तव्य','refund'=>'फिर्ता','business'=>'व्यावसायिक',
        'senior'=>'ज्येष्ठ','citizens'=>'नागरिक नागरिकको','women'=>'महिलाको',
        'social'=>'सामाजिक','justice'=>'न्याय','security'=>'सुरक्षा सुरक्षाको',
        'pollution'=>'प्रदूषण','correspondence'=>'पत्राचार','transit'=>'अन्तरिम ट्रान्जिट',
        'birth'=>'जन्म','marriage'=>'विवाह','divorce'=>'सम्बन्ध विच्छेद','court'=>'अदालत',
        'tax'=>'कर','rent'=>'बहाल','insurance'=>'बीमा','police'=>'प्रहरी','contract'=>'करार',
        'company'=>'कम्पनी','land'=>'जग्गा','registration'=>'दर्ता','bank'=>'बैंक',
        'education'=>'शिक्षा शिक्षामा','equality'=>'समानता समानताको','privacy'=>'गोपनीयता गोपनीयताको',
        'health'=>'स्वास्थ्य','clean'=>'स्वच्छ','environment'=>'वातावरण वातावरणको','citizenship'=>'नागरिकता','consumer'=>'उपभोक्ता उपभोक्ताको',
        'protection'=>'संरक्षण','labour'=>'श्रम','labor'=>'श्रम','maternity'=>'प्रसूति','sick'=>'बिरामी',
        'leave'=>'बिदा','child'=>'बालबालिका बालबालिकाको','children'=>'बालबालिका बालबालिकाको',
        'information'=>'सूचना सूचनाको','freedom'=>'स्वतन्त्रता स्वतन्त्रताको','property'=>'सम्पत्ति सम्पत्तिको',
        'employment'=>'रोजगारी','tourist'=>'पर्यटक','study'=>'अध्ययन','visa'=>'भिसा','immigration'=>'अध्यागमन',
        'food'=>'खाद्य','inspector'=>'निरीक्षक','language'=>'भाषा','religion'=>'धर्म धार्मिक',
        'discrimination'=>'भेदभाव','parliament'=>'संसद','election'=>'निर्वाचन','housing'=>'आवास',
    ];
    // Topic expansions are general vocabulary, never provision IDs.
    $concepts=[
        '/सूचना|information/u'=>'सूचनाको सूचना',
        '/(माग्ने|माग्न|निवेदन)/u'=>'प्राप्त कार्यविधि',
        '/शुल्क|दस्तुर/u'=>'दस्तुर शुल्क',
        '/काम|श्रमिक|कर्मचारी/u'=>'श्रम श्रमिक',
        '/घण्टा|दैनिक/u'=>'समय घण्टा',
        '/थप समय|अतिरिक्त समय|कर लगाउन/u'=>'बढी समय बाध्य',
        '/पढ्न|अध्ययन/u'=>'अध्ययन',
        '/भिसा/u'=>'अध्यागमन',
        '/अर्को मुलुक|ट्रान्जिट/u'=>'अन्तरिम ट्रान्जिट',
        '/प्रदूषण|प्रदुषण/u'=>'वातावरणको प्रदूषण',
        '/पत्राचार/u'=>'गोपनीयताको',
        '/सामान/u'=>'वस्तु',
        '/विद्यालय/u'=>'शिक्षा शिक्षामा',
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
    $tokens=array_diff($tokens,explode(' ','मैले मेरो दिन दिने कसले व्यक्तिगत सरकारी कार्यालय गर्ने गर्न कसैलाई बारे लाग्ने लिए लिँदा लगाउन मिल्छ पाइन्छ पाइने पाउँछ पाउन पाउने छौँ लिन लिने जाने दिनु के हो रहेका पर्छ छैन कस्तो कसलाई बारेमा केमा कसरी नहुने तिर्नुपर्ने तोक्छ जान हुँदै नपाउने'));
    foreach($concepts as $pattern=>$words) if (preg_match($pattern,$q)) array_push($tokens,...explode(' ',$words));
    return [$category,$num,array_slice(array_values(array_unique($tokens)),0,20)];
}

const COLUMNS = 'c.id,c.uid,c.pos,c.law,c.heading,c.passage,u.category,u.kind,u.num,u.chapter,u.url,u.inferred,u.prev,u.next,length(u.body) as total';
function impact(PDO $db,string $category,array $tokens): ?array {
    $path=ROOT.'/var/retrieval.sqlite';
    if (!$tokens || !is_file($path)) return null;
    try {
        static $fast=null;
        $fast??=new PDO('sqlite:'.$path,null,null,[PDO::SQLITE_ATTR_OPEN_FLAGS=>PDO::SQLITE_OPEN_READONLY]);
        $meta=$fast->query('SELECT * FROM meta')->fetch(PDO::FETCH_ASSOC);
        if ($meta['version']!=1 || $meta['rev']!==$db->query('SELECT rev FROM meta')->fetchColumn()) return null;
        $q=$fast->prepare('SELECT idf,postings FROM terms WHERE term=?');
        $scores=$coverage=[];
        foreach ($tokens as $token) {
            $q->execute([$token]);
            if(!($row=$q->fetch(PDO::FETCH_ASSOC))) continue;
            foreach(json_decode($row['postings'],true,flags:JSON_THROW_ON_ERROR) as $cat=>$hits) {
                if ($category!=='' && $cat!==$category) continue;
                foreach($hits as [$w,$id]) {
                    $scores[$id]=($scores[$id]??0)+$w*min(5.5,max(1.25,$row['idf']));
                    $coverage[$id]=($coverage[$id]??0)+1;
                }
            }
        }
        if(!$scores) return [];
        foreach($scores as $id=>$score) $scores[$id]=$score*(1+0.22*min(6,$coverage[$id]-1));
        arsort($scores);
        $top=array_slice($scores,0,40,true);
        $ids=implode(',',array_map('intval',array_keys($top)));
        $result=rows($db,'SELECT '.COLUMNS." FROM chunks c JOIN units u USING(uid) WHERE c.id IN ($ids)");
        if($category!=='') $result=array_filter($result,fn($r)=>$r['category']===$category);
        usort($result,fn($a,$b)=>$top[$b['id']]<=>$top[$a['id']]);
        return $result;
    } catch (PDOException|JsonException) { return null; }
}

function lexical(PDO $db,string $category,string $num,array $tokens): array {
    // A constitutional article number identifies a unique unit. Unmatched
    // morphology in the rest of the question must not hide that article.
    if ($num!=='' && $category==='constitution') $tokens=[];
    if($num==='' && ($fast=impact($db,$category,$tokens))!==null) return $fast;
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
    $vector = cfg('VECTOR_MODE')==='ri1'?randomIndex(enrich($query,plan($query,$category)[2])):$api->embed(['task: search result | query: '.$query])[0];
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
    foreach ($lists as $channel=>$list) {
        foreach ($list as $rank=>$row) {
            $id=$row['id'];
            $scores[$id]=($scores[$id]??0)+($channel===0 ? 1.0 : 0.85)/(9+$rank);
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
    if(cfg('ANSWER_MODE','evidence')==='evidence')$tokens=enrich($question,$tokens);
    $lex=lexical($db,$type,$num,$tokens);
    if(cfg('ANSWER_MODE','evidence')==='evidence')$lex=rankedLookup($db,$question,$type,$num,$tokens,$lex);
    $vec=[]; $mode='lexical';
    // A part-number lookup has a single authority and needs no remote embedding.
    if ($num!=='' && $type==='constitution' && cfg('EXACT_LOOKUP','1')==='1')
        return ['sources'=>fuse([$lex]),'mode'=>'exact'];
    if ($online && cfg('VECTOR_MODE','off')!=='off') {
        try {
            $vec=dense($db,$api,$question,$type,$num);
            $mode=$vec ? 'hybrid' : 'no_vector_match';
        } catch (ServiceFailure) { $mode='vector_unavailable'; }
    }
    $fused=fuse([$lex,$vec]);
    if($law=namedLaw($question,$type)){
        $filtered=array_values(array_filter($fused,fn($r)=>str_starts_with($r['law'],$law)));
        if($filtered)$fused=$filtered;
        if(str_starts_with($law,'बाल') && $lex && str_starts_with($lex[0]['law'],$law)){
            $scoped=[];
            foreach(array_merge(array_slice($lex,0,3),$fused) as $hit){
                if(str_starts_with($hit['law'],$law))$scoped[$hit['id']]=$hit;
            }
            $fused=array_slice(array_values($scoped),0,6);
        }
    }
    return ['sources'=>$fused,'mode'=>$mode];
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
