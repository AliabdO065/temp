(() => {
 'use strict';
 const toggle=document.querySelector('.nav-toggle'),nav=document.querySelector('#navigation');
 const closeNav=()=>{nav?.classList.remove('open');toggle?.setAttribute('aria-expanded','false')};
 toggle?.addEventListener('click',()=>{const open=toggle.getAttribute('aria-expanded')!=='true';nav?.classList.toggle('open',open);toggle.setAttribute('aria-expanded',String(open))});
 nav?.querySelectorAll('a').forEach(a=>a.addEventListener('click',closeNav));
 const lang=document.querySelector('.language-select>button'),languages=document.querySelector('#languages');
 lang?.addEventListener('click',()=>{const open=lang.getAttribute('aria-expanded')!=='true';lang.setAttribute('aria-expanded',String(open));languages.hidden=!open});
 document.addEventListener('click',e=>{if(!e.target.closest('.header'))closeNav();if(!e.target.closest('.language-select')){if(languages)languages.hidden=true;lang?.setAttribute('aria-expanded','false')}});
 document.addEventListener('keydown',e=>{if(e.key==='Escape'){closeNav();if(languages)languages.hidden=true;lang?.setAttribute('aria-expanded','false');document.querySelector('.sidebar')?.classList.remove('open');document.querySelector('.sidebar-toggle')?.setAttribute('aria-expanded','false')}});
 const sideToggle=document.querySelector('.sidebar-toggle'),sidebar=document.querySelector('.sidebar');
 sideToggle?.addEventListener('click',()=>{const open=!sidebar.classList.contains('open');sidebar.classList.toggle('open',open);sideToggle.setAttribute('aria-expanded',String(open))});
 document.addEventListener('click',e=>{if(!e.target.closest('.sidebar')&&!e.target.closest('.sidebar-toggle')){sidebar?.classList.remove('open');sideToggle?.setAttribute('aria-expanded','false')}});
 document.querySelectorAll('[data-close]').forEach(b=>b.addEventListener('click',()=>b.closest('dialog').close()));
 document.querySelector('.cookie-info')?.addEventListener('click',()=>document.querySelector('.cookie-dialog').showModal());
 const normalize=s=>s.toLocaleLowerCase().normalize('NFD').replace(/[\u0300-\u036f\u064b-\u065f\u0670\u0640]/g,'').replace(/[أإآ]/g,'ا').replace(/ى/g,'ي');
 const filters=document.querySelector('[data-filters]'),cards=[...document.querySelectorAll('.filter-grid .course-card')];
 const filter=()=>{if(!filters)return;const values=new FormData(filters),words=normalize(values.get('q')||'').trim().split(/\s+/).filter(Boolean);let count=0;cards.forEach(c=>{const visible=words.every(w=>normalize(c.dataset.search).includes(w))&&['skill','type','format'].every(k=>values.get(k)==='all'||values.get(k)===c.dataset[k]);c.hidden=!visible;if(visible)count++});document.querySelector('.filter-empty').hidden=count!==0};
 filters?.addEventListener('submit',e=>{e.preventDefault();filter()});filters?.addEventListener('input',filter);filters?.addEventListener('change',filter);filter();
 document.querySelector('.reset-filter')?.addEventListener('click',()=>{filters.reset();filters.querySelector('[name=q]').value='';filters.querySelectorAll('select').forEach(s=>s.value='all');filter()});
 document.querySelector('[data-article-search]')?.addEventListener('input',e=>{const q=normalize(e.target.value);let count=0;document.querySelectorAll('.article-card').forEach(c=>{c.hidden=!normalize(c.innerText).includes(q);if(!c.hidden)count++});const empty=document.querySelector('.article-empty');if(empty)empty.hidden=count!==0});
 document.querySelectorAll('[data-table-search]').forEach(input=>input.addEventListener('input',()=>{const words=normalize(input.value).trim().split(/\s+/).filter(Boolean);document.querySelectorAll('[data-searchable]').forEach(row=>row.hidden=!words.every(w=>normalize(row.dataset.searchable).includes(w)))}));
 const showTab=key=>{document.querySelectorAll('[data-tab]').forEach(b=>b.setAttribute('aria-selected',String(b.dataset.tab===key)));document.querySelectorAll('[data-translation]').forEach(p=>p.hidden=p.dataset.translation!==key)};
 document.querySelectorAll('[data-tab]').forEach(b=>b.addEventListener('click',()=>showTab(b.dataset.tab)));
 document.addEventListener('invalid',e=>{const panel=e.target.closest('[data-translation]');if(panel)showTab(panel.dataset.translation);const detail=e.target.closest('details');if(detail)detail.open=true},true);
 let pending=null;const confirm=document.querySelector('.confirm-dialog');
 document.querySelectorAll('[data-confirm]').forEach(f=>f.addEventListener('submit',e=>{if(f.dataset.confirmed==='true')return;e.preventDefault();pending=f;confirm.showModal()}));
 document.querySelector('[data-confirm-yes]')?.addEventListener('click',()=>{if(pending){pending.dataset.confirmed='true';pending.requestSubmit()}});
 document.querySelectorAll('.print-button').forEach(b=>b.addEventListener('click',()=>window.print()));
 document.querySelectorAll('[data-copy]').forEach(b=>b.addEventListener('click',async()=>{const field=document.getElementById(b.dataset.copy);try{await navigator.clipboard.writeText(field.value);const previous=b.textContent;b.textContent=b.dataset.copied;setTimeout(()=>b.textContent=previous,1600)}catch{field.select();document.execCommand('copy')}}));
 const timezone=document.querySelector('[data-auto-timezone]');if(timezone){try{const zone=Intl.DateTimeFormat().resolvedOptions().timeZone;if([...timezone.options].some(o=>o.value===zone))timezone.value=zone}catch{}}
 let imageUrl;document.querySelector('[data-image-input]')?.addEventListener('change',e=>{const file=e.target.files[0],preview=document.querySelector('.upload-preview');if(!file||!preview)return;if(imageUrl)URL.revokeObjectURL(imageUrl);imageUrl=URL.createObjectURL(file);preview.src=imageUrl});
 document.querySelectorAll('dialog').forEach(d=>d.addEventListener('click',e=>{if(e.target!==d)return;const r=d.getBoundingClientRect();if(e.clientX<r.left||e.clientX>r.right||e.clientY<r.top||e.clientY>r.bottom)d.close()}));
})();
// Homepage hero slideshow: cross-fade every 4.5 s; still for reduced motion.
(() => {
 const slides = [...document.querySelectorAll('.hero-slide')];
 if (slides.length < 2 || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
 let i = 0;
 setInterval(() => { if (document.hidden) return; slides[i].classList.remove('is-active'); i = (i + 1) % slides.length; slides[i].classList.add('is-active'); }, 4500);
})();
