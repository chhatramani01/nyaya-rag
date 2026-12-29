<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/init.php';
function check(bool $condition,string $message): void {
    static $n=0;
    if (!$condition) throw new Exception('FAIL '.$message);
    echo ++$n.' ok '.$message."\n";
}
putenv('ANSWER_MODE=legacy');
putenv('GROQ_FALLBACK_MODEL='); // Legacy provider-order fixtures. See guardrails.php for model fallback.
class Stub extends Cloud {
    public array $requests=[];
    public array $queue=[];
    protected function post(string $url,array $headers,array $payload): array {
        $this->requests[]=[$url,$payload];
        $value=array_shift($this->queue);
        if ($value instanceof Throwable) throw $value;
        if (!is_array($value)) throw new Exception('Unexpected HTTP request');
        return $value;
    }
}
putenv('AI_TIMEOUT_SECONDS=500'); check(webBudget()===90,'web timeout upper bound');
putenv('AI_TIMEOUT_SECONDS=invalid'); check(webBudget()===22,'web timeout invalid fallback');
putenv('AI_TIMEOUT_SECONDS');
$db=corpus();
$fixture=[['passage'=>'पहिलो वाक्य यहाँ छ । अर्को वाक्य यहाँ छ ।']];
$c=['text'=>'Statement','source'=>1,'span'=>2];
check(validateClaims(json(['claims'=>[$c]]),$fixture)[0]['quote']==='अर्को वाक्य यहाँ छ ।','hydrate selected span');
foreach([0,3,'2',null] as $bad)check(validateClaims(json(['claims'=>[['span'=>$bad]+$c]]),$fixture)===[],'reject invalid span');
check(validateClaims(json(['claims'=>[['quote'=>'fabricated quote']+$c]]),$fixture)===[],'reject span conflict');
$fake=new Stub();
putenv('PROVIDERS=google,groq,openrouter');
putenv('VECTOR_MODE=off');
putenv('REVIEW_CLAIMS=0'); putenv('AGENT_REWRITE=0');
foreach (['GEMINI','PINECONE','GROQ','OPENROUTER'] as $x) putenv($x.'_API_KEY=fixture');
putenv('PINECONE_HOST=example.svc.pinecone.io');
check((int)$db->query('SELECT COUNT(*) FROM units')->fetchColumn()===33455,'snapshot count');
check((int)$db->query('SELECT COUNT(*) FROM units u WHERE next IS NOT NULL AND NOT EXISTS (SELECT 1 FROM units n WHERE n.uid=u.next)')->fetchColumn()===0,'navigation links');
$r=ask($db,$fake,'धारा ३१','','ne',false);
check($r['sources'][0]['uid']==='constitution-000:section-31' && !$fake->requests,'offline Devanagari lookup');
check(ask($db,$fake,'article 99999','','en',true)['status']==='no_sources','abstain on absent article');
check(ask($db,$fake,'xyzzy " OR 1=1','','en',false)['sources']===[],'unrecognized terms abstain');
check(ask($db,$fake,'Article 17','','en',false)['steps']===['retrieve','expand'],'long section expansion');
$quote=mb_substr($r['sources'][0]['passage'],0,50);
$claim=['text'=>'Example claim','source'=>1,'quote'=>$quote];
check(validateClaims(json(['claims'=>[$claim]]),$r['sources'])===[$claim],'exact span');
foreach ([['source'=>99],['source'=>0],['quote'=>'invented text'],['text'=>'See [2]'],['quote'=>3],['source'=>'1']] as $bad)
    check(!validateClaims(json(['claims'=>[$claim,$bad+$claim]]),$r['sources']),'reject malformed batch');
