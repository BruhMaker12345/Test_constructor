<?php
// Страница участника: без регистрации, всё остальное делает api.php
$pid = preg_replace('/[^a-f0-9]/', '', $_GET['id'] ?? '');
?><!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Тест / опрос</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>
<body class="bg-light"><div class="container py-4" style="max-width:760px"><div class="card" id="app"><div class="card-body">Загрузка…</div></div></div>
<script>
const PID=<?= json_encode($pid) ?>, KEY='tok_'+PID, app=document.getElementById('app');
let info, tok=localStorage.getItem(KEY), timer;
const esc=s=>String(s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const fmt=s=>Math.floor(s/60)+':'+String(s%60).padStart(2,'0');
const show=h=>{app.innerHTML='<div class="card-body">'+h+'</div>';};
async function api(a,p={},body=null){
  const r=await fetch('api.php?a='+a+'&'+new URLSearchParams(p),body?{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(body)}:{});
  let d; try{d=await r.json();}catch(e){d={error:'Ошибка сервера'};} d._s=r.status; return d;
}
async function init(){
  info=await api('info',{id:PID});
  if(info.error) return show('<h4>'+esc(info.error)+'</h4>');
  if(tok){ const s=await api('state',{tok}); if(s._s===404){localStorage.removeItem(KEY);tok=null;} else return render(s); }
  if(info.status!=='published') return show('<h4>'+esc(info.title)+'</h4><p class="text-danger">Приём ответов закрыт.</p>');
  const t=info.type==='test';
  show('<h3>'+esc(info.title)+'</h3><p>'+(t?'Тест. Вопросов: '+info.n+', максимум баллов: '+info.max+'.'+(info.duration?' Время: '+fmt(info.duration)+'.':''):'Опрос. Вопросов: '+info.n+'.')+'</p><button class="btn btn-primary" id="go">'+(t?'Начать тест':'Пройти опрос')+'</button>');
  document.getElementById('go').onclick=async()=>{
    const r=await api('start',{id:PID,tok:tok||''});
    if(r.error) return show('<p class="text-danger">'+esc(r.error)+'</p>');
    tok=r.token; localStorage.setItem(KEY,tok); render(await api('state',{tok}));
  };
}
function render(s){
  clearInterval(timer);
  if(s.state==='done') return show(s.type==='test'?'<h3>Тест завершён</h3><p class="fs-4">Ваш результат: <b>'+s.score+' из '+s.max+'</b></p>':'<h3>Спасибо!</h3><p>Ваш ответ отправлен.</p>');
  if(s.state==='expired') return show('<h3 class="text-danger">Время вышло</h3><p>Ответ по этой попытке не принимается.</p>');
  if(s.state==='closed') return show('<h3>Приём ответов закрыт</h3>');
  if(s.state==='run') return quiz(s);
  show('<p class="text-danger">'+esc(s.error||'Ошибка')+'</p>');
}
function quiz(s){
  const qs=s.questions, A={}, T=info.type==='test';
  let h='<h3>'+esc(info.title)+'</h3>'+(s.timed?'<div class="alert alert-warning" id="tm"></div>':'');
  qs.forEach((q,i)=>{
    h+='<div class="mb-4" data-q="'+q.id+'"><h6>'+(i+1)+'. '+esc(q.text)+(T?' <span class="badge bg-secondary">'+q.max_score+' б.</span>':'')+'</h6>';
    if(q.kind==='single') q.options.forEach(o=>h+='<div class="form-check"><label class="form-check-label"><input class="form-check-input" type="radio" name="q'+q.id+'" value="'+o.id+'"> '+esc(o.text)+'</label></div>');
    if(q.kind==='order'){A[q.id]=q.items.slice(); h+='<div class="small text-muted">Расставьте в правильном порядке кнопками ↑ ↓</div><ol class="list-group list-group-numbered" id="o'+q.id+'"></ol>';}
    if(q.kind==='match') q.left.forEach(l=>h+='<div class="row mb-1"><div class="col-6">'+esc(l.text)+'</div><div class="col-6"><select class="form-select form-select-sm" data-l="'+l.id+'"><option value="">—</option>'+q.right.map(r=>'<option>'+esc(r)+'</option>').join('')+'</select></div></div>');
    h+='</div>';
  });
  h+='<button class="btn btn-success" id="sb">Отправить</button><div id="msg" class="mt-2 text-danger"></div>';
  show(h);
  const ro=id=>{const ol=document.getElementById('o'+id); ol.innerHTML='';
    A[id].forEach((t,i)=>{const li=document.createElement('li'); li.className='list-group-item d-flex align-items-center'; li.innerHTML='<span class="ms-2 me-auto">'+esc(t)+'</span>';
      [['↑',-1],['↓',1]].forEach(([l,d])=>{const b=document.createElement('button'); b.type='button'; b.className='btn btn-sm btn-outline-secondary ms-1'; b.textContent=l;
        b.onclick=()=>{const j=i+d; if(j<0||j>=A[id].length) return; [A[id][i],A[id][j]]=[A[id][j],A[id][i]]; ro(id);}; li.appendChild(b);});
      ol.appendChild(li);});};
  qs.filter(q=>q.kind==='order').forEach(q=>ro(q.id));
  if(s.timed){const end=Date.now()+(s.ends_at-s.now)*1000, tm=document.getElementById('tm');
    const tick=()=>{const left=Math.round((end-Date.now())/1000); if(left<=0){render({state:'expired'});return;} tm.textContent='Осталось: '+fmt(left);};
    tick(); timer=setInterval(tick,500);}
  document.getElementById('sb').onclick=async()=>{
    const ans={};
    qs.forEach(q=>{
      if(q.kind==='single'){const c=document.querySelector('input[name=q'+q.id+']:checked'); if(c) ans[q.id]=+c.value;}
      if(q.kind==='order') ans[q.id]=A[q.id];
      if(q.kind==='match'){const m={}; document.querySelectorAll('[data-q="'+q.id+'"] select').forEach(x=>{if(x.value) m[x.dataset.l]=x.value;}); ans[q.id]=m;}
    });
    const sb=document.getElementById('sb'); sb.disabled=true;
    const r=await api('submit',{},{token:tok,answers:ans});
    if(r.ok) return render({state:'done',type:r.type,score:r.score,max:r.max});
    if(r._s===410) return render({state:'expired'});
    if(r._s===403) return render({state:'closed'});
    if(r._s===409) return render(await api('state',{tok}));
    sb.disabled=false; document.getElementById('msg').textContent=r.error||'Ошибка отправки';
  };
}
init();
</script></body></html>
