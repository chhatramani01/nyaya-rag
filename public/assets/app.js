'use strict';
const $=id=>document.getElementById(id);
const cats=['','constitution','act','rules','ordinance','directive','procedure','records'];
function prefersEnglish(){
 try{return localStorage.getItem('language')==='en'}
 catch{return new URLSearchParams(location.search).get('lang')==='en'}
}
let en=prefersEnglish(),info,laws,answer;
const tr=(ne,english)=>en?english:ne;
const labels={
 privacyLabel:['गोपनीयता','Privacy'],saved:['सुरक्षित','Saved'],storage:['यस ब्राउजरमा मात्र','Only on this browser'],quick:['लोकप्रिय कानून','Frequently used laws'],viewAll:['सबै हेर्नुहोस् →','Browse all →'],evaluation:['परीक्षण प्रतिवेदन ↗','Evaluation report ↗'],
 workspace:['कार्यकक्ष ↗','Workspace ↗'],
 research:['अनुसन्धान','Research'],library:['कानून सङ्ग्रह','Law library'],kicker:['नेपाल  ·  कानूनी अनुसन्धान','Nepal  /  Legal research'],
 title:['नेपालका कानून खोज्नुहोस्','Explore Nepal’s laws'],
 sub:['नेपाली वा अङ्ग्रेजीमा सोध्नुहोस् र मूल दफा पढ्नुहोस्।','Search the Constitution, acts and rules in Nepali or English.'],
 go:['खोज्नुहोस्','Search'],ai:['एआई प्रयोग','Use AI'],examples:['उदाहरण प्रश्नहरू','Suggested questions'],
 notice:['अनुसन्धानका लागि मात्र। कानूनी सल्लाह होइन।','For research only. This is not legal advice.']
};
const categories=()=>en?['All sources','Constitution','Acts','Rules','Ordinances','Directives','Procedures','Records']:['सबै स्रोत','संविधान','ऐन','नियम','अध्यादेश','निर्देशिका','कार्यविधि','अभिलेख'];
const cat=v=>categories()[cats.indexOf(v)];
const formatter=n=>new Intl.NumberFormat(en?'en':'ne').format(n);
function el(tag,text,cls){
 const item=document.createElement(tag);
 if(text!=null)item.textContent=text;
 if(cls)item.className=cls;
 return item;
}
function button(text,action,cls){
 const b=el('button',text,cls);b.type='button';b.onclick=action;return b;
}
function link(text,url){
 const a=el('a',text);a.href=url;a.target='_blank';a.rel='noopener noreferrer';return a;
}
function fail(error){
 $('error').textContent=error.message==='429'?tr('सीमा पुग्यो। केही समयपछि प्रयास गर्नुहोस्।','Rate limit reached. Please try again later.'):
 tr('सेवा उपलब्ध छैन। जडान र सर्भर सेटिङ जाँच्नुहोस्।','Service unavailable. Check your connection and server setup.');
}
async function api(data){
 $('error').textContent='';
 const r=await fetch('api.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(data),signal:AbortSignal.timeout(data.online?((info?.timeout||22)+10)*1000:32000)});
 if(!r.ok)throw new Error(String(r.status));
 return r.json();
}
function num(r){
 if(r.kind==='schedule')return tr('अनुसूची ','Schedule ')+r.num;
 if(r.kind!=='section')return cat(r.category);
 const name=r.category==='constitution'?tr('धारा','Article'):r.category==='rules'?tr('नियम','Rule'):tr('दफा','Section');
 return name+' '+(en?r.num:r.num.replace(/\d/g,c=>'०१२३४५६७८९'[c]))+(r.inferred?' *':'');
}
function show(caption,...items){
 $('caption').textContent=caption;$('detail').replaceChildren(...items);
 if(!$('reader').open)$('reader').showModal();
 $('reader').scrollTop=0;
}
async function unit(uid){
 try{
  const r=await api({op:'unit',uid});
  const save=button('',()=>{
    const all=marks();
    if(all[uid])delete all[uid];
    else all[uid]={heading:r.heading,law:r.law};
    try{localStorage.setItem('nyaya:saved',JSON.stringify(all));update();renderSaved()}catch{save.textContent=tr('सुरक्षित भएन','Storage blocked')}
  });
  function update(){ save.textContent=marks()[uid]?tr('हटाउनुहोस्','Remove bookmark'):tr('सुरक्षित गर्नुहोस्','Save provision') }
  update();
  const copy=button(tr('उद्धरण कपी','Copy citation'),async()=>{
    const ref=r.law+' · '+num(r)+' · '+r.heading+'\n'+location.origin+location.pathname+'#unit='+encodeURIComponent(uid);
    try{await navigator.clipboard.writeText(ref);copy.textContent=tr('कपी भयो','Copied')}catch{const field=el('textarea'); field.value=ref;copy.replaceWith(field);field.select()}
  });
  const strip=el('div',null,'saveStrip'); strip.append(save,copy);
  const items=[strip,el('small',num(r)),el('h2',r.heading),el('p',r.chapter),el('article',r.body)];
  if(r.inferred)items.push(el('p',tr('* अनुमानित नम्बर। मूल पाठ जाँच्नुहोस्।','* Inferred number. Check the original.')));
  items.push(link(tr('मन्त्रालयको मूल कागजात ↗','Ministry source document ↗'),r.url),el('hr'));
  if(r.prev)items.push(button(tr('← अघिल्लो','← Previous'),()=>unit(r.prev)));
  if(r.next)items.push(button(tr('पछिल्लो →','Next →'),()=>unit(r.next)));
  show(r.law,...items);
 }catch(e){$('reader').close();fail(e)}
}
function render(){
 document.documentElement.lang=en?'en':'ne';
 document.querySelectorAll('[data-t]').forEach(e=>e.textContent=tr(...labels[e.dataset.t]));
 $('lang').textContent=tr('EN','नेपाली');
 $('question').placeholder=tr('नेपाली वा अङ्ग्रेजीमा प्रश्न लेख्नुहोस्…','Ask in English or Nepali…');
 $('question').setAttribute('aria-label',$('question').placeholder);
 $('filter').placeholder=tr('कानूनको नाम वा प्रकार खोज्नुहोस्…','Filter by Nepali title or category…');
 $('filter').setAttribute('aria-label',$('filter').placeholder);
 const current=$('category').value;
 $('category').replaceChildren(...cats.map(c=>new Option(cat(c),c)));$('category').value=current;
 $('category').setAttribute('aria-label',cat(''));
 const samples=[
 ['constitution','संविधानको धारा ३१ मा शिक्षासम्बन्धी के व्यवस्था छ?','What does Article 31 say about education?'],
 ['act','श्रम ऐनमा प्रसूति बिदाको व्यवस्था के छ?','How does the Labour Act cover maternity leave?'],
 ['rules','अध्यागमन नियमावलीमा पर्यटक भिसाको व्यवस्था के छ?','Which immigration rule covers tourist visas?']];
 $('cards').replaceChildren(...samples.map(([c,ne,english])=>{
  const b=button('',()=>{$('category').value=c;$('question').value=tr(ne,english);$('question').focus()},'card');
  const sign=document.createElementNS('http://www.w3.org/2000/svg','svg'),use=document.createElementNS(sign.namespaceURI,'use');
  use.setAttribute('href','#'+({constitution:'scale',act:'case',rules:'globe'}[c]));sign.append(use);
  const badge=el('span',null,'badge');badge.append(sign);
  const subject={constitution:tr('मौलिक हक','Fundamental rights'),act:tr('श्रम कानून','Employment'),rules:tr('अध्यागमन','Immigration')};
  const cap=el('span',null,'subject');cap.append(badge,subject[c]);b.append(cap,el('div',tr(ne,english)));
  const icon=$('submit').querySelector('svg').cloneNode(true);icon.querySelector('use').setAttribute('href','#up');b.append(icon);return b;
 }));
 if(info){
  const {docs,units}=info.snapshot;
  $('stats').textContent=formatter(docs)+tr(' कागजात · ',' documents · ')+formatter(units)+tr(' एकाइ · २० डिसेम्बर २०२६',' units · 20 Dec 2026');
  $('aibox').hidden=!info.providers.length&&info.vectors==='off';
  $('privacy').textContent=tr('प्रश्न र अंश बाह्य सेवामा जान सक्छन्। व्यक्तिगत विवरण नदिनुहोस्। ','Question and excerpts may leave this server. Omit personal details. ')+[...info.providers,...(info.vectors==='off'?[]:[info.vectors,'Pinecone'])].join(' · ');
 }
 renderSaved();
 $('shortcuts').replaceChildren(...[
    ['constitution-000','नेपालको संविधान','Constitution of Nepal'],
    ['act-312','श्रम ऐन','Labour Act'],
    ['act-033','उपभोक्ता संरक्षण ऐन','Consumer Protection Act'],
    ['act-359','सूचनाको हक सम्बन्धी ऐन','Right to Information Act']
 ].map(([doc,ne,eng])=>button(tr(ne,eng),()=>contents({doc,law:tr(ne,eng)}))));
 if(laws) list();
 if(answer) results();
}
function results(){
 const box=$('results');box.replaceChildren();
 const status={
  answered:tr('स्रोतसहितको सारांश','Cited summary'),no_sources:tr('मिल्ने स्रोत भेटिएन।','No matching sources. Try a title or article number.'),
  sources_only:tr('सम्बन्धित स्रोतहरू','Matching passages'),unverified:tr('उत्तर पुष्टि भएन। मूल अंशहरू हेर्नुहोस्।','No verifiable answer. Review the passages below.'),
  provider_unavailable:tr('एआई सेवा उपलब्ध छैन। मूल अंशहरू हेर्नुहोस्।','Generation unavailable. Review source text below.')
 };
 box.append(el('h2',answer.guard?tr('नेपालको कानूनबारे सार्वजनिक प्रश्न मात्र सोध्नुहोस् ।','Ask about public sources of Nepal law.'):answer.method==='editorial'?tr('दफाको व्याख्या','Provision note'):answer.method==='model_selected'?tr('मूल कानूनी अंश','Selected legal text'):status[answer.status]));
 const modes={exact:tr('धारा नम्बर','Direct article lookup'),lexical:tr('शब्द खोज','Keyword search'),hybrid:tr('मिश्रित खोज','Hybrid search'),vector_unavailable:tr('भेक्टर सेवा उपलब्ध छैन · शब्द खोज','Vector service unavailable · Keyword search'),no_vector_match:tr('भेक्टर नतिजा छैन · शब्द खोज','No vector matches · Keyword search')};
 box.append(el('p',[modes[answer.mode],answer.cache==='hit'?tr('सञ्चित','Cached'):answer.engine,answer.provider,answer.ms+' ms'].filter(Boolean).join(' · '),'meta'));
 if(answer.claims.length){
  const panel=el('div',null,'panel summary');
  for(const c of answer.claims){
   const p=el('p',c.text+' ');p.append(button('['+c.source+']',()=>unit(answer.sources[c.source-1].uid)));
   panel.append(p);if(c.text!==c.quote)panel.append(el('blockquote',c.quote));
  }
  panel.append(el('p',tr('उद्धरण पाठसँग मिलेको छ। अर्थ मूल स्रोतमा जाँच्नुहोस्।','Quote text matched. Verify the interpretation in the original.'),'meta'));
  box.append(panel);
 }
 answer.sources.forEach((r,i)=>{
  const card=el('section',null,'panel'),top=el('div');
  top.append(el('b','['+(i+1)+'] '+r.law),el('span',num(r),'tag'));
  const bottom=el('div');bottom.append(button(tr('पूरा पाठ पढ्नुहोस् →','Read full text →'),()=>unit(r.uid)),link(tr('मूल स्रोत ↗','Ministry file ↗'),r.url));
  card.append(top,el('h3',r.heading),el('p',(r.pos?'…':'')+r.passage+(r.total>r.pos+[...r.passage].length?'…':'')),bottom);
  box.append(card);
 });
}
$('form').onsubmit=async e=>{
 e.preventDefault();
 if($('submit').disabled)return;
 document.body.classList.add('queried');$('examples').hidden=true;$('submit').disabled=true;answer=null;
 $('results').textContent=tr('स्रोत खोज्दै…','Searching provisions…');
 try{
  answer=await api({question:$('question').value.trim(),category:$('category').value,lang:en?'en':'ne',online:$('online').checked});
  results();$('results').scrollIntoView({block:'nearest'});
 }catch(err){$('results').replaceChildren();fail(err)}
 finally{$('submit').disabled=false}
};
$('question').onkeydown=e=>{if(e.key==='Enter'&&!e.shiftKey&&!e.isComposing){e.preventDefault();$('form').requestSubmit()}};
$('online').onchange=()=>{$('privacy').hidden=!$('online').checked};
$('lang').onclick=()=>{en=!en;try{localStorage.setItem('language',en?'en':'ne')}catch{}render()};
$('close').onclick=()=>$('reader').close();
$('help').onclick=$('about').onclick=()=>show('NyayaRAG',
 el('h2',tr(...labels.notice)),
 el('p',tr('यो २० डिसेम्बर २०२६ को कानून सङ्ग्रह हो। पछिल्ला संशोधन छुट्न सक्छन्। * ले अनुमानित नम्बर जनाउँछ। आधिकारिक नेपाल राजपत्रसँग रुजु गर्नुहोस्।','Snapshot from 20 December 2026. Later amendments may be missing. * denotes an inferred number. Verify with the official Nepal Gazette.')),
 el('p',tr('शब्द खोजमा नेपाली शब्द वा धारा नम्बर प्रयोग गर्नुहोस्। एआई खोलेमा प्रश्न र अंश बाह्य प्रदायकमा जान सक्छन्।','Keyword search works best with Nepali terms or an article number. Enabling AI may send queries and passages to external providers.')),
 link('Chhatramani Yadav ↗','https://chhatramani.com.np/'));
async function contents(law){
 try{
  const data=await api({op:'contents',doc:law.doc});
  show(law.law,...data.units.map(r=>button(num(r)+' · '+r.heading,()=>unit(r.uid),'row')));
 }catch(e){fail(e)}
}
function list(){
 const term=$('filter').value.trim().toLowerCase();
 const hits=laws.filter(l=>(l.law+' '+cat(l.category)+' '+l.category).toLowerCase().includes(term));
 $('laws').replaceChildren(...hits.map(l=>{
  const b=button('',()=>contents(l),'row');b.append(el('b',l.law),el('span',cat(l.category)+' · '+formatter(l.n),'tag'));return b;
 }));
 if(!hits.length)$('laws').textContent=tr('मिल्ने कानून भेटिएन।','No matching laws.');
}
$('filter').oninput=()=>{if(laws)list()};
function marks(){
 try{
  const items=JSON.parse(localStorage.getItem('nyaya:saved')||'{}');
  return Object.fromEntries(Object.entries(items).filter(([id,v])=>id.includes(':') && typeof v?.law==='string' && typeof v?.heading==='string'));
 }catch{return {}}
}
function renderSaved(){
 const list=Object.entries(marks());
 $('savedList').replaceChildren(...list.map(([id,d])=>button(d.law+' · '+d.heading,()=>unit(id),'row')));
 if(!list.length)$('savedList').append(el('p',tr('दफा पढ्दा सुरक्षित गर्नुहोस् थिच्नुहोस्। यस ब्राउजरका अन्य प्रयोगकर्ताले पनि सूची हेर्न सक्छन्।','Open a provision and choose Save provision. Anyone using this browser can see this list.')));
}
$('viewAll').onclick=()=>$('browse').click();
$('saved').onclick=()=>{tab(false);$('home').classList.remove('active');$('saved').classList.add('active');$('research').hidden=true;$('bookmarks').hidden=false;renderSaved()};
document.addEventListener('keydown',e=>{
 if(e.key==='/'&&!$('reader').open&&!e.target.matches('input,textarea,select')){
  e.preventDefault();tab(false);$('question').focus();
 }
});
function tab(browse){
 $('bookmarks').hidden=true;$('saved').classList.remove('active');
 $('library').hidden=!browse;$('research').hidden=browse;
 $('home').classList.toggle('active',!browse);$('browse').classList.toggle('active',browse);
}
$('browse').onclick=async()=>{tab(true);try{laws??=(await api({op:'laws'})).laws;list()}catch(e){fail(e)}};
$('home').onclick=()=>{tab(false);document.body.classList.remove('queried');$('examples').hidden=false;answer=null;$('results').replaceChildren();$('question').focus()};
render();
api({op:'info'}).then(data=>{info=data;render()}).catch(fail);
if(location.hash==="#library") $("browse").click();

function deepLink(){if(location.hash.startsWith('#unit=')){try{const id=decodeURIComponent(location.hash.slice(6));if(/^[a-z]+-\d+:[^/]{1,90}$/u.test(id))unit(id)}catch{fail(new Error())}}}
window.addEventListener('hashchange',deepLink);
deepLink();