$fake->queue=[new ServiceFailure('rate',429),['choices'=>[['message'=>['content'=>json(['claims'=>[$claim]])]]]]];
$out=ask($db,$fake,'Article 31','','en',true);
check($out['provider']==='groq' && $out['claims']===[$claim],'provider fall through and quote verification');
check(str_ends_with($fake->requests[0][0],'gemma-4-31b-it:generateContent'),'Google URL');
$fake->queue=[['choices'=>[['message'=>['content'=>'test']]]]];
check($fake->generate('openrouter','test')==='test' && $fake->requests[2][1]['model']==='openrouter/free','OpenRouter');
putenv('VECTOR_MODE=gemini');
$vec=array_fill(0,768,.04);
$fake->queue=[['embedding'=>['values'=>$vec]],['matches'=>[['_id'=>'c'.$r['sources'][0]['id'],'uid'=>$r['sources'][0]['uid']],['_id'=>'stale']]]];
check(retrieve($db,$fake,'Article 31','',true)['mode']==='exact' && count($fake->queue)===2,'skip remote vector for article');
putenv('EXACT_LOOKUP=0');
$hybrid=retrieve($db,$fake,'Article 31','',true);
check($hybrid['mode']==='hybrid' && count($hybrid['sources'])===1,'hybrid RRF deduplication');
check($fake->requests[4][1]['filter']['category']['$eq']==='constitution','namespace filter');
$fake->queue=[['embedding'=>['values'=>[1,2]]]];
check(retrieve($db,$fake,'Article 31','',true)['mode']==='vector_unavailable','embedding dimension failure');
$ns=space($db);
putenv('VECTOR_MODE=embeddinggemma');
check(space($db)!==$ns,'model-isolated namespaces');
putenv('PINECONE_HOST=evil.example.net');
try { $fake->search('safe',$vec,2); check(false,'host'); } catch (ServiceFailure) { check(true,'host validation'); }
$counter=new PDO('sqlite::memory:');
$counter->exec('CREATE TABLE quota(bucket TEXT PRIMARY KEY,expires INTEGER,hits INTEGER)');
charge($counter,'test',1,3600);
try {charge($counter,'test',1,3600);check(false,'throttle');}catch(Throttled){check(true,'atomic throttle');}
$fake=new Stub();
putenv('VECTOR_MODE=off');putenv('AGENT_REWRITE=1');putenv('REVIEW_CLAIMS=1');
$wrap=fn($text)=>['candidates'=>[['content'=>['parts'=>[['text'=>$text]]]]]];
$fake->queue=[$wrap(json(['search'=>'शिक्षा सम्बन्धी हक'])),$wrap(json(['claims'=>[$claim]])),$wrap('{"supported":false}')];
$demo=ask($db,$fake,'Where can I find the right to education?','constitution','en',true);
check(in_array('refine',$demo['steps'],true) && !$demo['claims'] && !$fake->queue,'query refinement and rejection by reviewer');
$fake->queue=[$wrap(json(['claims'=>[$claim]])),$wrap('{"supported":true}')];
check(ask($db,$fake,'Article 31','','en',true)['claims']===[$claim],'accepted evidence review');
putenv('PINECONE_HOST=https://example.svc.pinecone.io/');
putenv('VECTOR_MODE=gemini');
$transport=new Stub;
$transport->queue=[['embedding'=>['values'=>$vec]],['upserted_count'=>1],['matches'=>[['_id'=>'c2','uid'=>'example','category'=>'act']]],[]];
$docs=vectorRecords($transport,[['law'=>'Example','heading'=>'Title','passage'=>'Sample','category'=>'act','id'=>2,'uid'=>'example']]);
$transport->upsert('check-fixture',$docs);
$hits=$transport->search('check-fixture',$vec,5,'act');
$transport->removeTestDocuments('check-fixture',['c2']);
$paths=array_map(fn($r)=>parse_url($r[0],PHP_URL_PATH),array_slice($transport->requests,1));
check($paths===array_map(fn($op)=>'/namespaces/check-fixture/documents/'.$op,['upsert','search','delete']),'Pinecone document paths');
check($transport->requests[1][1]['documents'][0]===['_id'=>'c2','embedding'=>$vec,'category'=>'act','uid'=>'example'],'document metadata and vector field');
check($hits[0]['_id']==='c2' && $transport->requests[2][1]['score_by'][0]===['type'=>'dense_vector','fields'=>['embedding'],'values'=>$vec],'dense search clause');
check($transport->requests[3][1]===['ids'=>['c2']],'delete by id');
try { $transport->removeTestDocuments('prod',['x']);check(false,'namespace'); }catch(ServiceFailure){check(true,'restrict test deletes');}
try { $transport->search('../other',$vec,1);check(false,'namespace'); }catch(ServiceFailure){check(true,'invalid namespace');}
$transport->queue=[['upserted_count'=>0],['hits'=>[]]];
try { $transport->upsert('check-fixture',$docs);check(false,'partial'); }catch(ServiceFailure){check(true,'prevent checkpoint on partial upload');}
try { $transport->search('check-fixture',$vec,1);check(false,'matches'); }catch(ServiceFailure){check(true,'invalid search response');}
putenv('GOOGLE_RETRIES=1'); putenv('REVIEW_CLAIMS=0');
$fault=fn()=>new ServiceFailure('unavailable',503);
$message=fn($x)=>['choices'=>[['message'=>['content'=>$x]]]];
$ok=json(['claims'=>[$claim]]);
$retry=new Stub;
$retry->queue=[$fault(),$wrap($ok)];
check(synthesize($retry,'Article 31','en',$r['sources'])['provider']==='google' && count($retry->attempts)===2,'503 recovery on Google');
$retry=new Stub;
$retry->queue=[$fault(),$fault(),$message($ok)];
check(synthesize($retry,'Article 31','en',$r['sources'])['provider']==='groq','503 twice then Groq');
$retry=new Stub;
$retry->queue=[new ServiceFailure('quota',429),$fault(),$message($ok)];
check(synthesize($retry,'Article 31','en',$r['sources'])['provider']==='openrouter','quota then Groq outage then OpenRouter');
$retry=new Stub;
$retry->queue=[$wrap('{"claims":[]}')];
check(synthesize($retry,'Article 31','en',$r['sources'])['status']==='unverified' && count($retry->attempts)===1,'abstentions never trigger provider shopping');
putenv('REVIEW_CLAIMS=1');
$retry=new Stub;
$retry->queue=[$wrap($ok),new ServiceFailure('quota',429),$message($ok),$message('{"supported":true}')];
check(synthesize($retry,'Article 31','en',$r['sources'])['provider']==='groq' && count($retry->attempts)===4,'review outage repeats both stages on fallback');
check($retry->requests[0][1]['generationConfig']['thinkingConfig']['thinkingLevel']==='minimal','Gemma 4 minimal thinking');
$slow=new Stub(microtime(true)+11);
$slow->queue=[new ServiceFailure('timeout',408),$message($ok),$message('{"supported":true}')];
check(synthesize($slow,'Article 31','en',$r['sources'])['provider']==='groq' &&
    array_column($slow->attempts,'code')===[408,200,200],'preserve fallback budget after slow Google');
