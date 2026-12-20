#!/usr/bin/env python3
"""Prepara una copia consultable de los datos públicos de Podcast Index para Sintonauta."""
import argparse
import contextlib
import datetime
from email.utils import parsedate_to_datetime
import uuid
import fcntl
import gzip
import json
import os
from pathlib import Path
import re
import shutil
import sqlite3
import sys
import tarfile
import tempfile
import urllib.error
import urllib.request
from urllib.parse import urlsplit

from podcast_facets import facets

SOURCE = 'https://public.podcastindex.org/podcastindex_feeds.db.tgz'
AGENT = 'Sintonauta/1.0.0 (self-hosted Podcast Index catalog)'
APP_ID = 1380009033
VERSION = 2
INCLUDES = Path(__file__).resolve().parent
BASE_TARGET = Path(os.environ.get('RADIOAPP_PODCAST_INDEX_DB') or INCLUDES.parents[2] / 'radioapp-datos' / 'podcastindex.sqlite')
if BASE_TARGET.name.endswith('.v2.sqlite'):
    DEFAULT_TARGET = BASE_TARGET
elif BASE_TARGET.suffix == '.sqlite':
    DEFAULT_TARGET = BASE_TARGET.with_suffix('.v2.sqlite')
else:
    DEFAULT_TARGET = BASE_TARGET.with_name(BASE_TARGET.name+'.v2.sqlite')


def say(message):
    print(message, flush=True)


def read_db(path):
    return sqlite3.connect(path.resolve().as_uri() + '?mode=ro', uri=True)


def builtin_catalog():
    legacy = os.environ.get('RADIOAPP_LEGACY_PODCASTS')
    directory = Path(legacy) if legacy else INCLUDES / 'podcast-directory.json'
    curated = json.loads(directory.read_text(encoding='utf-8'))
    curated.update(json.loads((INCLUDES / 'podcast-fijos.json').read_text(encoding='utf-8')))
    return curated


def aliases(curated):
    # Match publisher feeds using the same identity rules as the v0.5.6 account data.
    def key(url, host):
        parts = urlsplit(url)
        if host == 'ivoox.com' or host.endswith('.ivoox.com'):
            match = re.search(r'_fg_f(\d+)(?:_filtro_1)?\.xml$', parts.path, re.I)
            if match:
                return 'ivoox:' + match[1]
        if host == 'rtve.es' or host.endswith('.rtve.es'):
            match = re.search(r'/programas/(\d+)/audios\.rss$', parts.path, re.I)
            if match:
                return 'rtve:' + match[1]
        return host + parts.path.rstrip('/') + ('?' + parts.query if parts.query else '')

    hosts, named = set(), {}
    for show in curated.values():
        host = urlsplit(show['feed']).hostname
        hosts.add(host)
        named.setdefault(key(show['feed'], host), show['id'])

    def identify(url):
        host = url.partition('://')[2].partition('/')[0].lower()
        if host not in hosts and not host.endswith(('.ivoox.com', '.rtve.es')):
            return None
        try:
            return named.get(key(url, host))
        except ValueError:
            return None
    return identify


def search_definition():
    # Column-aware MATCH and prefix indexes use the standard unicode61 tokenizer.
    ddl = """CREATE VIRTUAL TABLE terms USING fts5(title,author,topics,description,
                  content='',detail=column,prefix='1 2')"""
    with contextlib.closing(sqlite3.connect(':memory:')) as probe:
        try:
            probe.execute(ddl)
            probe.execute("INSERT INTO terms(rowid,title) VALUES(1,'Música española')")
            if probe.execute('SELECT rowid FROM terms WHERE terms MATCH ?', ('title : "musica"*',)).fetchone() == (1,):
                return ddl
        except sqlite3.OperationalError:
            pass
    raise ValueError('La reconstrucción requiere Python con SQLite FTS5 y detail=column. El catálogo anterior sigue disponible.')


def argument_date(text):
    if re.fullmatch(r'[0-9]{4}-[0-9]{2}-[0-9]{2}', text):
        try:
            return datetime.date(*map(int, text.split('-')))
        except ValueError:
            pass
    raise argparse.ArgumentTypeError('Se necesita una fecha válida en formato AAAA-MM-DD.')


