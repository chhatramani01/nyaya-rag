<?php
declare(strict_types=1);

class ServiceFailure extends RuntimeException {}
class Cloud {
    /** Only provider names and status codes. Never store credentials or prompt text. */
    public array $attempts=[];
    public string $auditDraft="";
    public array $timings=[];
    private array $unavailable=[];
    private int $callLimit=25000;
    public function __construct(private float $deadline=INF) {}

    protected function post(string $url, array $headers, array $payload): array {
        $millis = min($this->callLimit, (int)(1000*min(60,$this->deadline-microtime(true))));
        if ($millis<200) throw new ServiceFailure('Time budget exceeded');
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST=>true, CURLOPT_RETURNTRANSFER=>true, CURLOPT_CONNECTTIMEOUT_MS=>min(4000,$millis),
            CURLOPT_TIMEOUT_MS=>$millis, CURLOPT_HTTPHEADER=>array_merge(['Content-Type: application/json'],$headers),
            CURLOPT_POSTFIELDS=>json($payload), CURLOPT_FOLLOWLOCATION=>false, CURLOPT_SSL_VERIFYPEER=>true,
            CURLOPT_SSL_VERIFYHOST=>2,
        ]);
        $start=hrtime(true);
        $body = curl_exec($ch);
        $stage=str_contains($url,':embedContent')||str_ends_with($url,'/embed')?'embed':
            (str_contains($url,'.pinecone.io/')?'pinecone':'llm');
        $this->timings[$stage]=($this->timings[$stage]??0)+(int)round((hrtime(true)-$start)/1e6);
        $status = curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
        if ($body===false && curl_errno($ch)===CURLE_OPERATION_TIMEDOUT)
            throw new ServiceFailure('Provider timeout',408);
        if ($body === false || $status<200 || $status>=300) throw new ServiceFailure('Upstream HTTP '.$status,$status);
        if (trim($body)==='' && str_ends_with($url,'/documents/delete')) return [];
        $parsed = json_decode($body,true);
        if (!is_array($parsed) || isset($parsed['error'])) throw new ServiceFailure('Invalid response');
        return $parsed;
    }
    private function key(string $name): string {
        $s = cfg($name);
        if ($s==='' || preg_match('/[\r\n]/',$s)) throw new ServiceFailure('Missing '.$name);
        return $s;
    }
    private function google(string $action, array $data): array {
        return $this->post('https://generativelanguage.googleapis.com/v1beta/models/'.$action,
            ['x-goog-api-key: '.$this->key('GEMINI_API_KEY')],$data);
    }
    public function generate(string $name,string $prompt): string {
        if (isset($this->unavailable[$name])) throw new ServiceFailure('Provider already failed');
        $retries=$name==='google'?max(0,min(2,(int)cfg('GOOGLE_RETRIES','1'))):0;
        $alternate=$name==='groq'?trim(cfg('GROQ_FALLBACK_MODEL')):'';
        $model=null;
        for ($i=0;;$i++) {
            try {
                // Bound a stalled gateway so the next configured route has a chance to answer.
                $order=providers();
                $position=array_search($name,$order,true);
                $remaining=$position===false ? 0 : count($order)-1-$position;
                $this->callLimit=40000;
                if ($remaining>0) {
                    $seconds=min(60,$this->deadline-microtime(true));
                    $this->callLimit=min(8500,(int)(1000*$seconds/($remaining+1)));
                }
                $s=$this->complete($name,$prompt,$model);
                if (trim($s)==='') throw new ServiceFailure('Empty model response',422);
                $this->attempts[]=['provider'=>$name,'code'=>200];
                return $s;
            } catch (ServiceFailure $e) {
                $code=$e->getCode();
                $this->attempts[]=['provider'=>$name,'code'=>$code];
                if($code===429 && $model===null && $alternate!=='' &&
                    $alternate!==cfg('GROQ_MODEL','openai/gpt-oss-20b') && $this->deadline-microtime(true)>2) {
                    $model=$alternate;
                    continue;
                }
                if ($i>=$retries || !in_array($code,[408,500,502,503,504],true)
                    || $this->deadline-microtime(true)<(count(providers())>1?16:10)) {
                    $this->unavailable[$name]=true;
                    throw $e;
                }
                usleep(650000*(1<<$i)+random_int(0,200000));
            } finally {
                $this->callLimit=25000;
            }
        }
    }
    private function complete(string $name, string $prompt, ?string $alternate=null): string {
        if ($name==='google') {
            $model=cfg('GOOGLE_MODEL','gemma-4-31b-it');
            $options=['temperature'=>0.1,'maxOutputTokens'=>2048];
            if (str_starts_with($model,'gemma-4-')) $options['thinkingConfig']=['thinkingLevel'=>'minimal'];
            $out = $this->google(rawurlencode($model).':generateContent',[
                'contents'=>[['role'=>'user','parts'=>[['text'=>$prompt]]]],
                'generationConfig'=>$options]);
            $s = '';
            foreach ($out['candidates'][0]['content']['parts'] ?? [] as $part) {
                if (empty($part['thought'])) $s .= $part['text'] ?? '';
            }
            return $s;
        }
        [$url,$model,$key] = match($name) {
            'groq'=>['https://api.groq.com/openai/v1/chat/completions',$alternate??cfg('GROQ_MODEL','openai/gpt-oss-20b'),'GROQ_API_KEY'],
            'openrouter'=>['https://openrouter.ai/api/v1/chat/completions',cfg('OPENROUTER_MODEL','openrouter/free'),'OPENROUTER_API_KEY'],
        };
        $data=['model'=>$model,'messages'=>[['role'=>'user','content'=>$prompt]],'temperature'=>0.1,'max_tokens'=>1400];
        if ($name==='groq' && str_starts_with($model,'openai/gpt-oss-')) {
            $data['reasoning_effort']='low';
            $data['response_format']=['type'=>'json_object'];
        }
        if($name==='groq' && str_starts_with($model,'qwen/')){
            $data['reasoning_effort']='none';
            $data['response_format']=['type'=>'json_object'];
        }
        if($name==='openrouter' && $model==='openrouter/free') {
            $data['response_format']=['type'=>'json_object'];
            $data['reasoning']=['effort'=>'low'];
        }
        $reply=$this->post($url,['Authorization: Bearer '.$this->key($key)],$data);
        return (string)($reply['choices'][0]['message']['content'] ?? '');
    }
    public function embed(array $texts): array {
        $mode = cfg('VECTOR_MODE','off');
        if ($mode==='embeddinggemma') {
            $url = cfg('EG_URL','http://127.0.0.1:8250/embed');
            if (!preg_match('~^(?:https://[a-zA-Z0-9.-]+|http://127\.0\.0\.1)(?::\d+)?/embed$~D',$url))
                throw new ServiceFailure('Invalid embedding endpoint');
            $out = $this->post($url,['Authorization: Bearer '.$this->key('EG_TOKEN')],['texts'=>$texts]);
            if (($out['revision']??'')!==EG_REV) throw new ServiceFailure('Embedding revision mismatch');
            $vectors = $out['vectors'] ?? [];
        } elseif ($mode==='gemini') {
            $vectors = [];
            foreach ($texts as $text) {
                $response = $this->google('gemini-embedding-2:embedContent',
                    ['model'=>'models/gemini-embedding-2','content'=>['parts'=>[['text'=>$text]]],'outputDimensionality'=>768]);
                $vectors[] = $response['embedding']['values'] ?? [];
            }
        } else throw new ServiceFailure('Set VECTOR_MODE');
        if (!is_array($vectors) || count($vectors)!==count($texts)) throw new ServiceFailure('Invalid batch');
        foreach ($vectors as $v) {
            if (!is_array($v)||count($v)!==768||!array_is_list($v)) throw new ServiceFailure('Dimension mismatch');
            $norm = 0;
            foreach ($v as $x) {
                if (!is_numeric($x)||!is_finite((float)$x)) throw new ServiceFailure('Non-finite embedding');
                $norm += $x*$x;
            }
            if ($norm<=0) throw new ServiceFailure('Empty embedding');
        }
        return $vectors;
    }
    private function documents(string $namespace,string $op,array $payload): array {
        if (!preg_match('/^[a-z0-9_-]{1,100}$/iD',$namespace)) throw new ServiceFailure('Invalid namespace');
        $path="namespaces/$namespace/documents/$op";
        $host = rtrim(preg_replace('~^https://~','',cfg('PINECONE_HOST')),'/');
        if (!preg_match('/^[a-z0-9.-]+\.pinecone\.io$/iD',$host)) throw new ServiceFailure('Invalid Pinecone host');
        return $this->post("https://$host/$path",['Api-Key: '.$this->key('PINECONE_API_KEY'),
            'X-Pinecone-Api-Version: 2026-10'],$payload);
    }
    public function upsert(string $ns,array $docs): void {
        if (!$docs) throw new ServiceFailure('Empty batch');
        $r=$this->documents($ns,'upsert',['documents'=>$docs]);
        if (($r['upserted_count']??null)!==count($docs)) throw new ServiceFailure('Incomplete document upsert');
    }
    public function search(string $ns,array $vector,int $k, string $category=''): array {
        if (count($vector)!==768 || $k<1 || $k>100) throw new ServiceFailure('Invalid search parameters');
        $args=['top_k'=>$k,'score_by'=>[['type'=>'dense_vector','fields'=>['embedding'],'values'=>$vector]],
            'include_fields'=>['uid','category']];
        if ($category!=='') $args['filter']=['category'=>['$eq'=>$category]];
        $r=$this->documents($ns,'search',$args);
        $hits=$r['matches']??null;
        if (!is_array($hits)||!array_is_list($hits)) throw new ServiceFailure('Invalid matches');
        foreach ($hits as $hit) {
            if (!is_string($hit['_id']??null)) throw new ServiceFailure('Invalid document id');
        }
        return $hits;
    }
    public function removeTestDocuments(string $ns,array $ids): void {
        if (!str_starts_with($ns,'check-') || !$ids) throw new ServiceFailure('Expected isolated test namespace');
        $this->documents($ns,'delete',['ids'=>array_values($ids)]);
    }
}
function space(PDO $db): string {
    $prefix = cfg('PINECONE_NAMESPACE','nyaya-v1');
    if (!preg_match('/^[a-z0-9_-]{1,30}$/iD',$prefix)) throw new ServiceFailure('Invalid namespace');
    return $prefix.'-'.cfg('VECTOR_MODE','off').'-'.substr($db->query('SELECT rev FROM meta')->fetchColumn(),0,12);
}
function vectorRecords(Cloud $api,array $chunks): array {
    $texts = array_map(fn($c)=>'title: '.$c['law'].' '.$c['heading'].' | text: '.$c['passage'],$chunks);
    $vectors = $api->embed($texts);
    $out = [];
    foreach ($chunks as $i=>$c) {
        $out[] = ['_id'=>'c'.$c['id'],'embedding'=>$vectors[$i],'category'=>$c['category'],'uid'=>$c['uid']];
    }
    return $out;
}