$offline=new Stub;
$offline->queue=[new ServiceFailure('denied',403),$fault(),$fault()];
$down=synthesize($offline,'Article 31','en',$r['sources']);
check(!$down['claims'] && $down['status']==='provider_unavailable' && count($offline->attempts)===3,'total outage blocks synthesis');
$stale=new Stub;
$stale->queue=[['embedding'=>['values'=>$vec]],['matches'=>[['_id'=>'c'.$r['sources'][0]['id'],'uid'=>'act-stale']]]];
check(retrieve($db,$stale,'Article 31','',true)['mode']==='no_vector_match','mismatched Pinecone uid rejected');

$chain=new Stub(microtime(true)+20);
$chain->queue=[new ServiceFailure('auth',401),new ServiceFailure('timeout',408),$message($ok),$message('{"supported":true}')];
check(synthesize($chain,'Article 31','en',$r['sources'])['provider']==='openrouter'
    && array_column($chain->attempts,'code')===[401,408,200,200],'OpenRouter verifies after Google denial and Groq timeout');
$unavailable=new Stub();
$unavailable->queue=[$fault(),$fault(),new ServiceFailure('quota',429),$fault()];
putenv('VECTOR_MODE=off');
$result=ask($db,$unavailable,'Article 31','constitution','ne',true);
check($result['status']==='provider_unavailable' && !$result['claims']
    && $result['sources'][0]['uid']==='constitution-000:section-31','show primary source if all providers fail');

foreach([
 ['निकायले शुल्क तोक्छ।','लागतका आधारमा दस्तुर तोकिनेछ ।'],
 ['अदालतमा ९० दिनभित्र निवेदन दिन सकिन्छ।','एक महिनाभित्र निवेदन दिन सकिनेछ ।'],
 ['व्यक्तिगत विवरण गोप्य हुन्छ।','कानून बमोजिम बाहेक गोपनीयता कायम हुन्छ ।'],
 ['धारा ९९ अनुसार हक छ।','प्रत्येक नागरिकलाई यो अधिकार हुन्छ ।'],
 ['सबै शुल्क निषेध छन्।','देहायका शीर्षकमा शुल्क लिन हुँदैन:-']
] as [$t,$span]){
    check(riskInSummary($t,$span),'reject unsupported authority, number, qualification or list');
    $candidate=['source'=>1,'text'=>$t,'span'=>1];
    check(validateClaims(json(['claims'=>[$candidate]]),[['passage'=>$span]])===[],'reject unsafe summary during span validation');
}
check(!riskInSummary('कानून बमोजिम बाहेक गोपनीयता कायम हुन्छ।','कानून बमोजिम बाहेक गोपनीयता कायम हुन्छ ।'),'retain exceptions');

// Re-run captured responses through the same validator used for live requests.
$rejected=[];
foreach(json_decode(file_get_contents(ROOT.'/eval/v3/interim-run.json'),true) as $item){
    $sources=[];
    foreach($item['sources'] as $ref){
        $sources[]=rows($db,'SELECT passage FROM chunks WHERE id=? AND uid=?',[$ref['id'],$ref['uid']])[0];
    }
    if(!validateClaims(json(['claims'=>$item['claims']]),$sources))$rejected[]=$item['case']+1;
}
check($rejected===[1,2,5,8,9,11],'replay earlier model failures through integrated validator');
$accepted=0;
foreach(json_decode(file_get_contents(ROOT.'/eval/v3/live-run.json'),true) as $item){
    $sources=[];
    foreach($item['sources'] as $ref){
        $sources[]=rows($db,'SELECT passage FROM chunks WHERE id=? AND uid=?',[$ref['id'],$ref['uid']])[0];
    }
    $claims=validateClaims(json(['claims'=>$item['claims']]),$sources);
    check($claims===$item['claims'] && (bool)$claims===($item['status']==='answered'),'final live case '.($item['case']+1).' matches integrated checks');
    $accepted+=(int)(bool)$claims;
}
check($accepted===json_decode(file_get_contents(ROOT.'/eval/v3/live-scores.json'),true)['answered'],'final coverage matches release scores');