def catalog_edition(selected_date, last_modified, path):
    utc = datetime.timezone.utc
    if selected_date is not None:
        edition = datetime.datetime.combine(selected_date, datetime.time(23, 59, 59, tzinfo=utc))
        return edition, edition.isoformat(), 'indicada'
    if last_modified:
        try:
            edition = parsedate_to_datetime(last_modified)
            if edition.tzinfo is None:
                edition = edition.replace(tzinfo=utc)
            return edition.astimezone(utc), last_modified, 'editor'
        except (ValueError, TypeError, OverflowError):
            say('La fecha HTTP del volcado no es válida. Se usará la del archivo.')
    edition = datetime.datetime.fromtimestamp(path.stat().st_mtime, utc)
    return edition, edition.isoformat(), 'archivo'


def build(source, output, edition, stamp, last_modified, etag, search_ddl, stamp_kind):
    curated = builtin_catalog()
    with contextlib.closing(read_db(source)) as src, contextlib.closing(sqlite3.connect(output.resolve().as_uri()+"?mode=rwc", uri=True)) as db:
        fields = {row[1].lower() for row in src.execute('pragma table_info(podcasts)')}
        required = {'id','url','title'}
        if not required <= fields:
            raise ValueError('La tabla oficial podcasts tiene una estructura desconocida.')
        n, first, last = src.execute('select count(*), min(id), max(id) from podcasts').fetchone()
        if not n or first < 1:
            raise ValueError('El catálogo oficial está vacío o tiene identificadores inválidos.')
        say(f'Preparando {n:,} fichas oficiales. Puede tardar varios minutos…')
        db.execute('pragma journal_mode=OFF')  # Only the unpublished temporary copy is writable.
        db.execute('pragma synchronous=OFF')
        db.execute('pragma temp_store=FILE')
        db.execute('pragma cache_size=-32768')
        db.execute('pragma application_id=' + str(APP_ID))
        db.execute('pragma user_version=' + str(VERSION))
        db.execute('attach database ? as upstream', (source.resolve().as_uri()+'?mode=ro',))
        db.create_function('builtin_id', 1, aliases(curated))
        db.executescript("""
            CREATE TABLE programs(
              id INTEGER PRIMARY KEY, title TEXT NOT NULL, url TEXT NOT NULL, image TEXT NOT NULL,
              author TEXT NOT NULL, topics TEXT NOT NULL, summary TEXT NOT NULL, builtin TEXT
            );
            CREATE TABLE info (name TEXT PRIMARY KEY, value TEXT NOT NULL) WITHOUT ROWID;
        """)
        categories = ['category'+str(i) for i in range(1,11) if 'category'+str(i) in fields]
        topics = " || ' ' || ".join("coalesce("+col+",'')" for col in categories)
        topics = topics or "''"
        def available(column):
            return "coalesce("+column+",'')" if column.lower() in fields else "''"
        image, author, description = map(available, ('imageUrl','itunesAuthor','description'))
        db.execute(f"""
            INSERT INTO programs SELECT id, coalesce(title,''), coalesce(url,''), {image}, substr({author},1,160),
                trim({topics}), substr({description},1,220), builtin_id(coalesce(url,'')) FROM upstream.podcasts ORDER BY id
        """)
        found = {row[0] for row in db.execute('select distinct builtin from programs where builtin is not null')}
        extras = [s for s in curated.values() if s['id'] not in found]
        db.executemany('insert into programs values (?,?,?,?,?,?,?,?)', (
            (last+i, s['name'], s['feed'], s['logo'], '', s.get('provider',''), s['description'], s['id'])
            for i,s in enumerate(extras,1)))
        total = db.execute('select count(*) from programs').fetchone()[0]
        if total != n + len(extras):
            raise ValueError('El número de fichas preparadas no coincide con el original.')
        say('Normalizando las diez posiciones de categoría y las facetas de cada ficha…')
        options = facets(db, fields, int(edition.timestamp()), say)
        options['coverage']['author'] = db.execute("select count(*) from programs where id<=? and trim(author)<>''", (last,)).fetchone()[0]
        say('Indexando títulos, autores completos, temas y descripciones completas con FTS5…')
        db.execute(search_ddl)
        db.execute(f'insert into terms(rowid,title,author,topics,description) select id,title,{author},trim({topics}),{description} from upstream.podcasts order by id')
        db.execute('insert into terms(rowid,title,author,topics,description) select id,title,author,topics,summary from programs where id>?', (last,))
        db.execute("insert into terms(terms) values('optimize')")
        db.execute('ANALYZE main')
        info = dict(official=str(n), total=str(total), max_official=str(last), snapshot=stamp,
                    edition=edition.date().isoformat(), date_source=stamp_kind, build_id=uuid.uuid4().hex,
                    last_modified=last_modified, etag=etag, search='fts5',
                    options=json.dumps(options,ensure_ascii=False), coverage=json.dumps(options['coverage']))
        db.executemany('insert into info values (?,?)', info.items())
        db.commit()
        if db.execute('pragma main.quick_check').fetchone()[0] != 'ok':
            raise ValueError('La verificación de integridad de la copia ha fallado.')
        return info


