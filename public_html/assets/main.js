'use strict';
const fallbackProjects = [
  {title:'Quali-Bispo',category:'sistemas',description:'Sistema de gestão com módulos de atendimentos, serviços e rotinas operacionais.',technologies:'Aplicação web, Banco de dados',code_url:'https://github.com/MiguelAlmeidaJ/Quali-Bispo',live_url:'',image_url:'',status:'Projeto em desenvolvimento'},
  {title:'Garcia Atacadista',category:'web',description:'Desenvolvimento de um site institucional com frontend e API integrados a um banco de dados MySQL.',technologies:'Next.js, TypeScript, MySQL',code_url:'',live_url:'',image_url:'',status:'Projeto em desenvolvimento'},
  {title:'Pet Virtual',category:'desktop',description:'Protótipo de um companheiro virtual para desktop, com animações, estados autônomos e interação com a tela.',technologies:'Desktop, Interatividade',code_url:'',live_url:'',image_url:'',status:'Protótipo'}
];
const labels = {web:'Aplicação web',sistemas:'Sistema de gestão',desktop:'Desktop'};
let projects = fallbackProjects;
let currentFilter = 'todos';
let csrf = '';
const grid = document.querySelector('#project-grid');
const projectCount = document.querySelector('#project-count');
const form = document.querySelector('#contact-form');
const status = document.querySelector('#form-status');
const element = (tag,cls,content) => {
  const el = document.createElement(tag);
  if(cls) el.className = cls;
  if(content !== undefined) el.textContent = content;
  return el;
};
function safeExternalURL(value) {
  if(!value) return null;
  try {
    const url=new URL(value);
    return ['https:','http:'].includes(url.protocol) ? url.href : null;
  } catch { return null; }
}
function externalLink(label,url) {
  const parsed=safeExternalURL(url);
  if(!parsed) return null;
  const a=element('a','',label+' ↗');
  a.href=parsed;a.target='_blank';a.rel='noopener noreferrer';
  return a;
}
function renderProjects(){
  const shown=projects.filter(p=>currentFilter==='todos'||p.category===currentFilter);
  grid.replaceChildren();
  if(projectCount) projectCount.textContent=shown.length+' '+(shown.length===1?'projeto':'projetos');
  if(!shown.length){grid.append(element('p','empty-grid','Nenhum projeto publicado nesta categoria.'));return;}
  for(const p of shown){
    const category=Object.hasOwn(labels,p.category)?p.category:'web';
    const card=element('article','project-card');
    const image=safeExternalURL(p.image_url);
    if(image){
      const media=element('div','project-media');
      const img=element('img');
      img.alt='Imagem do projeto '+p.title;
      img.loading='lazy';
      img.decoding='async';
      img.addEventListener('error',()=>media.remove(),{once:true});
      img.src=image;
      media.append(img);
      card.append(media);
    }
    const body=element('div','project-body');
    const top=element('div','project-top');
    top.append(element('span','project-category',labels[category]));
    if(p.status)top.append(element('span','project-note',p.status));
    body.append(top,element('h3','',p.title),element('p','',p.description));
    const technologies=(p.technologies||'').split(',').map(x=>x.trim()).filter(Boolean);
    if(technologies.length){
      const list=element('ul','tag-list');
      for(const technology of technologies)list.append(element('li','',technology));
      body.append(list);
    }
    const links=element('div','project-links');
    const live=externalLink('Ver projeto',p.live_url);
    const code=externalLink('Ver código',p.code_url);
    if(live)links.append(live);
    if(code)links.append(code);
    if(links.childElementCount)body.append(links);
    card.append(body);
    grid.append(card);
  }
}
function notify(message,isError=false){status.textContent=message;status.classList.toggle('error',isError);}
async function initialize(){
  try {
    const response=await fetch('api/index.php?action=init',{headers:{Accept:'application/json'},credentials:'same-origin'});
    if(!response.ok)throw new Error();
    const data=await response.json();
    if(data.ok!==true||!Array.isArray(data.projects)||typeof data.csrf!=='string')throw new Error();
    projects=data.projects;csrf=data.csrf;renderProjects();
    if(status.dataset.unavailable==='true'){notify('');delete status.dataset.unavailable;}
    return true;
  } catch {return false;}
}
renderProjects();
initialize();
document.querySelectorAll('.filter').forEach(btn=>btn.addEventListener('click',()=>{
  currentFilter=btn.dataset.filter;
  document.querySelectorAll('.filter').forEach(other=>{other.classList.toggle('active',other===btn);other.setAttribute('aria-pressed',String(other===btn));});
  renderProjects();
}));
const menuButton=document.querySelector('.menu-toggle');
const menu=document.querySelector('#nav-menu');
function closeMenu(){menu.classList.remove('open');menuButton.setAttribute('aria-expanded','false');menuButton.querySelector('.sr-only').textContent='Abrir menu';}
menuButton.addEventListener('click',()=>{
  const open=menu.classList.toggle('open');menuButton.setAttribute('aria-expanded',String(open));menuButton.querySelector('.sr-only').textContent=open?'Fechar menu':'Abrir menu';
});
menu.querySelectorAll('a').forEach(a=>a.addEventListener('click',closeMenu));
document.addEventListener('keydown',e=>{
  if(e.key==='Escape'&&menu.classList.contains('open')){
    closeMenu();
    menuButton.focus();
  }
});
document.addEventListener('click',e=>{
  if(menu.classList.contains('open')&&!menu.contains(e.target)&&!menuButton.contains(e.target))closeMenu();
});
const desktopMedia=window.matchMedia('(min-width: 851px)');
desktopMedia.addEventListener('change',e=>{if(e.matches)closeMenu();});
document.querySelector('#year').textContent=String(new Date().getFullYear());
form.addEventListener('submit',async e=>{
  e.preventDefault();
  if(!form.reportValidity())return;
  const submit=form.querySelector('button[type=submit]');
  submit.disabled=true;notify('Enviando...');
  try{
    if(!csrf&&!(await initialize())){status.dataset.unavailable='true';notify('O formulário está temporariamente indisponível. Fale comigo pelo LinkedIn.',true);return;}
    const data=Object.fromEntries(new FormData(form));data.csrf=csrf;
    const res=await fetch('api/index.php?action=contact',{method:'POST',headers:{'Content-Type':'application/json',Accept:'application/json'},credentials:'same-origin',body:JSON.stringify(data)});
    const result=await res.json();
    if(!res.ok||result.ok!==true){
      if(res.status===403)csrf='';
      notify(result.message||'Não foi possível enviar. Tente novamente.',true);return;
    }
    form.reset();notify(result.message||'Mensagem enviada! Obrigado pelo contato.');
  }catch{notify('Não foi possível enviar. Tente novamente ou fale comigo pelo LinkedIn.',true);}
  finally{submit.disabled=false;}
});
