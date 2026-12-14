"""Normalización de facetas del catálogo público. Solo se ejecuta al construir la copia."""
from collections import Counter
from functools import lru_cache
import hashlib
import json
from pathlib import Path
import re
import unicodedata
from urllib.parse import urlsplit

HERE = Path(__file__).resolve().parent
LANGS = json.loads((HERE/'podcast-languages.json').read_text(encoding='utf-8'))
VALID = set(LANGS['codes'].split())
HOSTS = {
    'anchor.fm': 'Spotify for Creators', 'creators.spotify.com': 'Spotify for Creators',
    'podcasters.spotify.com': 'Spotify for Creators', 'ivoox.com': 'iVoox',
    'spreaker.com': 'Spreaker', 'podbean.com': 'Podbean', 'buzzsprout.com': 'Buzzsprout',
    'megaphone.fm': 'Megaphone', 'acast.com': 'Acast', 'libsyn.com': 'Libsyn',
    'libsynpro.com': 'Libsyn', 'soundcloud.com': 'SoundCloud', 'rss.com': 'RSS.com',
    'captivate.fm': 'Captivate', 'transistor.fm': 'Transistor', 'redcircle.com': 'RedCircle',
    'podomatic.com': 'Podomatic', 'simplecast.com': 'Simplecast', 'omny.fm': 'Omny Studio',
    'castbox.fm': 'Castbox', 'hubhopper.com': 'Hubhopper', 'rtve.es': 'RTVE Play'
}


@lru_cache(maxsize=4096)
def language(value):
    tag = str(value or '').strip().lower().replace('_', '-')
    if not re.fullmatch(r'[a-z]{2,3}(?:-[a-z0-9]{1,8})*', tag):
        return None
    base = tag.split('-')[0]
    base = LANGS['aliases'].get(base, base)
    return base if base in VALID else None


@lru_cache(maxsize=16384)
def provider(domain):
    domain = domain.lower().rstrip('.')
    while '.' in domain:
        if domain in HOSTS:
            return HOSTS[domain]
        domain = domain.partition('.')[2]
    return None


def hosting(host, url):
    known = provider(str(host or '').strip())
    if not known:
        return None
    # A custom domain or an unexplained disagreement is kept unclassified.
    try:
        feed = urlsplit(url).hostname or ''
    except ValueError:
        return None
    return known if provider(feed) == known else None


def alphabetic(title):
    title = (title or '').strip().casefold().replace('ñ', 'n~')
    return ''.join(c for c in unicodedata.normalize('NFKD', title) if not unicodedata.combining(c)) or None


def shuffle_key(value):
    # A stable permutation of the low 32 bits. ID breaks ties for larger future IDs.
    value &= 0xffffffff
    value = ((value ^ (value >> 16)) * 0x7feb352d) & 0xffffffff
    value = ((value ^ (value >> 15)) * 0x846ca68b) & 0xffffffff
    return value ^ (value >> 16)


def flag(value):
    return {'0': 0, '1': 1, 'false': 0, 'true': 1, 'no': 0, 'yes': 1,
            'clean': 0, 'explicit': 1}.get(str(value).strip().lower())


def timestamp(value, ceiling):
    return value if isinstance(value, int) and 86400 < value <= ceiling else None