def current(target):
    if not target.exists():
        return {}
    with contextlib.closing(read_db(target)) as db:
        if db.execute('pragma application_id').fetchone()[0] != APP_ID:
            raise ValueError('El destino ya existe y pertenece a otra aplicación.')
        if db.execute('pragma user_version').fetchone()[0] != VERSION:
            if db.execute('pragma user_version').fetchone()[0] == 1:
                return {}  # Rebuild even if the upstream ETag is unchanged.
            raise ValueError('Versión de catálogo más reciente o desconocida. Elige otro destino.')
        return dict(db.execute('select name,value from info'))


def download(work, previous):
    headers = {'User-Agent': AGENT}
    if previous.get('etag'):
        headers['If-None-Match'] = previous['etag']
    elif previous.get('last_modified'):
        headers['If-Modified-Since'] = previous['last_modified']
    try:
        response = urllib.request.urlopen(urllib.request.Request(SOURCE,headers=headers),timeout=120)
    except urllib.error.HTTPError as exc:
        if exc.code == 304 and previous:
            return None
        raise
    with response:
        if response.status != 200:
            raise ValueError('El servidor ha devuelto una descarga incompleta.')
        server_tag = response.headers.get('ETag', '')
        server_time = response.headers.get('Last-Modified', '')
        if previous and ((server_tag and server_tag == previous.get('etag')) or
                         (not server_tag and server_time and server_time == previous.get('last_modified'))):
            return None
        length = int(response.headers.get('Content-Length',0))
        if length:
            say(f'Descargando {length/1e9:.2f} GB del servidor oficial…')
        else:
            say('Descargando el archivo del servidor oficial…')
        archive = work/'descarga.tgz'
        with archive.open('wb') as dest:
            transferred, checkpoint = 0, 250_000_000
            while True:
                chunk = response.read(1024*1024)
                if not chunk:
                    break
                dest.write(chunk)
                transferred += len(chunk)
                if transferred >= checkpoint:
                    say(f'  {transferred/1e9:.2f} GB descargados…')
                    checkpoint += 250_000_000
        if length and archive.stat().st_size != length:
            raise ValueError('La descarga se interrumpió. Vuelve a ejecutar el mismo comando.')
        return archive, server_time, server_tag


def unpack(archive, output):
    with gzip.open(archive, 'rb') as gz, tarfile.open(fileobj=gz, mode='r|') as tar:
        found = False
        for member in tar:
            if member.name not in ('podcastindex_feeds.db', './podcastindex_feeds.db'):
                continue
            if found or not member.isfile() or member.size <= 0:
                raise ValueError('El archivo oficial no contiene una única base SQLite válida.')
            if shutil.disk_usage(output.parent).free < member.size:
                raise ValueError('Necesitas más espacio libre para descomprimir el catálogo.')
            say(f'Descomprimiendo {member.size/1e9:.2f} GB…')
            with tar.extractfile(member) as src, output.open('xb') as dest:
                shutil.copyfileobj(src, dest, 1024*1024)
            if output.stat().st_size != member.size:
                raise ValueError('La base de datos llegó incompleta.')
            found = True
        # Consume the gzip trailer so truncated transfers fail the CRC check.
        while gz.read(1024*1024):
            pass
        if not found:
            raise ValueError('No se ha encontrado podcastindex_feeds.db en la descarga.')


def clear_pending(folder):
    # This private directory contains only the updater's own validated download and its receipt.
    if folder.is_symlink():
        raise OSError(f'La ruta de recuperación {folder} es un enlace.')
    if not folder.exists():
        return
    for name in ('origen.db', 'edicion.json'):
        path = folder/name
        if path.is_file():
            path.unlink()
    folder.rmdir()


