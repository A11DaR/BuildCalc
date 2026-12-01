/* BuildCalc local account demo. Passwords and decrypted estimates are never persisted. */
(()=>{
'use strict';
const prefix='buildcalc-account-v1:';
const enc=new TextEncoder(),dec=new TextDecoder();
const bytes=n=>crypto.getRandomValues(new Uint8Array(n));
const b64=v=>btoa(String.fromCharCode(...v));
const un64=s=>Uint8Array.from(atob(s),c=>c.charCodeAt(0));
function encodeLarge(v){let s='';for(let i=0;i<v.length;i+=8192)s+=String.fromCharCode(...v.subarray(i,i+8192));return btoa(s);}
async function derive(password,salt){
 const base=await crypto.subtle.importKey('raw',enc.encode(password),'PBKDF2',false,['deriveKey']);
 return crypto.subtle.deriveKey({name:'PBKDF2',salt,iterations:600000,hash:'SHA-256'},base,{name:'AES-GCM',length:256},false,['encrypt','decrypt']);
}
async function seal(key,salt,user,projects){
 const iv=bytes(12);
 const data=new Uint8Array(await crypto.subtle.encrypt({name:'AES-GCM',iv,additionalData:enc.encode(prefix+user)},key,enc.encode(JSON.stringify({version:1,projects}))));
 return JSON.stringify({version:1,salt:b64(salt),iv:b64(iv),data:encodeLarge(data)});
}
async function open(key,record,user){
 const raw=await crypto.subtle.decrypt({name:'AES-GCM',iv:un64(record.iv),additionalData:enc.encode(prefix+user)},key,un64(record.data));
 const v=JSON.parse(dec.decode(raw));if(v.version!==1||!Array.isArray(v.projects))throw Error('Повреждённые данные аккаунта');
 return v.projects;
}
const ui=document.createElement('section');ui.id='account-panel';ui.setAttribute('aria-label','Личный кабинет');ui.style.cssText='max-width:1120px;margin:16px auto;padding:18px 22px;background:#f3f0e9;border:1px solid #d5d9d4;border-radius:12px';
ui.innerHTML='<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap"><div><strong>Личный кабинет</strong><p id="account-status" role="status" style="margin:5px 0">Войдите или создайте аккаунт</p></div><div style="display:flex;gap:8px;flex-wrap:wrap"><button type="button" class="btn dark" id="account-toggle">Вход / Регистрация</button><button type="button" class="btn dark" id="account-projects" hidden>Мои сметы ↗</button><button type="button" class="btn outline" id="account-logout" hidden>Выйти</button></div></div><form id="account-form" style="margin-top:12px"><div style="display:flex;flex-wrap:wrap;gap:12px;align-items:end"><label style="display:grid;gap:5px">Логин<input style="padding:10px;border:1px solid #b5c3c4;border-radius:6px" name="username" required pattern="[A-Za-z0-9_]{3,32}" minlength="3" maxlength="32" autocomplete="username" placeholder="Например, builder_01"></label><label style="display:grid;gap:5px">Пароль<input style="padding:10px;border:1px solid #b5c3c4;border-radius:6px" name="password" type="password" required minlength="8" maxlength="72" autocomplete="current-password" placeholder="Минимум 8 символов"></label><button class="btn dark" type="submit" value="login">Войти</button><button class="btn orange" type="submit" value="register">Регистрация</button></div></form><p style="font-size:12px;margin:12px 0 0">Локальный аккаунт GitHub Pages: сметы защищены паролем и сохраняются в этом браузере. Синхронизации между устройствами нет. После перезагрузки войдите снова. Для резервной копии используйте экспорт JSON. Не используйте пароль от других сайтов.</p>';
document.querySelector('header').after(ui);
const status=ui.querySelector('#account-status'),form=ui.querySelector('form'),toggle=ui.querySelector('#account-toggle'),logout=ui.querySelector('#account-logout'),my=ui.querySelector('#account-projects');
let key=null,salt=null,recordText=null,stored=[],busy=false;
const account={user:null,async change(project,deletedId){
 if(!account.user||!key)throw Error('Войдите в аккаунт');
 if(busy)throw Error('Дождитесь сохранения');
 busy=true;const owner=account.user;
 try{
  if(project&&(!Array.isArray(project.items)||project.items.length<1||project.items.length>100))throw Error('Смета: от 1 до 100 позиций');
  const next=project?[structuredClone(project),...stored.filter(p=>p.id!==project.id)]:stored.filter(p=>p.id!==deletedId);
  if(next.length>100)throw Error('Лимит: 100 проектов на аккаунт');
  await locked(owner,async()=>{
   if(localStorage.getItem(prefix+owner)!==recordText)throw Error('Данные изменились в другой вкладке. Войдите заново.');
   const updated=await seal(key,salt,owner,next);
   if(localStorage.getItem(prefix+owner)!==recordText)throw Error('Данные изменились в другой вкладке. Войдите заново.');
   localStorage.setItem(prefix+owner,updated);
   recordText=updated;stored=next;
  });
 }finally{busy=false;}
}};
window.BuildAccounts=account;
async function locked(user,fn){return navigator.locks?navigator.locks.request(prefix+user,fn):fn();}
function display(){
 status.textContent=account.user?'Вы вошли как '+account.user+' · '+stored.length+' сохранённых смет':'Гость · войдите или создайте аккаунт';
 toggle.hidden=!!account.user;my.hidden=!account.user;logout.hidden=!account.user;form.hidden=!!account.user;
}
toggle.onclick=()=>{form.hidden=!form.hidden;};
my.onclick=()=>navigate('projects');
form.onsubmit=async e=>{
 e.preventDefault();if(busy)return;
 const user=form.elements.username.value.trim().toLowerCase(),password=form.elements.password.value,reg=e.submitter?.value==='register';
 if(!/^[a-z0-9_]{3,32}$/.test(user)||password.length<8||password.length>72){status.textContent='Логин: 3–32 латинских символа, цифры или _. Пароль: 8–72 символа.';return;}
 if(!crypto.subtle){status.textContent='Для защиты аккаунта откройте сайт через HTTPS.';return;}
 if(projectHasChanges()&&!confirm('Текущий гостевой черновик останется в браузере. Перейти в аккаунт?'))return;
 busy=true;status.textContent=reg?'Создаём аккаунт…':'Проверяем пароль…';
 try{
  await locked(user,async()=>{
   const raw=localStorage.getItem(prefix+user);
   if(reg){
    if(raw!==null)throw Error('Этот логин уже занят в данном браузере');
    const s=bytes(16),k=await derive(password,s),v=await seal(k,s,user,[]);
    if(localStorage.getItem(prefix+user)!==null)throw Error('Этот логин уже занят');
    localStorage.setItem(prefix+user,v);key=k;salt=s;recordText=v;stored=[];
   }else{
    if(raw===null)throw Error('Неверный логин или пароль');
    const r=JSON.parse(raw),s=un64(r.salt),k=await derive(password,s);
    let list;try{list=await open(k,r,user);}catch{throw Error('Неверный логин или пароль');}
    key=k;salt=s;recordText=raw;stored=list;
   }
  });
  account.user=user;form.elements.password.value='';switchAccountWorkspace(stored);display();toast(reg?'Аккаунт создан':'Вход выполнен');
 }catch(e){status.textContent=e.name==='QuotaExceededError'?'Недостаточно места в браузере. Экспортируйте резервную копию.':e.message;}
 finally{busy=false;}
};
logout.onclick=()=>{
 if(busy)return;
 if(projectHasChanges()&&!confirm('Несохранённые изменения будут потеряны. Выйти?'))return;
 account.user=null;key=null;salt=null;recordText=null;stored=[];form.reset();switchAccountWorkspace(null);display();toast('Вы вышли из аккаунта');
};
window.addEventListener('storage',e=>{if(account.user&&e.key===prefix+account.user&&e.newValue!==recordText)status.textContent='Аккаунт изменился в другой вкладке. Выйдите и войдите снова.';});
display();
})();
