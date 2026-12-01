(() => {
 const f=document.getElementById('registration-form'); if(!f)return;
 const create=document.getElementById('register-create'), search=document.getElementById('register-search');
 const output=document.getElementById('registration-search-result'), status=document.getElementById('registration-search-status');
 const name=f.elements.alt_name; let busy=false;
 const fold=v=>v.trim().toLocaleLowerCase();
 const sync=()=>{const result=output.querySelector('[data-character]'); create.disabled=busy||!(result && f.elements.pseudo.value.trim().length>=2 && f.elements.password.value.length>=8 && fold(name.value)===fold(result.dataset.character) && f.querySelector('input[name="role"]:checked') && f.checkValidity());};
 const message=(text,error=false)=>{status.textContent=text;status.hidden=!text;status.classList.toggle('flash-error',error);};
 async function lookup(){
  if(busy)return;
  output.replaceChildren(); sync();
  if(!name.value.trim()||!name.checkValidity()){message('Indique le nom du personnage.',true);return;}
  busy=true;search.disabled=true;name.readOnly=true;search.textContent='Recherche en cours…';message('Recherche sur AION 2…');sync();
  try {
   const data=new FormData();
   for(const field of f.querySelectorAll('input[type="hidden"][name]')) data.append(field.name,field.value);
   data.set('action','search');data.set('ajax','1');data.set('alt_name',name.value.trim());
   const response=await fetch(new URL("register.php", window.location.href),{method:'POST',body:data,credentials:'same-origin',headers:{Accept:'application/json'}});
   if(response.status===400)throw new Error('Session ou jeton de sécurité expiré. Recharge la page.');
   if(!response.ok)throw new Error('Recherche indisponible (HTTP '+response.status+').');
   if(!(response.headers.get('content-type')||'').includes('application/json'))throw new Error('Réponse inattendue du serveur.');
   const result=await response.json();
   if(!result.ok){message(result.error||'Personnage introuvable.',true);return;}
   output.innerHTML=result.html;message('');
  }catch(e){message(e instanceof SyntaxError ? 'Réponse JSON invalide du serveur.' : e instanceof TypeError ? 'Connexion au serveur impossible. Réessaie.' : (e.message||'Recherche impossible.'),true);}
  finally{busy=false;search.disabled=false;name.readOnly=false;search.textContent='Rechercher sur AION 2';sync();}
 }
 search.addEventListener('click',lookup);
 name.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();lookup();}});
 name.addEventListener('input',()=>{output.replaceChildren();message('');});
 f.addEventListener('input',sync);f.addEventListener('change',sync);
 f.addEventListener('submit',e=>{sync();if(create.disabled||e.submitter!==create)e.preventDefault();});sync();
})();