def official_source(work, pending, previous):
    # The base identifies the published edition at the time of the download.
    # If publication completed before an interruption, discard its now-obsolete checkpoint.
    base = [previous.get('snapshot', ''), previous.get('etag', '')]
    if pending.exists():
        source = pending/'origen.db'
        try:
            meta = json.loads((pending/'edicion.json').read_text(encoding='utf-8'))
            if meta['base'] == base and source.stat().st_size == meta['size']:
                say('Reutilizando el volcado ya descargado y descomprimido.')
                return source, meta['last_modified'], meta['etag']
        except (FileNotFoundError, ValueError, KeyError, TypeError):
            pass
        clear_pending(pending)

    out = download(work, previous)
    if out is None:
        return None
    archive, modified, etag = out
    staged = work/'recuperacion'
    staged.mkdir(mode=0o700)
    source = staged/'origen.db'
    unpack(archive, source)
    with source.open('rb') as handle:
        if handle.read(16) != b'SQLite format 3\x00':
            raise ValueError('El volcado descargado no es una base SQLite.')
    receipt = dict(base=base, size=source.stat().st_size, last_modified=modified, etag=etag)
    (staged/'edicion.json').write_text(json.dumps(receipt), encoding='utf-8')
    os.replace(staged, pending)
    archive.unlink()
    say('Volcado guardado para reintentos hasta que se publique el catálogo.')
    return pending/'origen.db', modified, etag


def main():
    args = argparse.ArgumentParser(description=__doc__)
    args.add_argument('--destino',type=Path,default=DEFAULT_TARGET)
    existing = args.add_mutually_exclusive_group()
    existing.add_argument('--archivo',type=Path,help='Usar un .tgz oficial ya descargado.')
    existing.add_argument('--sqlite',type=Path,help='Usar un SQLite oficial ya descomprimido.')
    args.add_argument('--fecha-edicion',type=argument_date,help='AAAA-MM-DD correspondiente al volcado local.')
    opts=args.parse_args()
    if opts.fecha_edicion and not (opts.sqlite or opts.archivo):
        args.error('--fecha-edicion requiere --sqlite o --archivo.')
    target=opts.destino.expanduser().resolve()
    if any(p and p.expanduser().resolve() == target for p in (opts.sqlite, opts.archivo)):
        args.error('El origen y el destino deben ser distintos.')
    target.parent.mkdir(mode=0o700,parents=True,exist_ok=True)
    with (target.parent/(target.name+'.lock')).open('a') as lock:
        try:
            fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
        except BlockingIOError:
            raise ValueError('Ya hay otra actualización del catálogo en marcha.')
        previous=current(target)
        search_ddl = search_definition()
        say(f'SQLite de Python {sqlite3.sqlite_version} · búsqueda indexada FTS5.')
        pending = target.with_name('.'+target.name+'.recuperacion')
        with tempfile.TemporaryDirectory(prefix='.preparando-',dir=target.parent) as tmp:
            work=Path(tmp)
            modified=etag=''
            if opts.sqlite:
                source=opts.sqlite.resolve(strict=True)
            elif opts.archivo:
                source=work/'origen.db'
                unpack(opts.archivo.resolve(strict=True),source)
            else:
                out=official_source(work, pending, previous)
                if out is None:
                    say(f'El catálogo ya está al día. {previous["official"]} fichas oficiales.')
                    return
                source,modified,etag=out
            edition,stamp,kind=catalog_edition(opts.fecha_edicion,modified,opts.archivo or source)
            ready=work/'catalogo.sqlite'
            info=build(source,ready,edition,stamp,modified,etag,search_ddl,kind)
            ready.chmod(target.stat().st_mode & 0o644 if target.exists() else 0o600)
            with ready.open('rb') as f:
                os.fsync(f.fileno())
            os.replace(ready,target)
            if str(target).endswith('.v2.sqlite'):
                import subprocess
                subprocess.run([os.environ.get('SINTONAUTA_PHP','php'),'-d','memory_limit=512M',str(INCLUDES/'sn-pi-build.php'),str(INCLUDES.parent),str(target)],check=True)
            say(f'Catálogo listo. {info["official"]} fichas de Podcast Index. {target} ({target.stat().st_size/1e9:.2f} GB).')
            try:
                clear_pending(pending)
            except OSError as error:
                say(f'La copia de recuperación sigue en {pending}. {error}')

if __name__ == '__main__':
    try:
        main()
    except (OSError, sqlite3.Error, ValueError, tarfile.TarError, EOFError) as error:
        sys.exit('No se ha actualizado el catálogo. '+str(error))