def facets(db, fields, ceiling, say):
    categories = json.loads((HERE/'podcast-categories.json').read_text(encoding='utf-8'))
    names = {re.sub(r'[\s_-]+', ' ', name.lower()): (code, parent)
             for code, name, label, parent in categories}
    by_id = {str(code): (code, parent) for code, name, label, parent in categories}

    @lru_cache(maxsize=2048)
    def category(raw):
        token = str(raw or '').strip()
        if token.lower() in ('', '0', 'null', 'unknown', 'none'):
            return None
        key = re.sub(r'[\s_-]+', ' ', token.casefold())
        if key in names:
            return names[key]
        if token in by_id:
            return by_id[token]
        # Future upstream terms retain their original tag and a stable internal key.
        code = 10000 + int.from_bytes(hashlib.sha256(key.encode()).digest()[:5], 'big')
        names[key] = (code, 0)
        categories.append([code, token, token, 0])
        return code, 0

    db.executescript("""
        CREATE TABLE facets(id INTEGER PRIMARY KEY, lang TEXT, main INTEGER, newest INTEGER,
            oldest INTEGER, episodes INTEGER, host TEXT, explicit INTEGER, kind TEXT, alpha TEXT, shuffle INTEGER NOT NULL);
        CREATE TABLE catmap(id INTEGER NOT NULL, cat INTEGER NOT NULL, PRIMARY KEY(id,cat)) WITHOUT ROWID;
    """)
    wanted = ['id','title','url','language','newestItemPubdate','oldestItemPubdate','episodeCount',
              'itunesType','explicit','host'] + ['category%d' % n for n in range(1,11)]
    cols = ','.join(c if c.lower() in fields else 'NULL' for c in wanted)
    source = db.execute('select ' + cols + ' from upstream.podcasts order by id')
    counts, languages, platforms, cat_counts = Counter(), Counter(), Counter(), Counter()
    while True:
        batch = source.fetchmany(8000)
        if not batch:
            break
        rows, links = [], []
        for rid, title, url, lang, newest, oldest, episodes, kind, exp, host, *topics in batch:
            lang = language(lang)
            newest, oldest = timestamp(newest, ceiling), timestamp(oldest, ceiling)
            if newest is not None and oldest is not None and oldest > newest:
                oldest = None
            episodes = episodes if isinstance(episodes, int) and episodes > 0 else None
            kind = str(kind or '').strip().lower()
            kind = kind if kind in ('episodic', 'serial') else None
            exp, host = flag(exp), hosting(host, url)
            ids, first = set(), None
            for raw in topics:
                if not raw:
                    continue
                item = category(raw)
                if item:
                    code, parent = item
                    if first is None:
                        first = code
                    ids.add(code)
                    if parent:
                        ids.add(parent)
            links.extend((rid, code) for code in sorted(ids))
            cat_counts.update(ids)
            languages[lang] += 1
            platforms[host] += 1
            for key, value in (('newest', newest), ('oldest', oldest), ('episodes', episodes),
                               ('kind', kind), ('explicit', exp), ('category', first), ('host', host), ('language', lang)):
                if value is not None:
                    counts[key] += 1
            rows.append((rid, lang, first, newest, oldest, episodes, host, exp, kind, alphabetic(title), shuffle_key(rid)))
        db.executemany('insert into facets values(?,?,?,?,?,?,?,?,?,?,?)', rows)
        db.executemany('insert into catmap values(?,?)', links)
    say('Creando índices de categorías, fechas, plataforma, idioma y orden…')
    db.execute('create unique index catmap_category on catmap(cat,id)')
    for key in ('newest','oldest','episodes','alpha','shuffle','host','explicit','kind'):
        db.execute(f'create index facet_{key} on facets({key},id)')
    db.execute('create index facet_lang on facets(lang,id)')
    for key in ('newest','oldest','episodes','alpha','shuffle'):
        db.execute(f'create index facet_lang_{key} on facets(lang,{key},id)')
    db.execute('create index facet_activity_age on facets(newest,oldest)')
    db.execute('create index facet_archive on facets(newest,id) where episodes>=50')
    db.execute('create table categories(id integer primary key, original text not null, label text not null, parent integer, n integer not null)')
    db.executemany('insert into categories values(?,?,?,?,?)', ((*r, cat_counts[r[0]]) for r in categories))
    options = dict(languages={k:v for k,v in languages.items() if k},
                   hosts={k:v for k,v in platforms.items() if k},
                   categories=[{'id':i,'label':s,'parent':p,'n':cat_counts[i]} for i,_,s,p in categories if cat_counts[i]],
                   coverage=dict(counts))
    return options
