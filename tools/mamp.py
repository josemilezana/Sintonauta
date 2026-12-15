#!/usr/bin/env python3
"""Instalación, actualización y retorno locales de Sintonauta para MAMP."""
import argparse
import fcntl
import json
import os
from pathlib import Path
import stat
import sys
import tempfile

sys.dont_write_bytecode=True
from auditar import ROOT, allowed, audit, digest

VERSION='1.2.0-dev5'
BASE='0.9.13'
SOURCE=ROOT/'radio-app'
PRIVATE=(ROOT/'local/distribucion.txt').is_file()

def regular(path):
    if path.is_symlink() or (path.exists() and not path.is_file()):
        raise ValueError('Destino no ordinario: '+path.name)
    return digest(path) if path.exists() else None

def target(root, name):
    allowed("radio-app/"+name)
    if name.startswith('datos-radio/') and name!='datos-radio/.htaccess':
        raise ValueError('Ruta reservada.')
    path=root/name
    for parent in path.parents:
        if parent==root: break
        if parent.is_symlink() or (parent.exists() and not parent.is_dir()):
            raise ValueError('Directorio inseguro: '+parent.name)
    return path

def write(path, data, mode=0o600):
    path.parent.mkdir(parents=True,exist_ok=True)
    fd,name=tempfile.mkstemp(prefix='.radio-',dir=str(path.parent))
    try:
        with os.fdopen(fd,'wb') as stream:
            stream.write(data)
            stream.flush()
            os.fchmod(stream.fileno(),mode)
            os.fsync(stream.fileno())
        os.replace(name,str(path))
    finally:
        if os.path.exists(name): os.unlink(name)

def receipt(backup, meta, phase):
    meta['phase']=phase
    write(backup/'recibo.json',json.dumps(meta,sort_keys=True,indent=2).encode())

def last(private, app):
    records=sorted(private.glob('retorno-'+VERSION+'-*/recibo.json'),key=lambda p:p.stat().st_mtime_ns,reverse=True)
    for record in records:
        if record.is_symlink() or record.parent.is_symlink(): raise ValueError('Copia enlazada.')
        meta=json.loads(record.read_text())
        if meta['app']==str(app) and meta['version']==VERSION:
            return record.parent,meta
    return None,None

def snapshot(app, backup):
    # Estas copias son para recuperación manual. El retorno solo toca el código.
    files={}
    data=app/'datos-radio'
    if data.is_symlink(): raise ValueError('El directorio local de datos es un enlace.')
    for source in [app/'config.php']+list(data.rglob('*')):
        if source.is_symlink(): raise ValueError('La copia contiene un enlace.')
        if not source.is_file() or source.suffix=='.lock': continue
        rel=source.relative_to(app).as_posix()
        before=regular(source)
        dest=backup/'privado'/rel
        write(dest,source.read_bytes())
        if before!=regular(source) or before!=digest(dest):
            raise ValueError('Hubo una escritura durante la copia. Reintenta con la app en reposo.')
        files[rel]=before
    write(backup/'privado.json',json.dumps(files,sort_keys=True).encode())

def plan(app, files):
    previous=json.loads((ROOT/'tools/anterior.json').read_text())
    changes={}
    for name,new in files.items():
        dest=target(app,name)
        old=regular(dest)
        if old==new: continue
        if old is not None and old!=previous.get(name):
            raise ValueError('Cambio local no reconocido en '+name+'. Se conserva el original.')
        changes[name]={'old':old,'new':new,'mode':stat.S_IMODE(dest.stat().st_mode) if old else 0o644}
    return changes

def validate(app, backup, meta, files):
    for name,item in meta['files'].items():
        if files.get(name)!=item['new']: raise ValueError('La copia corresponde a otra distribución.')
        if regular(target(app,name)) not in (item['new'],item['old']):
            raise ValueError('Hay un cambio posterior en '+name+'. Se conserva el archivo.')
        if item['old'] and regular(target(backup/'codigo',name))!=item['old']:
            raise ValueError('Copia de retorno incompleta: '+name)

def restore(app,backup,meta,files):
    validate(app,backup,meta,files)
    receipt(backup,meta,'restaurando')
    for name,item in sorted(meta['files'].items(),key=lambda x:x[0]!='index.php'):
        dest=target(app,name)
        if regular(dest)==item['old']: continue
        if regular(dest)!=item['new']: raise ValueError('Cambio concurrente en '+name)
        if item['old']:
            write(dest,(backup/'codigo'/name).read_bytes(),item['mode'])
        else:
            dest.unlink()
        if regular(dest)!=item['old']: raise ValueError('Comprueba el retorno de '+name)
    receipt(backup,meta,'restaurada')
    print('Versión '+BASE+' restaurada. Copia:',backup)

