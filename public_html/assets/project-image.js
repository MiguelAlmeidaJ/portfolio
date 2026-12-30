'use strict';
(() => {
  const section=document.querySelector('[data-project-image]');
  if(!section)return;
  const radios=[...section.querySelectorAll('input[name="image_mode"]')];
  const upload=section.querySelector('[data-image-upload]');
  const link=section.querySelector('[data-image-link]');
  const file=upload.querySelector('input[type=file]');
  const url=link.querySelector('input[type=url]');
  const preview=section.querySelector('[data-image-preview]');
  const image=preview.querySelector('[data-preview-image]');
  const placeholder=preview.querySelector('[data-preview-placeholder]');
  const feedback=section.querySelector('[data-image-feedback]');
  const current=preview.dataset.currentUpload||'';
  let objectUrl='',timer;
  function mode(){return radios.find(r=>r.checked)?.value||'none';}
  function hide(message=''){
    image.hidden=true;image.removeAttribute('src');placeholder.hidden=false;feedback.textContent=message;
  }
  function show(src){
    if(!src){hide();return;}
    feedback.textContent='';image.hidden=false;placeholder.hidden=true;image.src=src;
  }
  function safeURL(value){
    try {const u=new URL(value);return ['https:','http:'].includes(u.protocol)?u.href:'';}catch{return '';}
  }
  image.addEventListener('error',()=>hide('Não foi possível carregar a imagem. Confira o arquivo ou o endereço direto.'));
  function render(){
    clearTimeout(timer);
    const selected=mode();
    upload.hidden=selected!=='upload';link.hidden=selected!=='link';
    file.disabled=selected!=='upload';url.disabled=selected!=='link';
    url.required=selected==='link';
    file.required=selected==='upload'&&!current;
    if(objectUrl){URL.revokeObjectURL(objectUrl);objectUrl='';}
    if(selected==='upload'){
      const f=file.files?.[0];
      if(f){
        if(f.size>5*1024*1024){file.value='';hide('A imagem deve ter até 5 MB.');return;}
        objectUrl=URL.createObjectURL(f);show(objectUrl);
      }else show(current);
    }else if(selected==='link'){
      const src=safeURL(url.value.trim());
      if(src)show(src);else hide(url.value.trim()?'Informe uma URL HTTP ou HTTPS válida.':'');
    }else hide();
  }
  radios.forEach(r=>r.addEventListener('change',render));
  file.addEventListener('change',render);
  url.addEventListener('input',()=>{clearTimeout(timer);timer=setTimeout(render,500);});
  window.addEventListener('pagehide',()=>{if(objectUrl)URL.revokeObjectURL(objectUrl);});
  render();
})();
