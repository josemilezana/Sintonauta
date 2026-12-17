#!/usr/bin/env python3
"""Firma local de la APK oficial ya compilada. Python 3.6+; sin red ni despliegue."""
import hashlib, json, os, re, shutil, stat, subprocess, sys, tempfile, zipfile
from pathlib import Path
HERE=Path(__file__).resolve().parent
HOME=Path.home()
PRIVATE=HOME/'Library/Application Support/Sintonauta'
KEYS=PRIVATE/'FirmaAndroid'
MAMP=Path('/Applications/MAMP/htdocs/radio-app')
OUT=HOME/'RadioAPP-kits/Sintonauta_v1_0_3'
APK='Sintonauta-1.0.3-unsigned.apk'
SOURCE=WEB='4f957e95cbfd6dbba384f1aba30a12e1b66b512f'
RECORD=json.loads((HERE/'BUILD-RECORD.json').read_text())
SHA={APK:RECORD['unsigned_sha256'],'fuentes.zip':RECORD['source_sha256'],'apksigner.jar':RECORD['apksigner_sha256'],'Sintonauta-1.3.1-source.zip':RECORD['web_source_sha256']}
APPID='es.adnanda.sintonauta'; VERSION='1.0.3'; HOST='radio.adnanda.es'

def stop(s):raise ValueError(s)
def digest(data):return hashlib.sha256(data).hexdigest()
def sha(p):return digest(p.read_bytes())
def js(d):return (json.dumps(d,sort_keys=True,indent=2)+'\n').encode('utf-8')
def normal(s):return str(s).replace(':','').strip().lower()
def safe(p,private=False,folder=False):
    if p.is_symlink() or not (p.is_dir() if folder else p.is_file()):stop('Falta o no es una ruta ordinaria: '+str(p))
    if private:
        m=p.stat()
        if m.st_uid!=os.getuid() or m.st_mode&0o077:stop('Permisos privados incorrectos: '+str(p))
    return p

def verify_kit():
    for name,h in SHA.items():
        if sha(safe(HERE/name))!=h:stop('Huella del kit incorrecta: '+name)
    if RECORD.get('source_commit')!=SOURCE or RECORD.get('version')!=VERSION or RECORD.get('version_code')!=7 or RECORD.get('host')!=HOST or RECORD.get('package')!=APPID:stop('Registro de compilación incorrecto.')
    with zipfile.ZipFile(str(HERE/'fuentes.zip')) as z:
        if z.testzip() is not None:stop('Fuentes dañadas.')
        record=z.read('Sintonauta-Android/BUILD-RECORD.txt').decode('utf-8')
        if any(v not in record for v in [SOURCE,SHA[APK],str(RECORD['build_run'])]):stop('Origen de las fuentes incorrecto.')
    with zipfile.ZipFile(str(HERE/'Sintonauta-1.3.1-source.zip')) as z:
        if z.testzip() is not None:stop('ZIP web dañado.')

def jdks():
    if os.getenv('JAVA_HOME'):yield Path(os.getenv('JAVA_HOME'))/'bin'
    # The original Sintonauta 1.0.1 signer also searched Bubblewrap, where
    # a previous installation can keep its own JDK outside macOS's registry.
    for version in ('21','17','11'):
        try:
            p=subprocess.check_output(['/usr/libexec/java_home','-v',version],stderr=subprocess.DEVNULL).decode().strip()
            if p:yield Path(p)/'bin'
        except (OSError,subprocess.CalledProcessError):pass
    for folder in (HOME/'.bubblewrap/jdk',HOME/'Library/Java/JavaVirtualMachines',Path('/Library/Java/JavaVirtualMachines'),HOME/'Downloads/BibliotecAPP_Android_beta1/.tools',HOME/'.gradle/jdks',PRIVATE/'java'):
        if folder.is_dir():
            for k in sorted(folder.glob('**/bin/keytool'),reverse=True):yield k.parent
    for p in ['/Applications/Android Studio.app/Contents/jbr/Contents/Home/bin','/usr/local/opt/openjdk@21/bin','/usr/local/opt/openjdk@17/bin','/usr/local/opt/openjdk@11/bin','/usr/local/opt/openjdk/bin','/opt/homebrew/opt/openjdk@17/bin']:
        yield Path(p)
    j=shutil.which('java')
    if j:yield Path(j).parent

