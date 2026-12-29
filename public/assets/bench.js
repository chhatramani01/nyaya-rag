'use strict';
const root=document.querySelector('#questions'),input=document.querySelector('#query'),language=document.querySelector('#language'),result=document.querySelector('#result');
const list=Array.from(root.querySelectorAll('details[data-case]'));
function applyFilters(){
 let visible=0;
 for(const item of list){
  const ok=(!language.value||item.dataset.lang===language.value)&&(!result.value||item.dataset.status===result.value)
   &&item.textContent.toLocaleLowerCase().includes(input.value.trim().toLocaleLowerCase());
  item.hidden=!ok;
  if(ok)visible++;
 }
 document.querySelector('#count').textContent=visible+' of '+list.length+' questions';
}
for(const el of [input,language,result])el.addEventListener('input',applyFilters);
document.querySelector('#clear').onclick=()=>{for(const el of [input,language,result])el.value='';applyFilters();input.focus()};
document.querySelector('#expand').onclick=e=>{
 const open=e.target.getAttribute('aria-pressed')!=='true';
 list.filter(el=>!el.hidden).forEach(el=>el.open=open);
 e.target.setAttribute('aria-pressed',String(open));e.target.textContent=open?'Collapse all':'Expand visible';
};
applyFilters();