def install_new(app,files):
    with tempfile.TemporaryDirectory(prefix='.radioapp-',dir=str(app.parent)) as name:
        stage=Path(name)/'candidate'
        stage.mkdir()
        for rel,h in files.items():
            dest=target(stage,rel)
            write(dest,(SOURCE/rel).read_bytes(),0o644)
            if regular(dest)!=h: raise ValueError('Falló la copia de '+rel)
        for directory in stage.rglob('*'):
            if directory.is_dir(): directory.chmod(0o755)
        (stage/'datos-radio').chmod(0o700)
        stage.chmod(0o755)
        if app.exists(): raise ValueError('El directorio de instalación acaba de cambiar.')
        os.rename(str(stage),str(app))
    print('Instalación nueva de Sintonauta v'+VERSION+'. Abre la aplicación para crear tu cuenta local.')

def update(app,private,files,backup,meta):
    if meta and meta['phase']=='restaurando':
        restore(app,backup,meta,files)
    if not meta or meta['phase']!='preparada':
        if not app.exists():
            install_new(app,files)
            return
        if not (app/'index.php').is_file() or (app/'index.php').is_symlink():
            raise ValueError('Hay una carpeta previa sin una instalación reconocida.')
        page=(app/'index.php').read_text(encoding='utf-8')
        if 'class="brand-version">v'+VERSION+'<' in page:
            if any(regular(target(app,n))!=h for n,h in files.items()):
                raise ValueError('Esta versión tiene modificaciones o recursos de otra distribución.')
            print('Sintonauta v'+VERSION+' ya está instalada y verificada.')
            return
        if not PRIVATE:
            raise ValueError('Se conserva la instalación existente. El instalador público de MAMP solo crea instancias nuevas. Consulta docs/MAINTENANCE.md antes de actualizar.')
        if 'class="brand-version">v'+BASE+'<' not in page:
            raise ValueError('Esta actualización requiere la versión '+BASE+'.')
        if (app/'config.php').is_symlink() or not (app/'datos-radio').is_dir():
            raise ValueError('Revisa la configuración y el directorio de datos existentes.')
        changes=plan(app,files)
        backup=Path(tempfile.mkdtemp(prefix='retorno-'+VERSION+'-',dir=str(private)))
        snapshot(app,backup)
        for name,item in changes.items():
            if item['old']: write(backup/'codigo'/name,target(app,name).read_bytes())
        meta={'app':str(app),'version':VERSION,'files':changes}
        receipt(backup,meta,'preparada')
    print('Copia de retorno:',backup,flush=True)
    validate(app,backup,meta,files)
    try:
        for name,item in sorted(meta['files'].items(),key=lambda x:x[0]=='index.php'):
            path=target(app,name)
            if regular(path)==item['new']: continue
            if regular(path)!=item['old']: raise ValueError('Cambio concurrente en '+name)
            write(path,(SOURCE/name).read_bytes(),item['mode'])
            if digest(path)!=item['new']: raise ValueError('Error de copia en '+name)
        if any(regular(target(app,n))!=h for n,h in files.items()): raise ValueError('Revisa la integridad de la aplicación.')
        receipt(backup,meta,'instalada')
    except (OSError,ValueError,KeyboardInterrupt):
        restore(app,backup,meta,files)
        raise
    print('Sintonauta v'+VERSION+' instalada y verificada.')

def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('accion',choices=['instalar','volver','backup','verificar'])
    parser.add_argument('--mamp',type=Path,default=Path('/Applications')/'MAMP')
    args=parser.parse_args()
    os.umask(0o077)
    manifest=audit(public=not PRIVATE)
    files={p[len('radio-app/'):]:v for p,v in manifest.items() if p.startswith('radio-app/')}
    mamp=args.mamp.expanduser().resolve(strict=True)
    www=mamp/'htdocs'
    app=www/'radio-app'
    private=mamp/'radioapp-datos'
    if not www.is_dir() or any(p.is_symlink() for p in (www,app,private)):
        raise ValueError('Revisa la ruta y los directorios de MAMP.')
    if app==SOURCE or www in ROOT.parents or (app/'.git').exists():
        raise ValueError('Separa el código fuente, la carpeta web y el repositorio.')
    private.mkdir(mode=0o700,exist_ok=True)
    lock=private/'version-0.8.0.lock'
    regular(lock)
    with lock.open('a') as handle:
        fcntl.flock(handle,fcntl.LOCK_EX|fcntl.LOCK_NB)
        backup,meta=last(private,app)
        if args.accion=='volver':
            if not meta or meta['phase']=='restaurada': raise ValueError('No hay una actualización activa para revertir.')
            restore(app,backup,meta,files)
        elif args.accion=='backup':
            if not (app/'index.php').is_file(): raise ValueError('Falta la aplicación.')
            copy=Path(tempfile.mkdtemp(prefix='copia-privada-',dir=str(private)))
            snapshot(app,copy)
            print('Copia privada de datos y configuración:',copy)
        elif args.accion=='verificar':
            if any(regular(target(app,n))!=h for n,h in files.items()):
                raise ValueError('Los archivos locales difieren de la entrega.')
            print('Instalación local verificada.')
        else:
            update(app,private,files,backup,meta)

if __name__=='__main__':
    try: main()
    except (OSError,ValueError,KeyError) as error: sys.exit('Operación interrumpida. '+str(error))
