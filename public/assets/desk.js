'use strict';
const $=id=>document.getElementById(id);
function prefersEnglish(){
 try{return localStorage.getItem('language')==='en'}
 catch{return new URLSearchParams(location.search).get('lang')==='en'}
}
let en=prefersEnglish(), boot, matters=[], mid=0, data={}, page='chat', busy=false;
const t=(n,e)=>en?e:n;
const make=(tag,text,cls)=>{
 const x=document.createElement(tag);
 if(text!=null)x.textContent=text;
 if(cls)x.className=cls;
 return x;
};
function group(cls,...items){const d=make('div',null,cls);d.append(...items);return d}
function btn(label,fn,cls){
 const b=make('button',label,cls);b.type='button';b.onclick=()=>Promise.resolve().then(fn).catch(error);return b;
}
function link(label,href){const a=make('a',label);a.href=href;return a}
function logo(){
 const a=link('NyayaRAG','./');a.className='wordmark';
 const i=make('img');i.src='assets/mark.svg';i.width=36;i.alt='';a.prepend(i);return a;
}
function input(type,placeholder,value=''){
 const x=make(type==='area'?'textarea':'input');
 if(type!=='area')x.type=type;
 x.placeholder=placeholder;x.value=value;x.setAttribute('aria-label',placeholder);
 return x;
}
function labeled(title,x){const l=make('label',title,'stack');l.append(x);return l}
function note(text){return make('p',text,'subtle')}
function confirmButton(name,fn){return btn(name,()=>{if(confirm(t('यो कार्य फिर्ता गर्न मिल्दैन। जारी राख्ने?','This cannot be undone. Continue?')))return fn()},'danger')}
const close=()=>$('box').close();
$('dismiss').onclick=close;
function modal(title,...els){
 $('boxTitle').textContent=title;$('boxBody').replaceChildren(...els);
 $('warning').textContent='';if(!$('box').open)$('box').showModal();$('box').scrollTop=0;
}
let timer;
function error(e){
 const errors={login:t('फेरि लगइन गर्नुहोस्।','Sign in again.'),credentials:t('ईमेल र पासवर्ड जाँच्नुहोस्।','Check email and password. Use 12–72 bytes.'),
 quota:t('मासिक एआई सीमा पुग्यो।','Monthly AI allowance reached.'),rate_limit:t('केही समयपछि प्रयास गर्नुहोस्।','Rate limit reached. Try again later.'),
 signup:t('खाता बनाउन सकिएन।','Could not create account. Try signing in.'),matter_limit:t('मुद्दाको सीमा पुग्यो।','Matter limit reached.'),
 expired:t('पृष्ठ फेरि खोल्नुहोस्।','Session changed. Reload the page.'),invite:t('निमन्त्रणा कोड जाँच्नुहोस्।','Check your invitation code.')};
 const box=$('box').open?$('warning'):$('toast');
 box.textContent=errors[e.message]||t('कार्य पूरा भएन। विवरण र जडान जाँच्नुहोस्।','Could not complete that action. Check the fields and connection.');
 box.hidden=false;clearTimeout(timer);timer=setTimeout(()=>{box.textContent='';if(box.id==='toast')box.hidden=true},6000);
}
async function call(op,fields={},pub=false){
 const response=await fetch(pub?'api.php':'desk-api.php',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':boot?.csrf||''},body:JSON.stringify({op,...fields}),signal:AbortSignal.timeout(fields.online?((boot?.timeout||22)+12)*1000:35000)});
 const v=await response.json();
 if(!response.ok)throw new Error(v.error);
 return v;
}
const act=(op,fields)=>call(op,{matter:mid,...fields});
const switcher=()=>btn(t('EN','नेपाली'),()=>{try{localStorage.setItem('language',en?'ne':'en');location.reload()}catch{location.search='?lang='+(en?'ne':'en')}});
function login(create=false){
 const panel=make('form');
 const name=input('email',t('इमेल','Email')),pw=input('password',t('पासवर्ड','Password')),inv=input('password','Invitation code');
 name.required=pw.required=true;pw.minLength=12;pw.autocomplete=create?'new-password':'current-password';name.autocomplete='username';
 const submit=make('button',create?t('खाता बनाउनुहोस्','Create account'):t('लगइन गर्नुहोस्','Sign in'),'primary');
 panel.append(group('strip',make('strong',t('कानूनी कार्यकक्ष','Legal workspace')),switcher()),make('h2',create?t('नयाँ खाता','Open your workspace'):t('स्वागत छ','Welcome back')));
 if(!boot.enabled){
  panel.append(note(t('MySQL जडान आवश्यक छ।','Connect MySQL to enable private workspaces.')),link(t('सार्वजनिक खोज →','Open public research →'),'./'));
 }else{
  panel.append(labeled(t('इमेल','Email'),name),labeled(t('पासवर्ड · कम्तीमा १२ अक्षर','Password · 12 characters minimum'),pw));
  if(create&&boot.invite)panel.append(labeled('Invitation code',inv));
  panel.append(submit,btn(create?t('लगइन गर्नुहोस्','Already registered? Sign in'):t('खाता बनाउनुहोस्','Create account'),()=>login(!create)),note(t('परीक्षण संस्करण। गोप्य ग्राहक विवरण नराख्नुहोस्।','Pilot workspace. Do not enter confidential client details.')));
 }
 panel.onsubmit=async e=>{
  e.preventDefault();submit.disabled=true;
  try{await call(create?'signup':'login',{email:name.value,password:pw.value,invite:inv.value});await start()}
  catch(e){error(e)}finally{submit.disabled=false}
 };
 panel.append(link(t('गोपनीयता र स्रोत','Privacy and sources'),'privacy.html'));
 const pic=make('img');pic.src='assets/himalaya.svg';pic.alt='';
 $('app').replaceChildren(group('login',group('welcome',logo(),make('h1',t('प्रमाणमा आधारित कानूनी अनुसन्धान','Nepal’s laws, one matter at a time.')),pic),panel));
}
const tabs=()=>({chat:t('अनुसन्धान','Research chat'),draft:t('मस्यौदा','Draft studio'),files:t('टिपोट र काम','Notes & tasks'),memory:t('स्मृति','Memory'),eval:t('मूल्याङ्कन','RAG evaluation'),account:t('खाता','Account')});
async function refresh(){
 matters=(await call('list')).matters;
 if(!matters.some(m=>m.id===mid))mid=matters[0]?.id||0;
 data=mid?await act('open'):{entries:[]};
 draw();
}
async function start(){
 document.documentElement.lang=en?'en':'ne';
 boot=await call('boot');
 if(!boot.user)return login();
 await refresh();
}
function createMatter(){
 const title=input('text',t('मुद्दाको शीर्षक','Matter name'));title.maxLength=120;
 modal(t('नयाँ फाइल','New matter'),labeled(t('शीर्षक','Title'),title),
 note(t('गोपनीयताका लागि साङ्केतिक नाम प्रयोग गर्नुहोस्।','Use a neutral label instead of a client name.')),
 btn(t('बनाउनुहोस्','Create matter'),async()=>{mid=(await call('create',{title:title.value})).id;page='chat';close();await refresh()},'primary'));
}
function draw(){
 const side=make('aside'),m=matters.find(x=>x.id===mid),u=boot.user;
 side.append(logo(),btn(t('＋ नयाँ फाइल','＋ New matter'),createMatter,'new'));
 for(const [key,title] of Object.entries(tabs())){
  if(key!=='account'){
   const entry=btn(title,()=>{page=key;draw()},page===key?'chosen':'');
   const paths={chat:'M4 4h16v12H9l-5 4z M8 9h8 M8 12h5',draft:'M15 5l4 4 M5 15 17 3l4 4-12 12-5 1z M13 20h8',files:'M5 4h14v16H5z M8 9l2 2 5-5 M9 15h6',memory:'M5 4h14v16l-7-5-7 5z',eval:'M4 4v16h16 M8 15v-4 M13 15V6 M18 15V9'};
   const svg=document.createElementNS('http://www.w3.org/2000/svg','svg');
   svg.setAttribute('viewBox','0 0 24 24');svg.setAttribute('aria-hidden','true');
   const path=document.createElementNS(svg.namespaceURI,'path');path.setAttribute('d',paths[key]);svg.append(path);
   entry.prepend(svg);side.append(entry);
  }
 }
 side.append(make('small',t('फाइलहरू','Matters')));
 for(const item of matters)side.append(btn(item.title,async()=>{if(busy)return;mid=item.id;page='chat';await refresh()},'case'+(mid===item.id?' chosen':'')));
 side.append(group('bottom',btn(u.email,()=>{page='account';draw()})));
 const work=group('work'),compose=group('compose'),scroll=group('scroll',work);
 const bar=group('workTop',btn('☰',()=>side.classList.toggle('open'),'menu'),make('strong',m?.title||tabs()[page]),link(t('कानून सङ्ग्रह ↗','Law library ↗'),'./#library'),switcher(),btn(u.pro?'Pro':'Free',()=>{page='account';draw()}));
 const space=group('workspace',bar,scroll,compose);
 space.onclick=e=>{if(!e.target.closest('.menu'))side.classList.remove('open')};
 $('app').replaceChildren(group('layout',side,space));
 if(page==='account')return account(work);
 if(page==='eval')return evaluation(work).catch(error);
 if(!mid){
  work.append(hero(t('पहिलो फाइल खोल्नुहोस्','Start your first matter'),t('प्रत्येक फाइलमा संवाद, स्मृति र मस्यौदा छुट्टाछुट्टै रहन्छन्।','Keep research, drafts and memory separate for each matter.')),btn(t('＋ नयाँ फाइल','＋ New matter'),createMatter,'primary'));
  return;
 }
 if(page==='memory')return memory(work);
 if(page==='draft')return drafts(work);
 if(page==='files')return notebook(work);
 chat(work,compose);const latest=work.querySelector('.reply:last-child');if(latest)scroll.scrollTop=latest.getBoundingClientRect().top-scroll.getBoundingClientRect().top;
}
function hero(title,desc){
 const i=make('img');i.src='assets/himalaya.svg';i.alt='';
 return group('hero',group('',make('small',t('नेपाल · अनुसन्धान','Nepal · Research desk')),make('h1',title),make('p',desc)),i);
}
function tile(tag,label,fn){
 const b=btn('',fn,'card');b.append(make('span',tag),make('div',label));return b;
}
async function read(s){
 const r=await call('unit',{uid:s.uid},true);
 const a=link(t('मूल कागजात ↗','Ministry document ↗'),r.url);a.target='_blank';a.rel='noreferrer';
 modal(r.law,make('h2',r.heading),note(r.uid+(r.inferred?' · '+t('अनुमानित नम्बर','Inferred numbering'):'')),make('article',r.body),a);
}
function citation(s,i){return '['+(i+1)+'] '+s.law+' · '+s.heading+' · '+s.uid}
function message(entry){
 const {question,result:r,usedMemory}=entry.payload;
 const wrap=group('reply',group('question',question),make('strong','NyayaRAG'));
 const status={unverified:t('उत्तर पुष्टि हुन सकेन।','Could not verify an answer.'),provider_unavailable:t('एआई उपलब्ध छैन।','AI unavailable.'),no_sources:t('मिल्दो स्रोत भेटिएन।','No matching passage.'),sources_only:t('सम्बन्धित अंशहरू','Matching passages')};
 if(r.notice)wrap.append(note(r.notice));
 if(r.method==='editorial')wrap.append(note(t('दफाको व्याख्या · मूलपाठ जाँच्नुहोस्','Provision note · check original wording')));
 if(r.guard)wrap.append(note(t('नेपालको कानूनबारे सार्वजनिक प्रश्न मात्र सोध्नुहोस् ।','Only public Nepal law questions are supported.')));
 else if(status[r.status])wrap.append(make('p',status[r.status]));
 for(const c of r.claims){
  const p=make('p',c.text+' ');p.append(btn('['+c.source+']',()=>read(r.sources[c.source-1]),'tag'));wrap.append(p);if(c.quote!==c.text)wrap.append(make('blockquote',c.quote));
 }
 if(!r.claims.length&&r.sources.length)wrap.append(make('blockquote',r.sources[0].passage));
 r.sources.forEach((s,i)=>wrap.append(btn(citation(s,i),()=>read(s),'row')));
 const details=make('details');
 details.append(make('summary',t('प्रमाण र जाँच','Evidence & checks')),note([r.engine,r.provider,r.mode,r.steps.join(' → '),usedMemory?t('स्मृति प्रयोग भयो','Memory used'):''].filter(Boolean).join(' · ')));
 if(r.claims.length)details.append(note(r.claims.filter(c=>r.sources[c.source-1]?.passage.includes(c.quote)).length+'/'+r.claims.length+t(' उद्धरण मेल खाए। अर्थ आफैँ जाँच्नुहोस्।',' quotes matched. Check the interpretation separately.')));
 wrap.append(details,group('strip',btn(t('टिपोट बनाउनुहोस्','Save as note'),()=>editor('note',{title:question.slice(0,100),text:r.claims.map(c=>c.text+' ['+c.source+']').join('\n')+'\n'+r.sources.map((s,i)=>citation(s,i)+'\n'+s.url).join('\n')})),remove(entry)));
 return wrap;
}
function chat(work,dock){
 const chats=data.entries.filter(e=>e.kind==='chat');
 const box=make('form'),q=input('area',t('कानूनी प्रश्न सोध्नुहोस्…','Ask about Nepal’s laws…'));q.maxLength=600;q.required=true;q.rows=2;
 if(!chats.length){
  work.append(hero(t('के खोज्दै हुनुहुन्छ?','What are you researching?'),t('प्रश्न सोध्नुहोस्। मूल दफा सँगै हेर्नुहोस्।','Ask a question and inspect the original provision.')));
  const ideas=group('tiles');
  for(const [title,question] of [[t('श्रम','Employment'),t('श्रम ऐनमा प्रसूति बिदाको व्यवस्था के छ?','Labour Act maternity leave')],[t('मौलिक हक','Fundamental rights'),t('संविधानको धारा ३१ मा के छ?','What does Article 31 say about education?')]]){
   ideas.append(tile(title,question,()=>{q.value=question;q.focus()}));
  }
  work.append(ideas);
 }else chats.forEach(e=>work.append(message(e)));
 const cat=make('select');
 ['','constitution','act','rules','ordinance','procedure','directive','records'].forEach((c,i)=>cat.add(new Option((en?['All sources','Constitution','Acts','Rules','Ordinances','Procedures','Directives','Records']:['सबै स्रोत','संविधान','ऐन','नियम','अध्यादेश','कार्यविधि','निर्देशिका','अभिलेख'])[i],c)));
 cat.setAttribute('aria-label','Sources');
 const ai=input('checkbox','AI'),label=make('label','AI');label.prepend(ai);
 ai.disabled=!boot.providers.length&&boot.vector==='off';
 const send=make('button',busy?t('खोज्दै…','Searching…'):t('पठाउनुहोस् ↑','Send ↑'),'primary');
 send.disabled=busy;
 const privacy=note((ai.disabled?t('स्थानीय खोज','Local search'):t('एआई वैकल्पिक','AI optional'))+' · '+(data.remember?t('स्मृति खुला','Memory on'):t('स्मृति बन्द','Memory off'))+t(' · कानूनी सल्लाह होइन।',' · Not legal advice.'));
 ai.onchange=()=>{if(ai.checked)privacy.textContent=t('प्रश्न, सन्दर्भ र अंश बाह्य सेवामा जान्छन्। ','Questions, enabled memory and sources may leave this server. ')+[...boot.providers,boot.vector==='off'?'':boot.vector+' / Pinecone'].filter(Boolean).join(', ');else privacy.textContent=t('स्थानीय खोज','Local search')};
 box.append(q,group('actions',cat,label,send));
 q.onkeydown=e=>{if(e.key==='Enter'&&!e.shiftKey&&!e.isComposing){e.preventDefault();box.requestSubmit()}};
 box.onsubmit=async e=>{
  e.preventDefault();if(busy)return;
  busy=true;send.disabled=true;send.textContent=t('खोज्दै…','Searching…');
  try{await act('chat',{question:q.value,lang:en?'en':'ne',online:ai.checked,category:cat.value});busy=false;await start()}
  catch(err){error(err)}finally{busy=false;send.disabled=false;send.textContent=t('पठाउनुहोस् ↑','Send ↑')}
 };
 dock.append(box,privacy);
}
function memory(w){
 const content=input('area',t('सन्दर्भ','Context'),data.memory),check=input('checkbox','Memory');check.checked=data.remember;
 const label=make('label',t('यस फाइलको स्मृति प्रयोग गर्ने','Use memory in this matter'));label.prepend(check);
 w.append(make('h2',tabs().memory),make('p',t('स्मृति खोल्दा यो टिपोट र पछिल्ला दुई प्रश्न प्रयोग हुन्छन्। संवाद बन्द गर्दा पनि इतिहास रहन्छ।','When enabled, this note and the last two questions help interpret follow-ups. Turning it off retains the history.')),
 content,label,group('strip',btn(t('सुरक्षित गर्नुहोस्','Save settings'),async()=>{await act('memory',{remember:check.checked,text:content.value});page='chat';await refresh()},'primary'),
 confirmButton(t('संवाद र स्मृति हटाउनुहोस्','Clear chat and memory'),async()=>{await act('clear');await refresh()}),
 confirmButton(t('फाइल हटाउनुहोस्','Delete matter'),async()=>{await act('delete');mid=0;page='chat';await refresh()})));
}
function remove(e){return confirmButton(t('हटाउनुहोस्','Delete'),async()=>{await act('remove',{entry:e.id});await refresh()})}
function download(title,text){
 const a=link('export',URL.createObjectURL(new Blob([text],{type:'text/plain;charset=utf-8'})));
 a.download=title.replace(/[^\p{L}\p{N}\p{M} -]/gu,'_')+'.txt';a.click();setTimeout(()=>URL.revokeObjectURL(a.href),5000);
}
function rtf(name,body){
 let text='{\\rtf1\\ansi\\uc1{\\fonttbl{\\f0 Nirmala UI;}}\\f0\\fs23 ';
 const raw=name+'\n\n'+body;
 for(let i=0;i<raw.length;i++){
  const n=raw.charCodeAt(i);
  text+=n===10?'\\par\n':(n>=32&&n<127&&!['{','}','\\'].includes(raw[i]))?raw[i]:'\\u'+(n>32767?n-65536:n)+'?';
 }
 const a=link('',URL.createObjectURL(new Blob([text+'}'],{type:'application/rtf'})));
 a.download='NyayaRAG-draft.rtf';a.click();setTimeout(()=>URL.revokeObjectURL(a.href),5000);
}
function editor(kind,v={},entry=0){
 const title=input('text',t('शीर्षक','Title'),v.title||''),body=input('area',t('विवरण','Details'),v.text||''),due=input('date','Due');
 title.maxLength=140;body.maxLength=16000;body.id='editor';
 const parts=[labeled(t('शीर्षक','Title'),title),body];
 if(kind==='draft'){
  const who=input('text',t('पक्ष वा संस्था','Party or organization')),facts=input('area',t('तथ्य र मिति','Facts and dates'));
  const fields=make('details');
  fields.append(make('summary',t('तथ्य थप्नुहोस्','Insert matter facts')),who,facts,btn(t('थप्नुहोस्','Insert'),()=>{
   body.value=who.value+'\n'+facts.value+'\n\n'+body.value;fields.open=false;
  }));
  parts.splice(1,0,fields);
  const findings=make('div');
  parts.push(group('strip',btn(t('मस्यौदा जाँच','Check draft'),()=>{
    const rules=[
      [/\[\s*(?:…|\.\.\.)\s*\]/u,t('खाली ठाउँ भर्नुहोस्।','Complete all placeholder fields.')],
      [/(?:सधैँ|बिनाशर्त|guaranteed|unconditionally|forever)/iu,t('निरपेक्ष शब्द जाँच्नुहोस्।','Review absolute promises.')],
      [/(?:NPR|रु[. ]|रुपैयाँ)/iu,t('रकम र भुक्तानी मिति रुजु गर्नुहोस्।','Reconcile amounts and payment dates.')]
    ];
    const issues=rules.filter(([re])=>re.test(body.value)).map(([,msg])=>msg);
    if(!/https:\/\/www\.moljpa\.gov\.np\//.test(body.value))issues.push(t('मन्त्रालयको स्रोत भेटिएन।','No Ministry link found.'));
    findings.replaceChildren(note(t('शब्दमा आधारित प्रारम्भिक जाँच मात्र।','Local wording checks only. This is not a legal opinion.')),...issues.map(x=>make('p','• '+x)));
   }),btn(t('Word फाइल','Word RTF'),()=>rtf(title.value,body.value))),findings);
 }
 if(kind==='task')parts.push(labeled(t('मिति (ईस्वी संवत्)','Due date (AD)'),due));
 else parts.push(group('strip',btn(t('पाठ डाउनलोड','Download TXT'),()=>download(title.value,body.value)),btn(t('प्रिन्ट / PDF','Print / PDF'),()=>{
  const article=make('article',title.value+'\n\n'+body.value);$('boxBody').append(article);
  $('boxBody').classList.add('printing');window.print();article.remove();$('boxBody').classList.remove('printing');
 })));
 parts.push(btn(t('सुरक्षित गर्नुहोस्','Save'),async()=>{
  await act(entry?'edit':'save',{kind,entry,title:title.value,text:body.value,date:due.value});
  page=kind==='draft'?'draft':'files';close();await refresh();
 },'primary'));
 modal(kind==='draft'?tabs().draft:tabs().files,...parts);
}
function card(e){
 const v=e.payload;
 const box=group('panel',group('strip',make('strong',v.title),make('span',e.due||e.created.slice(0,10),'tag')),make('article',v.text));
 const controls=group('strip',remove(e));
 if(e.kind==='task')controls.prepend(btn(e.completed?t('✓ सकियो · पुनः खोल्नुहोस्','✓ Done · Reopen'):t('सम्पन्न गर्नुहोस्','Mark complete'),async()=>{await act('toggle',{entry:e.id});await refresh()}));
 else controls.prepend(btn(t('सम्पादन','Edit'),()=>editor(e.kind,v,e.id)));
 box.append(controls);return box;
}
function drafts(w){
 const options=[
  ['कानूनी सूचना','Legal notice','प्रेषक|प्रापक|तथ्यक्रम|आधार|माग र जवाफको मिति|हस्ताक्षर','Sender|Recipient|Chronology|Legal basis|Requested action and response date|Signature'],
  ['सम्झौतापत्र','Agreement','पक्षहरू|उद्देश्य|सेवा र भुक्तानी|अवधि|समाप्ति र विवाद समाधान|हस्ताक्षर','Parties|Purpose|Services and payment|Term|Termination and dispute resolution|Signatures'],
  ['निवेदन','Application','सम्बन्धित निकाय|निवेदक|विषय|तथ्य|अनुरोध|संलग्न कागजात|हस्ताक्षर','Authority|Applicant|Subject|Facts|Request|Attachments|Signature'],
  ['मुद्दा सारांश','Case brief','पक्ष|प्रक्रियागत इतिहास|प्रश्न|प्रमाण|विपक्षका तर्क|जोखिम र आगामी कदम','Parties|Procedural history|Issues|Evidence|Counterarguments|Risks and next steps'],
  ['बहस नोट','Hearing brief','सुनुवाइको मिति|विवादित विषय|मुख्य तर्क|नजिर जाँच|सम्भावित प्रश्न|माग','Hearing date|Contested issues|Submissions|Authorities to verify|Likely questions|Relief'],
  ['प्रमाण सूची','Evidence register','सङ्केत|स्रोत|सङ्कलन मिति|सत्यापन|सान्दर्भिकता|बाँकी कागजात','Exhibit ID|Origin|Date obtained|Authentication|Relevance|Missing records']
 ];
 const grid=group('tiles');
 const last=data.entries.filter(e=>e.kind==='chat').at(-1)?.payload.result;
 options.forEach(([a,b,n,e],i)=>{
  const title=t(a,b);
  grid.append(tile('0'+(i+1),title+' ↗',()=>{
   const header=t('समीक्षाका लागि मस्यौदा','Working draft for review')+' · '+new Date().toLocaleDateString('en-CA',{timeZone:'Asia/Kathmandu'});
   const text=[header,...t(n,e).split('|').map((v,i)=>(i+1)+'. '+v+'\n[ … ]')];
   if(last?.sources.length){
    text.push(t('जाँच गर्नुपर्ने अनुसन्धान स्रोतहरू','Research references to verify'));
    last.sources.slice(0,3).forEach((s,j)=>text.push(citation(s,j)+'\n'+s.url));
   }
   editor('draft',{title,text:text.join('\n\n')});
  }));
 });
 w.append(make('h2',tabs().draft),make('p',t('अन्तिम खोजका स्रोतसहित सम्पादनयोग्य ढाँचा। प्रयोगअघि कानून व्यवसायीले जाँच गर्नुपर्छ।','Editable outlines include references from the last search. Counsel must review the facts, citations and format before use.')),grid,make('h3',t('सुरक्षित मस्यौदा','Saved drafts')));
 data.entries.filter(e=>e.kind==='draft').reverse().forEach(e=>w.append(card(e)));
}
function notebook(w){
 w.append(make('h2',tabs().files),group('strip',btn(t('＋ टिपोट','＋ Note'),()=>editor('note'),'primary'),btn(t('＋ नयाँ काम','＋ Task'),()=>editor('task'),'primary')));
 const tasks=data.entries.filter(e=>e.kind==='task').sort((a,b)=>a.completed-b.completed||a.due.localeCompare(b.due));
 if(!tasks.length)w.append(note(t('मिति आफैँ जाँच्नुहोस्। स्वचालित सूचना छैन।','Check dates independently. No reminders are sent.')));
 [...tasks,...data.entries.filter(e=>e.kind==='note').reverse()].forEach(e=>w.append(card(e)));
}
async function evaluation(w){
 const scores=await call('evaluation'),r=scores.comparison;
 const current=group('panel',make('small',t('नयाँ परीक्षण · ०.४','New study · 0.4')),
 make('h3',t('१०० कानूनी प्रश्न','100 legal questions')),
 note(t('प्रश्न, उत्तर, प्रमाण र त्रुटिहरू हेर्नुहोस् ।','Compare model drafts, original excerpts, target provisions and errors.')),
 link(t('पूरा प्रतिवेदन खोल्नुहोस् ↗','Open evaluation report ↗'),'benchmark.html'));
 w.append(current);
 const percent=n=>(100*n).toFixed(1)+'%';
 w.append(make('small','NyayaRAG · Retrieval lab'),make('h2',t('खोज गुणस्तर','Retrieval quality')),
 make('p',t('६ कागजातका ६६९ दफा र १२ प्रश्नमा स्थानीय परीक्षण। यो प्रत्यक्ष सेवाको तथ्याङ्क होइन।','Local comparison on 12 paraphrased questions and 669 sections across six documents. These are recorded experiments, not live account statistics.')));
 if(scores.hosted){
  const live=scores.hosted;
  const summary=group('panel',make('small',t('अघिल्लो परीक्षण · ०.३','Previous evaluation · 0.3')),
   make('h3',t('पाइनकोन र एआई प्रदायक','Pinecone and model providers')),
   note(live.date+' · '+live.documents+t(' परीक्षण अंश · ',' temporary passages · ')+live.questions+t(' प्रश्न',' questions')));
  for(const [label,value] of [
   ['Hit@1',live.hit1],['Hit@5',live.hit5],
   [t('उत्तर','Answered'),live.answered/live.questions],
   [t('लक्षित स्रोत','Cites target'),live.citing_target/live.questions]]){
    const meter=make('progress');meter.max=1;meter.value=value;
    summary.append(group('barChart',make('b',label),meter,make('b',percent(value))));
  }
  summary.append(note(t('एउटा लक्ष्य प्रति प्रश्न। यसबाट कानूनी शुद्धता प्रमाणित हुँदैन।','One target per question. A correct citation alone cannot establish legal accuracy.')));
  summary.append(note('MRR@5 '+live.mrr5.toFixed(3)+' · nDCG@5 '+live.ndcg5.toFixed(3)+' · p95 '+(live.p95_ms/1000).toFixed(1)+' s'));
  const rows=make('details');
  rows.append(make('summary',t('प्रश्न र उत्तरको अवस्था','Question and answer status')));
  for(const [i,c] of live.cases.entries()){
   rows.append(make('b',r.cases[i].q),note([c.status,c.provider,c.mode,c.ms+' ms',c.expected,'Rank '+(c.rank||'—')].filter(Boolean).join(' · ')),
    btn(t('स्रोत पढ्नुहोस्','Read target provision'),()=>read({uid:c.expected})));
  }
  summary.append(rows);w.append(summary);
 }
 w.append(link(t('प्रश्न, उत्तर र स्रोत हेर्नुहोस् ↗','See prompts, outputs and sources ↗'),'benchmark.html'));
 const audit=data.entries.filter(e=>e.kind==='chat');
 if(audit.length){
  const inspect=make('details');
  inspect.append(make('summary',t('यस फाइलको मूल्याङ्कन','Evaluate this matter')));
  for(const entry of audit){
   const result=entry.payload.result;
   const gold=input('text',t('अपेक्षित दफा ID','Expected provision ID'));
   const report=note('');
   const assess=btn(t('जाँच्नुहोस्','Score'),()=>{
    const id=gold.value.trim();if(!id)return;
    const rank=[...new Set(result.sources.map(s=>s.uid))].slice(0,5).indexOf(id)+1;
    const count=result.claims.filter(c=>result.sources[c.source-1]?.passage.includes(c.quote)).length;
    report.textContent='Hit@5 '+Number(rank>0)+' · RR@5 '+(rank?1/rank:0).toFixed(3)+' · '+(result.claims.length?'Exact quotes '+count+'/'+result.claims.length:'No generated answer');
   });
   inspect.append(group('panel',make('b',entry.payload.question),gold,assess,report));
  }
  w.append(inspect);
 }
 const panel=group('panel',make('strong','Hit@5'));
 for(const name of ['bm25','dense','rrf']){
  const meter=make('progress');meter.max=1;meter.value=r[name]['hit@5'];
  panel.append(group('barChart',make('b',name==='rrf'?'Hybrid RRF':name.toUpperCase()),meter,make('b',percent(meter.value))));
 }
 w.append(panel);
 const table=make('table');
 function row(items,tag='td'){const tr=make('tr');items.forEach(x=>tr.append(make(tag,x)));table.append(tr)}
 row(['Run','Hit@1','Hit@5','MRR@5'],'th');
 for(const name of ['bm25','dense','rrf'])row([name.toUpperCase(),percent(r[name]['hit@1']),percent(r[name]['hit@5']),r[name]['MRR@5'].toFixed(3)]);
 w.append(table,make('h3',t('उद्धरण जाँच','Ragas · quotation audit')),make('p',t('शब्द खोजमा १२ मध्ये १० वटा अंश आए। सबै उद्धरण मिले पनि पहिलो स्रोत ३ पटक मात्र सही थियो।','The extractive baseline returned 10 of 12 snippets. All returned quotes matched, but only 3 of 12 first sources matched the target. A verbatim quote alone cannot prove an answer is correct.')));
 w.append(make('h3',t('प्रश्नअनुसार नतिजा','Inspect each question')));
 for(const item of r.cases){
  const details=make('details');details.append(make('summary',item.q),note(item.gold+' · BM25 '+(item.bm25||'—')+' · Dense '+(item.dense||'—')+' · RRF '+(item.rrf||'—')),btn(t('स्रोत पढ्नुहोस्','Read expected source'),()=>read({uid:item.gold})));w.append(details);
 }
}
function account(w){
 const u=boot.user;
 w.append(make('h2',tabs().account),make('strong',u.email),group('panel',make('b',u.pro?'Pro · '+u.plan_until:'Free'),
 make('p',u.used+' / '+u.limit+t(' एआई अनुसन्धान यस महिना',' AI requests this month')),
 note(t('प्रो योजनाको अनुरोध व्यवस्थापकले हेर्नेछन्। यहाँ रकम काटिँदैन।','Plan requests are reviewed by the operator. No payment is taken here.'))));
 if(!u.pro)w.append(u.requested?note(t('अनुरोध पठाइयो','Upgrade requested')):btn(t('प्रो अनुरोध','Request Pro'),async()=>{await call('upgrade');await start()},'primary'));
 w.append(btn(t('लगआउट','Sign out'),async()=>{await call('logout');location.reload()}));
 w.append(link(t('गोपनीयता र स्रोत','Privacy and sources'),'privacy.html'));
 if(!u.is_admin)w.append(group('panel',make('b',t('खाता मेटाउनुहोस्','Delete account')),
   note(t('फाइल, संवाद र मस्यौदा स्थायी रूपमा मेटिनेछन्।','Permanently delete your matters, chats, drafts and account.')),
   btn(t('खाता मेटाउनुहोस्','Delete account'),()=>{
     const pw=input('password','Password');pw.autocomplete='current-password';
     modal(t('स्थायी रूपमा मेटाउने?','Permanently delete your account?'),labeled(t('पासवर्ड','Current password'),pw),
      note(t('यो कार्य उल्टाउन सकिँदैन।','This cannot be undone. Backups may remain until expiry.')),
      btn(t('मेटाउनुहोस्','Delete permanently'),async()=>{await call('erase_account',{password:pw.value});location.reload()},'danger'));
   },'danger')));
 if(u.is_admin)w.append(btn('Manage subscriptions',()=>admin()));
}
async function admin(next){
 const list=await call(next?'plan':'admin',next);
 const cards=list.users.map(u=>{
  const date=input('date','Pro until',u.plan_until||'');
  return group('panel',make('b',u.email+(u.requested?' · Requested':'')),labeled('Pro until (UTC) · blank resets to Free',date),
   btn('Update',async()=>{await admin({user:u.id,until:date.value});boot=await call('boot')},'primary'));
 });
 modal('Subscriptions',...cards);
}
start().catch(error);