def find_java():
    seen=set()
    for b in jdks():
        if str(b) in seen:continue
        seen.add(str(b))
        if not all(os.access(str(b/n),os.X_OK) for n in ('java','keytool')):continue
        try:v=subprocess.check_output([str(b/'java'),'-version'],stderr=subprocess.STDOUT)
        except (OSError,subprocess.CalledProcessError):continue
        m=re.search(rb'version "(\d+)',v)
        if m and int(m.group(1))>=11:
            try:subprocess.check_output([str(b/'java'),'-jar',str(HERE/'apksigner.jar'),'version'],stderr=subprocess.STDOUT)
            except (OSError,subprocess.CalledProcessError):continue
            print('[JAVA] Reutilizando '+str(b.parent),flush=True)
            return str(b/'java'),str(b/'keytool')
    stop('No se encuentra el Java original (11 o posterior). No se ha generado otra firma ni modificado MAMP. Indica JAVA_HOME si sabes dónde se encuentra.')

def command(args,env=None):
    try:return subprocess.check_output(args,stderr=subprocess.PIPE,env=env)
    except (OSError,subprocess.CalledProcessError):stop('Falló la comprobación o la firma local. Revisa el JDK y la identidad original; no se han publicado archivos.')

def certificate(java,p):
    raw=command([java,'-jar',str(HERE/'apksigner.jar'),'verify','--verbose','--print-certs',str(safe(p))]).decode('utf-8','replace')
    cert=re.findall(r'^Signer #[0-9]+ certificate SHA-256 digest: ([0-9a-f]{64})\s*$',raw,re.M)
    if len(cert)!=1 or not re.search(r'^Verified using v[23] scheme .*: true\s*$',raw,re.M):stop('Firma Android no válida o número de firmantes incorrecto.')
    return cert[0]

def identity(java,tool):
    safe(PRIVATE,folder=True)
    if PRIVATE.stat().st_uid!=os.getuid() or PRIVATE.stat().st_mode&0o022:stop('Carpeta privada de Sintonauta no segura.')
    safe(KEYS,private=True,folder=True)
    ks=safe(KEYS/'sintonauta.p12',private=True)
    pin=normal(safe(KEYS/'cert.sha256',private=True).read_text())
    global_pin=normal(safe(PRIVATE/'cert.sha256',private=True).read_text())
    if not re.fullmatch('[a-f0-9]{64}',pin) or pin!=global_pin:stop('Las huellas originales de firma no coinciden.')
    password=safe(KEYS/'clave.txt',private=True).read_text().strip()
    if not password or '\x00' in password:stop('La clave privada existente no es utilizable.')
    env=dict(os.environ,SINTONAUTA_KEY=password)
    der=command([tool,'-exportcert','-alias','sintonauta','-storetype','PKCS12','-keystore',str(ks),'-storepass:env','SINTONAUTA_KEY'],env=env)
    if digest(der)!=pin:stop('El certificado del almacén no coincide con la huella original.')
    previous=HOME/'RadioAPP-kits/Sintonauta_v1_0_2/Sintonauta.apk'
    old_hash='3b0722d57e401f58c901ae468ac2867e073f06e2be64007cd30b271b69756409'
    expected='b5c4c9f84d42aee0edc70a17eab51c570b3fe4a2984ed2ddcdce715d75b746e4'
    if pin!=expected or sha(safe(previous))!=old_hash or certificate(java,previous)!=pin:
        stop('La identidad de firma o APK 1.0.2 de referencia no coincide.')
    candidates=[previous]
    association=MAMP/'.well-known/assetlinks.json'
    if association.exists():
        rows=json.loads(safe(association).read_text()); fp=':'.join(re.findall('..',pin.upper()))
        if not any(r.get('target',{}).get('package_name')==APPID and fp in r['target'].get('sha256_cert_fingerprints',[]) for r in rows):stop('La asociación Android local no coincide con el certificado original.')
    print('[OK] Certificado del almacén y APK anterior acreditados.',flush=True)
    return ks,pin,env,sha(candidates[0])

def apk_contents(p):
    with zipfile.ZipFile(str(p)) as z:
        names=z.namelist()
        if len(set(names))!=len(names) or z.testzip() is not None:stop('APK con entradas duplicadas o dañadas.')
        return {n:digest(z.read(n)) for n in names if not n.endswith('/') and not re.fullmatch(r'META-INF/(?:MANIFEST\.MF|[^/]+\.(?:SF|RSA|DSA|EC))',n,re.I)}

