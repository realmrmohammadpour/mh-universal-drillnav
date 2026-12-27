/* MH Navigation Studio 1.4.0 - admin only, no frontend dependency. */
(() => {
  'use strict';
  const root = document.getElementById('mhdn-studio');
  const cfg = window.MHDNStudio;
  if (!root || !cfg) return;
  const $ = (s, scope = root) => scope.querySelector(s);
  const $$ = (s, scope = root) => Array.from(scope.querySelectorAll(s));
  const form = $('#mhdn-settings-form'), frame = $('#mhdn-preview');
  const labels = cfg.labels, state = $('#mhdn-save-state'), status = $('#mhdn-preview-status');
  const controls = $$('[name^="mhdn_settings["]', form);
  const keyOf = el => el.name.slice(14, -1);
  const field = key => controls.find(el => keyOf(el) === key && el.type !== 'radio');
  const tabs = $$('[data-tab]'), panels = $$('[data-panel]');
  const defaults = cfg.defaults;
  const presets = {
    card: {row_radius:14,row_height:57,row_gap:8,row_padding:13,font_size:14,font_weight:750,header_height:90,icon_size:16,thumbnail_size:42,show_root_heading:1,show_panel_count:1},
    minimal: {row_radius:0,row_height:50,row_gap:0,row_padding:12,font_size:15,font_weight:600,header_height:68,icon_size:16,thumbnail_size:40,show_root_heading:0,show_panel_count:0},
    compact: {row_radius:6,row_height:44,row_gap:4,row_padding:10,font_size:13,font_weight:600,header_height:68,icon_size:14,thumbnail_size:32,show_root_heading:0,show_panel_count:0},
    catalog: {row_radius:12,row_height:76,row_gap:10,row_padding:12,font_size:15,font_weight:700,header_height:90,icon_size:18,thumbnail_size:56,show_root_heading:1,show_panel_count:1,show_category_image:1}
  };
  function snapshot() {
    const out = {};
    for (const el of controls) {
      const key = keyOf(el);
      if (el.type === 'radio') { if (el.checked) out[key] = el.value; }
      else if (el.type === 'checkbox') out[key] = el.checked ? 1 : 0;
      else if (el.type === 'number') out[key] = el.value === '' ? Number(defaults[key]) : Number(el.value);
      else out[key] = el.value;
    }
    return out;
  }
  const initial = JSON.stringify(snapshot());
  let submitting = false, timer = 0, request = null, revision = 0;
  function activate(tab, focus = false) {
    for (const button of tabs) {
      const selected = button.dataset.tab === tab;
      button.setAttribute('aria-selected', String(selected));
      button.tabIndex = selected ? 0 : -1;
      if (selected && focus) button.focus();
    }
    panels.forEach(panel => { panel.hidden = panel.dataset.panel !== tab; });
  }
  $('.mhdn-tabs').setAttribute('role','tablist');
  tabs.forEach(button => {
    button.id = `mhdn-nav-${button.dataset.tab}`;
    button.setAttribute('role','tab');
    button.addEventListener('click', () => activate(button.dataset.tab));
    button.addEventListener('keydown', event => {
      let next = tabs.indexOf(button);
      const dir = getComputedStyle(root).direction === 'rtl' ? -1 : 1;
      if (event.key === 'ArrowRight') next += dir;
      else if (event.key === 'ArrowLeft') next -= dir;
      else if (event.key === 'Home') next = 0;
      else if (event.key === 'End') next = tabs.length - 1;
      else return;
      event.preventDefault(); activate(tabs[(next + tabs.length) % tabs.length].dataset.tab,true);
    });
  });
  panels.forEach(panel => { panel.setAttribute('role','tabpanel'); panel.setAttribute('aria-labelledby',`mhdn-nav-${panel.dataset.panel}`); });
  activate('setup');
  const hex = value => /^#[\da-f]{6}$/i.test(value) ? value : (/^#[\da-f]{3}$/i.test(value) ? '#' + value.slice(1).split('').map(c => c+c).join('') : null);
  function luminance(value) {
    const c = hex(value); if (!c) return null;
    return [1,3,5].map((i,j) => { const n = parseInt(c.slice(i,i+2),16)/255; return (n <= .04045 ? n/12.92 : ((n+.055)/1.055)**2.4)*[.2126,.7152,.0722][j]; }).reduce((a,b)=>a+b,0);
  }
  function ratio(a,b) { const x=luminance(a), y=luminance(b); return x===null||y===null?null:(Math.max(x,y)+.05)/(Math.min(x,y)+.05); }
  function updateUI() {
    const values = snapshot();
    state.textContent = JSON.stringify(values) === initial ? labels.saved : labels.dirty;
    state.classList.toggle('is-dirty',JSON.stringify(values)!==initial);
    $('[data-floating-fields]').hidden = values.trigger_mode === 'manual';
    for (const picker of $$('[data-color]')) { const c = hex(values[picker.dataset.color] || ''); if(c) picker.value=c; }
    const a = ratio(values.text_color,values.background_color), b = ratio(values.text_color,values.surface_color);
    const msg = $('#mhdn-contrast');
    if (a!==null&&b!==null) {
      const low = Math.min(a,b)<4.5;
      msg.textContent = `Contrast: ${a.toFixed(2)}:1 / ${b.toFixed(2)}:1 · ` + (cfg.rtl ? (low?'رنگ متن در خروجی برای خوانایی اصلاح می‌شود.':'تضاد متن و سطوح مناسب است.') : (low?'Rendered text is adjusted for readability.':'Text/surface contrast is sufficient.'));
      msg.classList.toggle('is-warning',low);
    } else msg.textContent='';
  }
  function assign(values) {
    for (const el of controls) {
      const key=keyOf(el); if(!Object.prototype.hasOwnProperty.call(values,key))continue;
      const value=values[key];
      if(el.type==='radio') el.checked=String(value)===el.value;
      else if(el.type==='checkbox')el.checked=value===true||value===1||value==='1';
      else el.value=String(value);
    }
    updateUI();
  }
  // Import accepts only known fields and schema version, never changes menu IDs.
  function importValues(data) {
    if (!data || data.schema !== 'mhdn-settings' || data.schemaVersion !== 1 || !data.settings || Array.isArray(data.settings) || typeof data.settings !== 'object') throw new Error('schema');
    const clean = {};
    let recognized=0;
    for (const el of controls) {
      const key=keyOf(el);
      if (key==='source'||key==='_studio'||!Object.prototype.hasOwnProperty.call(data.settings,key))continue;
      const v=data.settings[key];
      if (el.type==='radio') { if(controls.some(r=>keyOf(r)===key&&r.value===v))clean[key]=v;else throw new Error(key); }
      else if(el.type==='checkbox') { if(![0,1,true,false,'0','1'].includes(v))throw new Error(key);clean[key]=v; }
      else if(el.type==='number') { if((typeof v!=='number'&&typeof v!=='string')||String(v).trim()===''||!Number.isFinite(Number(v)))throw new Error(key);clean[key]=Math.max(Number(el.min),Math.min(Number(el.max),Math.round(Number(v)))); }
      else if(el.tagName==='SELECT') { if(!Array.from(el.options).some(o=>o.value===v))throw new Error(key);clean[key]=v; }
      else if(el.classList.contains('mhdn-hex')) { if(typeof v!=='string'||(!hex(v)&&!(key==='arrow_color'&&v==='')))throw new Error(key);clean[key]=v; }
      else { if(typeof v!=='string'||v.length>1000)throw new Error(key);clean[key]=v.slice(0,key==='nav_title'?100:80); }
      recognized++;
    }
    if(!recognized)throw new Error('empty');
    return clean;
  }
  function schedule() {
    clearTimeout(timer); revision++;
    if(request)request.abort();
    status.textContent=labels.loading;
    if (!$('#mhdn-auto-preview').checked) { status.textContent=labels.paused;return; }
    timer=setTimeout(refresh,650);
  }
  form.addEventListener('input',event=>{
    const el=event.target;
    if(el.matches('[data-color]')) { const target=field(el.dataset.color); if(target)target.value=el.value; }
    // Radio presets are applied on change to avoid racing keyboard selection.
    if(el.type==='radio')return;
    if(!el.name?.startsWith('mhdn_settings[')&&!el.matches('[data-color]'))return;
    updateUI(); schedule();
  });
  form.addEventListener('change',event=>{
    const el=event.target;
    if(el.name==='mhdn_settings[design_preset]' && presets[el.value])assign(presets[el.value]);
    else if(!el.name?.startsWith('mhdn_settings[')&&!el.matches('[data-color]'))return;
    updateUI(); schedule();
  });
  form.addEventListener('invalid',event=>{
    const panel=event.target.closest('[data-panel]');if(panel)activate(panel.dataset.panel);
  },true);
  form.addEventListener('submit',()=>{submitting=true;});
  window.addEventListener('beforeunload',event=>{if(!submitting&&JSON.stringify(snapshot())!==initial){event.preventDefault();event.returnValue='';}});
  for(const button of $$('[data-copy]')) button.addEventListener('click',async()=>{
    const old=button.textContent;
    try { await navigator.clipboard.writeText(button.dataset.copy); button.textContent=labels.copied; }
    catch { const code=button.previousElementSibling;const range=document.createRange();range.selectNodeContents(code);const selection=window.getSelection();selection.removeAllRanges();selection.addRange(range);button.textContent=labels.copyError; }
    setTimeout(()=>button.textContent=old,1800);
  });
  $('#mhdn-export').addEventListener('click',()=>{
    const settings=snapshot();delete settings._studio;
    const blob=new Blob([JSON.stringify({schema:'mhdn-settings',schemaVersion:1,pluginVersion:cfg.version,settings},null,2)],{type:'application/json'});
    const url=URL.createObjectURL(blob), a=document.createElement('a');a.href=url;a.download='mh-drillnav-settings.json';document.body.append(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(url),1000);
  });
  $('#mhdn-import').addEventListener('change',async event=>{
    const file=event.target.files[0]; if(!file)return;
    try {if(file.size>65536)throw new Error('size');const clean=importValues(JSON.parse(await file.text()));assign(clean);$('#mhdn-tool-status').textContent=labels.imported;schedule();}
    catch {$('#mhdn-tool-status').textContent=labels.invalid;}
    finally {event.target.value='';}
  });
  $('#mhdn-reset').addEventListener('click',()=>{if(window.confirm(labels.reset)){const values={...defaults};delete values.source;assign(values);schedule();}});
  // Preview uses actual renderer markup in a script-disabled iframe. Strip active
  // content and navigation before serialization; no HTML is inserted in wp-admin.
  function passiveMarkup(html) {
    const t=document.createElement('template');t.innerHTML=html;
    const allowed=new Set(['div','aside','section','span','button','a','ul','li','h2','img','svg','path','template','strong','em','b','i','small','br','p','picture','source','title','g','circle','rect','line','polyline','polygon']);
    function clean(container) {
      for(const node of Array.from(container.children)) {
        const tag=node.localName.toLowerCase();
        if(!allowed.has(tag)){node.remove();continue;}
        for(const attr of Array.from(node.attributes)) {
          const name=attr.name.toLowerCase();
          if(name==='href'||name==='xlink:href'||name==='target'||name==='action'||name==='formaction'||name==='srcdoc'||name==='style'||name.startsWith('on'))node.removeAttribute(attr.name);
          else if((name==='src'||name==='srcset') && !['img','source'].includes(tag))node.removeAttribute(attr.name);
          else if(name==='src'&&!/^(https?:\/\/|\/[^/]|data:image\/(png|jpeg|webp|gif);base64,)/i.test(attr.value))node.removeAttribute(attr.name);
        }
        if(tag==='template')clean(node.content);else clean(node);
      }
    }
    clean(t.content);return t.innerHTML;
  }
  function switchView(tree) {$('.mhdn-phone').hidden=tree;$('#mhdn-tree').hidden=!tree;$('#mhdn-phone-view').setAttribute('aria-pressed',String(!tree));$('#mhdn-tree-view').setAttribute('aria-pressed',String(tree));}
  $('#mhdn-phone-view').addEventListener('click',()=>switchView(false));$('#mhdn-tree-view').addEventListener('click',()=>switchView(true));
  function buildTree(doc) {
    const target=$('#mhdn-tree');target.replaceChildren();
    const all=new Map(Array.from(doc.querySelectorAll('[data-panel-id]')).map(p=>[p.dataset.panelId,p]));
    const getRows=id=>{const p=all.get(id);const c=p?.querySelector('template[data-mhdn-panel-content]')?.content||p;return c?Array.from(c.querySelectorAll('.mhdn-list > .mhdn-item')):[];};
    const stack=getRows('root').reverse().map(row=>({row,depth:0}));const seen=new Set();let count=0;
    while(stack.length&&count<500){const {row,depth}=stack.pop();const item=row.querySelector('.mhdn-row');if(!item)continue;const line=document.createElement('div');line.className='mhdn-tree-row';line.style.paddingInlineStart=`${Math.min(depth,12)*12+10}px`;line.textContent=(item.hasAttribute('data-mhdn-open-panel')?'▸ ':'– ')+(item.querySelector('.mhdn-row__title')?.textContent||'').trim();target.append(line);count++;const id=item.getAttribute('data-mhdn-open-panel');if(id&&!seen.has(id)){seen.add(id);for(const child of getRows(id).reverse())stack.push({row:child,depth:depth+1});}}
    if(stack.length){const p=document.createElement('p');p.textContent=labels.limited;target.append(p);}
  }
  let activePanel='root', lastSource='';
  function renderPreview(data, token) {
    const html=passiveMarkup(data.html || '');
    const attr=s=>String(s).replace(/&/g,'&amp;').replace(/"/g,'&quot;').replace(/</g,'&lt;');
    const font=getComputedStyle(root).fontFamily.replace(/[<>{};]/g,'');
    const extra='html,body{margin:0;height:100%;overflow:hidden;background:#e5e7eb}body{font-family:'+font+'}.mhdn-root{visibility:visible!important;pointer-events:auto!important;position:absolute!important}.mhdn-root .mhdn-drawer{height:100%!important;transform:none!important;box-shadow:0 0 12px #0002!important}.mhdn-root .mhdn-panel,.mhdn-root .mhdn-drawer{transition:none!important}.mhdn-root .mhdn-overlay{opacity:1!important}.mhdn-root a:not([href]){cursor:default!important}';
    frame.onload=()=>{
      if(token!==revision)return;
      try {
        const doc=frame.contentDocument, nav=doc.querySelector('.mhdn-root');
        buildTree(doc);
        if(!nav){status.textContent=labels.empty;return;}
        nav.dataset.state='open';nav.removeAttribute('inert');nav.setAttribute('aria-hidden','false');
        const panelMap=new Map(Array.from(doc.querySelectorAll('[data-panel-id]')).map(p=>[p.dataset.panelId,p]));
        function go(id,focus=false){const p=panelMap.get(id)||panelMap.get('root');if(!p)return;const template=p.querySelector('template[data-mhdn-panel-content]');if(template)template.replaceWith(template.content.cloneNode(true));for(const panel of panelMap.values()){const on=panel===p;panel.classList.toggle('is-active',on);panel.classList.remove('is-previous');panel.toggleAttribute('inert',!on);panel.setAttribute('aria-hidden',String(!on));}activePanel=p.dataset.panelId;if(focus)p.querySelector('button')?.focus();}
        go(activePanel);
        doc.addEventListener('click',e=>{const target=e.target.closest('button,a');if(!target)return;e.preventDefault();if(target.hasAttribute('data-mhdn-open-panel'))go(target.dataset.mhdnOpenPanel,true);else if(target.hasAttribute('data-mhdn-back'))go(target.closest('[data-panel-id]').dataset.parentPanel||'root',true);else if(target.hasAttribute('data-mhdn-close'))go('root');});
        status.textContent=`${labels.ready} · ${nav.dataset.itemCount} ${labels.items}`+(data.truncated?` · ${labels.truncated}`:'');
      } catch {status.textContent=labels.error;}
    };
    frame.srcdoc=`<!doctype html><html dir="${cfg.rtl?'rtl':'ltr'}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta http-equiv="Content-Security-Policy" content="default-src 'none'; style-src 'unsafe-inline' https: http:; img-src https: http: data:; base-uri 'none'; form-action 'none'"><link rel="stylesheet" href="${attr(cfg.css)}"><style>${data.css||''}${extra}</style></head><body>${html}</body></html>`;
  }
  async function refresh() {
    clearTimeout(timer); const token=++revision;
    if(request)request.abort(); request=new AbortController();
    status.textContent=labels.loading;
    const settings=snapshot();
    if (settings.source!==lastSource) {activePanel='root';lastSource=settings.source;}
    const body=new URLSearchParams({action:'mhdn_design_preview',nonce:cfg.nonce,settings:JSON.stringify(settings)});
    try {
      const response=await fetch(cfg.ajax,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8'},body,signal:request.signal});
      if(!response.ok)throw new Error('HTTP');const result=await response.json();
      if(token!==revision)return;
      if(!result.success||!result.data)throw new Error('response');renderPreview(result.data,token);
    } catch(error) {if(error.name!=='AbortError'&&token===revision)status.textContent=labels.error;}
  }
  $('#mhdn-refresh').addEventListener('click',refresh);
  $('#mhdn-auto-preview').addEventListener('change',()=>{if($('#mhdn-auto-preview').checked)refresh();else{clearTimeout(timer);revision++;if(request)request.abort();status.textContent=labels.paused;}});
  updateUI();refresh();
})();
