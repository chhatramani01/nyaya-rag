<?php
declare(strict_types=1);
// Document aliases constrain a named Act or Rules, never an expected answer or section.
function namedLaw(string $q,string $cat):string {
    $names=[
      'बाल श्रम'=>'child labo[u]?r|बाल श्रम',
      'श्रम ऐन'=>'labo[u]?r (act|law)|श्रम ऐन',
      'बालबालिका सम्बन्धी ऐन'=>'children act|act relating to children|बालबालिका सम्बन्धी ऐन',
      'वैयक्तिक गोपनीयता'=>'privacy act|वैयक्तिक गोपनीयता',
      'उपभोक्ता संरक्षण'=>'consumer (protection|law)|उपभोक्ता संरक्षण',
      'सूचनाको हक'=>'right to information|सूचनाको हक',
      'अध्यागमन'=>'immigration|अध्यागमन',
      'अनिवार्य तथा निःशुल्क शिक्षा'=>'compulsory and free education|अनिवार्य तथा निःशुल्क शिक्षा',
    ];
    if($cat==='constitution')return '';
    foreach($names as $law=>$pattern)if(preg_match('~'.$pattern.'~iu',$q))return $law;
    return '';
}
function enrich(string $q,array $terms):array {
    $glossary=[
      'flag'=>'झण्डा','national'=>'राष्ट्रिय','colour'=>'रंगको','power'=>'राजकीयसत्ता', 'sovereign'=>'सार्वभौमसत्ता','tongues'=>'मातृभाषाहरू राष्ट्रभाषा',
      'citizenship'=>'नागरिकता नागरिकताबाट','deprived'=>'वञ्चित','arrest'=>'पक्राउ',
      'torture'=>'यातना','detainees'=>'थुनामा','untouchability'=>'छुवाछूत','places'=>'स्थानमा',
      'concern'=>'सरोकारको','language'=>'भाषा','cultural'=>'संस्कृति','practices'=>'अभ्यास अभ्यासको',
      'labour'=>'श्रम','food'=>'खाद्य खाद्यको','lineage'=>'वंशीय','participation'=>'सहभागिता',
      'dalits'=>'दलितलाई दलित','quality'=>'गुणस्तरीय','goods'=>'वस्तु','services'=>'सेवा',
      'remedies'=>'उपचार उपचारको','remedy'=>'उपचार','federal'=>'संघीय','tiers'=>'तह',
      'structure'=>'संरचना','president'=>'राष्ट्रपति राष्ट्रपतिको','term'=>'पदावधि कार्यकाल',
      'house'=>'सभा','representatives'=>'प्रतिनिधि','provincial'=>'प्रदेश','legislature'=>'व्यवस्थापिका',
      'unicameral'=>'एकसदनात्मक','probation'=>'परीक्षणकाल','part-time'=>'आंशिक','elsewhere'=>'अन्यत्र',
      'extra'=>'अतिरिक्त','pay'=>'पारिश्रमिक','remuneration'=>'पारिश्रमिक','annual'=>'वार्षिक',
      'increment'=>'वृद्धि','home'=>'घर','accumulate'=>'सञ्चित','gratuity'=>'उपदान',
      'complaint'=>'उजूरी','complaints'=>'उजूरी','complain'=>'उजूरी','commission'=>'आयोग',
      'label'=>'लेबल','manufactured'=>'उत्पादन','council'=>'परिषद्को परिषद्','meet'=>'बैठक',
      'cctv'=>'सिसिटिभि','consent'=>'मञ्जुरी','residential'=>'आवासमा','child'=>'बालक बालबालिका',
      'children'=>'बालबालिका','registration'=>'दर्ता जन्मदर्ता','naming'=>'नामाकरण','views'=>'धारणा',
      'club'=>'क्लब','offences'=>'कसूरजन्य','interest'=>'हित हितलाई','prioritised'=>'प्राथमिकता',
      'arrival'=>'आगमन','form'=>'फाराम','transfer'=>'स्थानान्तरण','literacy'=>'साक्षरता',
      'programmes'=>'कार्यक्रम','published'=>'प्रकाशन','visa'=>'भिसा','payment'=>'भुक्तानी',
      'refund'=>'फिर्ता','family'=>'परिवार','consumer'=>'उपभोक्ता','leave'=>'बिदा',
      'corruption'=>'भ्रष्टाचार','criminal'=>'फौजदारी','appeal'=>'पुनरावेदन','bail'=>'धरौटी',
      'disability'=>'अपाङ्गता','lease'=>'बहाल','property'=>'सम्पत्ति','negligence'=>'लापरवाही',
      'liability'=>'दायित्व','injury'=>'क्षति','trust'=>'गुठी','fraud'=>'ठगी','treaty'=>'सन्धि',
    ];
    foreach(preg_split('/[^a-z-]+/',strtolower($q)) as $word)if(isset($glossary[$word]))array_push($terms,...explode(' ',$glossary[$word]));
    foreach($terms as $t)if(mb_strlen($t)>=4 && preg_match('/(को|का|ले|लाई|बाट|मा)$/u',$t)===0 && in_array($t,['आवास','मृत्युदण्ड','अभ्यास','तह','बालक','जन्मदर्ता','स्वास्थ्य','सहभागिता','संरक्षण','मञ्जुरी','प्रकाशन'],true))$terms[]=$t.'को';
    return array_slice(array_values(array_unique($terms)),0,32);
}
function rankedLookup(PDO $db,string $q,string $type,string $num,array $terms,array $lex):array {
    $law=namedLaw($q,$type);
    if(!$law || !$terms)return $lex;
    $topics=array_values(array_filter($terms,fn($t)=>!str_contains($law,$t)&&!in_array($t,['बालबालिकाले','अन्तर्गत','श्रम','सम्बन्धी','उपभोक्ताको','अध्यागमन','नियमावलीमा','बालबालि','आफ्नो','नियमावली','ऐनले'],true)));
    if($topics)$terms=$topics;
    if(str_starts_with($law,'बाल')){
        $filtered=array_filter($terms,fn($t)=>!in_array($t,['बाल','बालकको','बालबालिकाको','फाराम','बालबालिकालाई','भन्छ','ऐनमा','बालबालिका','बालक','आफ्नो','कसबाट','पाउँछन्','वर्ष'],true));
        if($filtered)$terms=array_values($filtered);
        foreach(['age|उमेर'=>'उमेर','care|हेरचाह'=>'हेरचाह संरक्षण','मुनिका|सिकाइ|learning'=>'सिक्न शिक्षा प्रारम्भिक','कुरा राख|speak|expression'=>'अभिव्यक्ति स्वतन्त्रता','club|क्लब'=>'क्लब संस्था','minimum|न्यूनतम'=>'पूरा'] as $re=>$extra)
            if(preg_match('~'.$re.'~iu',$q))array_push($terms,...explode(' ',$extra));
    }
    $where='u.law LIKE ? AND terms MATCH ?';
    $args=[$law.'%',implode(' OR ',array_map(fn($s)=>'"'.$s.'"',$terms))];
    if($type){$where.=' AND u.category=?';$args[]=$type;}
    if($num!==''){$where.=' AND u.num=?';$args[]=$num;}
    // Restrict FTS5 to the range of the named law. Recheck its name in SQL.
    // The 0.3 retrieval index has no bounds table. Its slower path is still valid.
    try{
        $fast=new PDO('sqlite:'.ROOT.'/var/retrieval.sqlite',null,null,[PDO::SQLITE_ATTR_OPEN_FLAGS=>PDO::SQLITE_OPEN_READONLY]);
        $bounds=rows($fast,"SELECT min(lo) AS lo,max(hi) AS hi FROM bounds WHERE law LIKE ? AND (category=? OR ?='')",[$law.'%',$type,$type])[0];
        if($bounds['lo']!==null){
            $where.=' AND terms.rowid BETWEEN ? AND ?';
            $args[]=$bounds['lo'];$args[]=$bounds['hi'];
        }
    }catch(PDOException){}
    $matching=rows($db,'SELECT '.COLUMNS.' FROM terms JOIN chunks c ON c.id=terms.rowid JOIN units u ON u.uid=c.uid WHERE '.$where.' ORDER BY bm25(terms,0,7,1),c.id LIMIT 40',$args);
    $scores=[];
    foreach($matching as $i=>$r){
        $weight=1/(3+$i);
        foreach($terms as $term){
            if(mb_strlen($term)<3)continue;
            $weight+=str_contains($r['heading'],$term)?.19:0;
            $weight+=str_contains($r['passage'],$term)?.085:0;
            if(str_starts_with($law,'बाल') && str_contains(mb_substr($r['passage'],0,120),$term))$weight+=.18;
        }
        $scores[$r['id']]=$weight;
    }
    usort($matching,fn($a,$b)=>$scores[$b['id']]<=>$scores[$a['id']]);
    $unique=[];
    foreach(array_merge($matching,$lex) as $r)$unique[$r['id']]=$r;
    return array_slice(array_values($unique),0,40);
}