def meta(apk,cert,old_hash):
    fp=':'.join(re.findall('..',cert.upper()))
    info=dict(version=VERSION,host=HOST,package=APPID,version_code=7,versionCode=7,sha256=sha(apk),source_sha256=SHA['fuentes.zip'],bytes=apk.stat().st_size,cert_sha256=fp,certificate_sha256=cert,source_commit=SOURCE,web_commit=WEB)
    receipt=dict(info,original_apk_sha256=old_hash,unsigned_sha256=SHA[APK],build_run=RECORD['build_run'])
    return js(info),js(receipt)

def verify_output(folder,java,cert,old_hash):
    safe(folder,private=True,folder=True)
    names={'Sintonauta.apk','fuentes.zip','info.json','recibo.json','SHA256SUMS'}
    if set(p.name for p in folder.iterdir())!=names:stop('La carpeta de salida contiene archivos inesperados; se conserva intacta.')
    for name in names:safe(folder/name,private=True)
    apk=folder/'Sintonauta.apk'
    if certificate(java,apk)!=cert or apk_contents(apk)!=apk_contents(HERE/APK):stop('La APK firmada no coincide con el binario de compilación o con el certificado original.')
    if sha(folder/'fuentes.zip')!=SHA['fuentes.zip']:stop('Fuentes de la salida distintas.')
    i,r=meta(apk,cert,old_hash)
    if (folder/'info.json').read_bytes()!=i or (folder/'recibo.json').read_bytes()!=r:stop('Los metadatos de salida no coinciden.')
    sums=''.join(sha(folder/n)+'  '+n+'\n' for n in sorted(names-{'SHA256SUMS'}))
    if (folder/'SHA256SUMS').read_text()!=sums:stop('Huella de salida incorrecta.')

def main():
    os.umask(0o077)
    verify_kit()
    java,tool=find_java()
    ks,cert,env,old_hash=identity(java,tool)
    if OUT.exists() or OUT.is_symlink():
        verify_output(OUT,java,cert,old_hash)
        print('[OK] APK 1.0.3 ya firmada y verificada. No se repite la firma.')
    else:
        OUT.parent.mkdir(parents=True,exist_ok=True)
        if OUT.parent.is_symlink():stop('Directorio de salida no seguro.')
        with tempfile.TemporaryDirectory(prefix='.firma-103-',dir=str(OUT.parent)) as td:
            stage=Path(td)/'version';stage.mkdir(mode=0o700)
            signed=stage/'Sintonauta.apk'
            command([java,'-jar',str(HERE/'apksigner.jar'),'sign','--ks',str(ks),'--ks-key-alias','sintonauta','--ks-pass','env:SINTONAUTA_KEY','--v4-signing-enabled','false','--out',str(signed),str(HERE/APK)],env=env)
            os.chmod(str(signed),0o600)
            if certificate(java,signed)!=cert or apk_contents(signed)!=apk_contents(HERE/APK):stop('El certificado o contenido firmado no coincide. No se entrega la APK.')
            shutil.copyfile(str(HERE/'fuentes.zip'),str(stage/'fuentes.zip'))
            i,r=meta(signed,cert,old_hash)
            (stage/'info.json').write_bytes(i);(stage/'recibo.json').write_bytes(r)
            (stage/'SHA256SUMS').write_text(''.join(sha(stage/n)+'  '+n+'\n' for n in ['Sintonauta.apk','fuentes.zip','info.json','recibo.json']))
            verify_output(stage,java,cert,old_hash)
            if OUT.exists() or OUT.is_symlink():stop('Cambio concurrente en el destino. No se sobrescribe.')
            os.rename(str(stage),str(OUT))
        print('[OK] APK 1.0.3 firmada con el certificado original.')
    print('APK SHA-256: '+sha(OUT/'Sintonauta.apk'))
    print('Certificado SHA-256: '+cert)
    print('Fuentes SHA-256: '+SHA['fuentes.zip'])
    print('Código web: '+WEB)
    print('Carpeta preparada: '+str(OUT))
    print('MAMP e IONOS intactos; no se ha instalado ni publicado la APK.')

if __name__=='__main__':
    try:main()
    except Exception as e:
        print('[ERROR] '+str(e),file=sys.stderr);sys.exit(1)
