(() => {
'use strict';
const $=id=>document.getElementById(id);
const panel=$('account-panel'), form=$('sn-opml-import');
if (!panel || !form) return;
const file=$('sn-opml-file'), button=$('sn-opml-check'), confirm=$('sn-opml-confirm');
const status=$('sn-opml-status'), summary=$('sn-opml-summary'), list=$('sn-opml-list');
let pending=null, busy=false;
function message(text,error=false){
    status.textContent=text;
    status.classList.toggle('error',error);
    status.setAttribute('role',error?'alert':'status');
}
function reset(){
    pending=null; summary.hidden=true; confirm.hidden=true; list.replaceChildren(); message('');
}
function lock(value){
    busy=value; file.disabled=value; button.disabled=value||!file.files.length; confirm.disabled=value;
    form.setAttribute('aria-busy',String(value));
}
function report(data){
    summary.textContent=[
        'Feeds: '+data.total, 'Nuevos: '+data.new, 'Duplicados: '+data.duplicates,
        'No válidos: '+data.invalid, 'Bloqueados: '+data.blocked
    ].join(' · ');
    summary.hidden=false;
}
async function request(operation,xml){
    const body=new FormData();
    body.set('operation',operation);
    body.set('csrf',panel.dataset.csrf);
    body.set('opml',xml);
    const res=await fetch('index.php?account=opml',{method:'POST',credentials:'same-origin',cache:'no-store',body});
    const data=await res.json().catch(()=>null);
    if (!res.ok||!data||!Number.isInteger(data.new)) throw new Error(data?.error||'No se pudo procesar el OPML. Vuelve a intentarlo.');
    return data;
}
file.addEventListener('change',()=>{reset();button.disabled=!file.files.length;});
form.addEventListener('submit',async e=>{
    e.preventDefault();
    if (busy||!file.files.length) return;
    reset(); lock(true); message('Analizando archivo…');
    try {
        const f=file.files[0];
        if (!f.size||f.size>1048576) throw new Error('Selecciona un archivo OPML de hasta 1 MiB.');
        const xml=new TextDecoder('utf-8',{fatal:true}).decode(await f.arrayBuffer());
        const data=await request('preview',xml);
        report(data);
        for (const name of data.sample||[]) {
            const li=document.createElement('li');li.textContent=name;list.append(li);
        }
        if(data.new>20){
            const li=document.createElement('li');li.textContent='Y '+(data.new-20)+' más.';list.append(li);
        }
        if (data.new>0){
            pending=xml;confirm.hidden=false;confirm.textContent='Importar '+data.new+(data.new===1?' podcast':' podcasts');
            message('Revisa el resumen. No se ha modificado tu colección.');
        } else message('No hay suscripciones nuevas para importar.');
    } catch (err){message(err.message||'Archivo no válido.',true)}
    finally {lock(false)}
});
confirm.addEventListener('click',async ()=>{
    if (busy||pending===null) return;
    lock(true);message('Importando…');
    try{
        const data=await request('import',pending);
        reset(); file.value=''; report(data);
        let updated=false;
        try {updated=!!window.RadioPodcasts?.acceptSubscriptions(data);} catch {}
        message((data.new===1?'1 podcast añadido.':data.new+' podcasts añadidos.')+
            (updated?' Ya están en Mis podcasts.':' Recarga la página cuando puedas para ver la colección actualizada.'));
    }catch(err){message(err.message||'No se pudo guardar la importación.',true)}
    finally{lock(false)}
});
$('sn-opml-export').addEventListener('submit',e=>{
    e.target.elements.csrf.value=panel.dataset.csrf;
});
lock(false);
})();
