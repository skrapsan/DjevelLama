#!/usr/bin/env python3
"""End-to-end test against a FRESH, not yet installed site.

    python3 tests/e2e.py http://localhost:8080 [db-host] [mail-folder] [port]

The site must keep its emails as files in the mail folder, as the one in compose.yaml does.

It must have DJEVELLAMA_TEST_PROVIDER set to this computer and the port (9000 unless given), where
the test plays the part of Google and Discord.

Uses only the Python standard library. Most checks try to make hidden text leak.
"""
import subprocess, base64, email, glob, hashlib, html, http.cookiejar, http.server, json, os, re, struct, sys, threading, time, urllib.error, urllib.parse, urllib.request, zlib

BASE = sys.argv[1].rstrip('/')
DB = sys.argv[2] if len(sys.argv) > 2 else 'db'
MAIL = sys.argv[3] if len(sys.argv) > 3 else 'data/mail'
PORT = int(sys.argv[4]) if len(sys.argv) > 4 else 9000
failures = 0

def check(name, ok):
    global failures
    failures += not ok
    print('  ok  ' if ok else '  FAIL', name)

class StayHere(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, url):
        return super().redirect_request(req, fp, code, msg, headers, url) if url.startswith(BASE) else None

class Browser:
    def __init__(self):
        self.o = urllib.request.build_opener(urllib.request.ProxyHandler({}), urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()), StayHere())
        self.status, self.text, self.path = 0, '', ''
    def go(self, path, data=None, headers={}):
        url = path if path.startswith('http') else BASE + path
        body = urllib.parse.urlencode(data, doseq=True).encode() if data is not None else None
        try:
            r = self.o.open(urllib.request.Request(url, body, headers))
        except urllib.error.HTTPError as e:
            r = e
        raw = r.read()
        self.headers, self.raw = r.headers, raw
        self.status, self.text = r.status, raw.decode('utf-8', 'replace')
        self.path = r.url[len(BASE):]
        return self
    def post(self, path, page=None, **data):
        self.go(page or path)
        data['_csrf'] = re.search(r'name="_csrf" value="(\w+)"', self.text)[1]
        return self.go(path, data)
    def upload(self, path, name, content, page=None, **data):
        self.go(page or path)
        data['_csrf'] = re.search(r'name="_csrf" value="(\w+)"', self.text)[1] if 'name="_csrf"' in self.text else ''
        parts = [f'--XX\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode() for k, v in data.items()]
        parts.append(f'--XX\r\nContent-Disposition: form-data; name="image"; filename="{name}"\r\nContent-Type: image/png\r\n\r\n'.encode() + content + b'\r\n--XX--\r\n')
        try:
            r = self.o.open(urllib.request.Request(BASE + path, b''.join(parts), {'Content-Type': 'multipart/form-data; boundary=XX', 'Origin': re.match(r'https?://[^/]+', BASE)[0]}))
        except urllib.error.HTTPError as e:
            r = e
        self.status, self.text, self.path = r.status, r.read().decode(), r.url[len(BASE):]
        return self
    def field(self, name):
        return re.search(rf'name="{name}" value="([^"]*)"', self.text)[1]

PW = 'correct horse battery'
gm = Browser()
gm.go('/')
check('fresh site goes to the installer', gm.path == '/install')
gm.post('/install', db_host=DB, db_name='djevellama', db_user='djevellama', db_password='djevellama', db_prefix='dl_', username='Gunnar', password=PW)
check('installs and logs in', gm.path == '/' and 'Your campaigns' in gm.text)
check('installer is closed afterwards', Browser().go('/install').status == 404)

gm.post('/campaigns/new', name='Æsir Rising', summary='Hello', world_name='Midgård', world_id='0')
check('campaign created', gm.path == '/c/aesir-rising')
C = '/c/aesir-rising'

def note(title, body, type='location', scope='world', **kw):
    gm.post(C + '/new', title=title, body=body, type=type, scope=scope, **{'tags': '', 'aliases': '', 'properties': '', 'hash': '', **kw})
    return gm.path
inn = note('The Ålesund Inn', 'A warm [[Common Room]].\n\nOwned by [[Olga]], who fears the [[Cult of Hel]].\n\n:::secret Cellar\nCELLARTEXT leads to [[Cult of Hel]].\n\n:::secret Deeper\nDEEPTEXT\n:::\n:::\n\nThe end.', tags='tavern', properties='Region: [[Olga]]', aliases='SECRETALIAS')
cult = note('Cult of Hel', 'CULTTEXT meets at [[the ålesund inn|an inn]].', 'faction')
olga = note('Olga', 'Innkeeper.\n\n:::secret Truth\nPOLGATRUTH [[Cult of Hel]]\n:::', 'opponent')
check('notes saved', all(re.search(r'/note/[a-z0-9]{12}$', p) for p in (inn, cult, olga)))
check('duplicate title refused', gm.post(C + '/new', title='olga', body='', type='item', scope='world', tags='', aliases='', properties='', hash='').status == 422)
gm.go(cult)
check('backlinks shown to the GM', 'The Ålesund Inn</a></li>' in gm.text and 'Olga</a></li>' in gm.text)
check('case-insensitive link with a label', '>an inn</a>' in gm.text)
check('missing link offers to create', 'wikilink missing' in gm.go(inn).text)

def join(role, name):
    gm.post(C + '/invites', C + '/settings', role=role)
    link = re.search(r'value="(http[^"]+/invite/\w+)"', gm.text)[1]
    b = Browser()
    b.post(link[len(BASE):], username=name, password=PW)
    check(f'{role} joins by invite', b.path == C)
    return b
alice, bob, olav = join('player', 'Alice'), join('player', 'Bob'), join('observer', 'Olav')
ids = {n: re.search(rf'<option value="(\d+)">{n}<', gm.go(C).text)[1] for n in ('Alice', 'Bob')}

check('hidden note is 404 for a player', alice.go(inn).status == 404)
check('same page as a note that does not exist', alice.go(inn).text == alice.go(C + '/note/000000000000').text)
check('hidden notes are not listed', 'Inn' not in alice.go(C + '/type/location').text and 'Inn' not in alice.go(C).text)
for p in ('/new', '/settings', '/names', inn[len(C):] + '/edit', inn[len(C):] + '/history'):
    check(f'player cannot open {p[-8:]}', alice.go(C + p).status == 404)
def try_post(b, path, **d):
    b.go('/account'); d['_csrf'] = re.search(r'name="_csrf" value="(\w+)"', b.text)[1]
    return b.go(path, d).status
check('player cannot reveal', try_post(alice, inn + '/reveal', secret='', **{'to[]': '0'}) == 404)
check('player cannot edit', try_post(alice, inn + '/edit', title='x', type='location', body='x') == 404)
check('player cannot delete', try_post(alice, inn + '/delete') == 404)
check('players cannot open templates', alice.go(C + '/templates').status == 404 and alice.go(C + '/templates/item').status == 404 and try_post(alice, C + '/templates/item', body='x') == 404)
check('templates start as the built-in ones', 'Built in' in gm.go(C + '/templates').text and '{{What it looks like}}' in gm.go(C + '/new?type=item').text)
T = C + '/templates/item'
old = gm.go(T).field('hash')
gm.post(T, body='# Look\n{{HINTLOOK [[Cult of Hel]]}}\n\nSeen.\n\n# HINTHEAD\n{{HINTMORE}}', properties='Weight: {{HINTWEIGHT}}\nPrice: 5', tags='loot', hash=old)
check('a template can be changed', gm.path == C + '/templates' and 'Your own' in gm.text)
check('two people cannot overwrite each other', gm.post(T, body='LOST', properties='', tags='', hash=old).status == 422 and 'LOST' in gm.text and 'LOST' not in gm.go(T).text)
check('a bad property is refused', gm.post(T, body='', properties='nonsense', tags='', hash=gm.field('hash')).status == 422)
gm.go(C + '/new?type=item')
check('new notes start with it', 'HINTMORE' in gm.text and 'Price: 5' in gm.text and gm.field('tags') == 'loot')
lamp = note('Lamp', '# Look\n{{HINTLOOK [[Cult of Hel]]}}\n\nSeen.\n\n# HINTHEAD\n{{HINTMORE}}', 'item', properties='Weight: {{HINTWEIGHT}}\nPrice: 5')
check('hints are not shown, only counted', 'HINT' not in gm.go(lamp).text and 'Weight' not in gm.text and 'Seen.' in gm.text and '3 hints' in gm.text and 'HINTMORE' in gm.go(lamp + '/edit').text)
check('nor found by search or as links', 'Lamp</a>' not in gm.go(C + '/search?q=HINTMORE').text.split('<main')[1] and 'Lamp</a>' not in gm.go(cult).text.split('<aside')[1])
gm.post(lamp + '/reveal', lamp, **{'secret': '', 'to[]': '0'})
check('players see no trace of hints', 'Seen.' in alice.go(lamp).text and not re.search('HINT|hints? ', alice.text))
gm.go(T); gm.post(T, hash=gm.field('hash'), action='reset')
check('the built-in template can come back', 'Your own' not in gm.go(C + '/templates').text and '{{What it looks like}}' in gm.go(T).text)
gm.post(lamp + '/delete', lamp + '/edit')
check('player cannot preview', try_post(alice, C + '/preview', body='[[x]]') == 404)
check('player cannot invite', try_post(alice, C + '/invites', role='cogm') == 403)
check('player cannot administer', alice.go('/admin').status == 404)
check('POST without a CSRF token is refused', gm.go(inn + '/delete', {}).status == 400)

def reveal(path, secret, *to):
    gm.post(path + '/reveal', path, secret=secret, **{'to[]': list(to)})
keys = re.findall(r'name="secret" value="(\w+)"', gm.go(inn).text)
check('two secrets have keys', len(keys) == 2)
reveal(inn, '', '0')
t = alice.go(inn).text
check('revealed note is readable', alice.status == 200 and 'A warm' in t and 'The end' in t)
check('secrets stay hidden', not re.search('CELLARTEXT|Cellar|DEEPTEXT|SECRETALIAS', t))
check('links to hidden notes are plain text', 'Cult of Hel' in t and 'Cult of Hel</a>' not in t and 'missing' not in t)
check('search does not find secrets', 'No notes' in alice.go(C + '/search?q=CELLARTEXT').text and 'No notes' in alice.go(C + '/search?q=POLGATRUTH').text)
check('search finds revealed text', 'The Ålesund Inn' in alice.go(C + '/search?q=warm').text)
check('GM search finds secrets', 'The Ålesund Inn' in gm.go(C + '/search?q=CELLARTEXT').text)

reveal(cult, '', '0'); reveal(olga, '', '0')
t = alice.go(cult).text
check('backlink from public text is shown', 'The Ålesund Inn</a></li>' in t)
check('backlink that only exists in a secret is not', 'Olga</a></li>' not in t)
reveal(inn, keys[0], ids['Alice'])
check('secret revealed to Alice', 'CELLARTEXT' in alice.go(inn).text and 'DEEPTEXT' not in alice.text)
check('not to Bob', 'CELLARTEXT' not in bob.go(inn).text and 'No notes' in bob.go(C + '/search?q=CELLARTEXT').text)
check('not to the observer', olav.go(inn).status == 200 and 'CELLARTEXT' not in olav.text)
reveal(inn, keys[1], ids['Alice'], ids['Bob'])
check('nested secret needs its parent too', 'DEEPTEXT' in alice.go(inn).text and 'DEEPTEXT' not in bob.go(inn).text)

gm.post(C + '/view-as', C, **{'as': ids['Bob'], 'back': inn})
check('view as Bob', gm.path == inn and 'what Bob can see' in gm.text and 'CELLARTEXT' not in gm.text and '/edit' not in gm.text)
gm.post(C + '/view-as', C, **{'as': '', 'back': ''})

gm.go(inn + '/edit'); h, csrf = gm.field('hash'), gm.field('_csrf')
body = re.search(r'<textarea id="body"[^>]*>\n(.*?)</textarea>', gm.text, re.S)[1]
form = dict(_csrf=csrf, hash=h, title='Harbour Inn', type='location', scope='world', tags='', aliases='', properties='', body=body + '\nEDITED')
gm.go(inn + '/edit', form)
check('rename keeps the address and reveals', gm.path == inn and 'CELLARTEXT' in alice.go(inn).text and 'EDITED' in alice.text)
check('links to the old title still work', f'{inn}">an inn</a>' in gm.go(cult).text)
gm.go(inn + '/edit', form)
check('conflicting edit is refused', gm.status == 422 and 'Someone else changed' in gm.text)
rev = re.search(r'history/([\w-]+)"', gm.go(inn + '/history').text)[1]
check('earlier version is kept', 'EDITED' not in gm.go(f'{inn}/history/{rev}').text and 'CELLARTEXT' in gm.text)

gm.post(C + '/reindex', C + '/settings')
check('index rebuilds', 'Read 3 notes' in gm.text and 'DEEPTEXT' in alice.go(inn).text and 'CELLARTEXT' not in bob.go(inn).text)

rail = lambda b: re.search(r'<nav class="rail".*?</nav>', b.text, re.S)[0]
u = lambda p: p[-12:]
top = note('Topnote', 'x'); mid = note('Midnote', 'MIDTEXT', parent=u(top)); low = note('Lownote', 'x', parent=u(mid), type='item')
gm.go(low)
check('tree shows the path to a note', re.search(r'class="path".*Topnote.*Midnote', gm.text, re.S) and re.search(r'icons.svg\?v=\w+#item', rail(gm)))
check('parent lists its children', 'Midnote</a></li>' in gm.go(top).text.split('<aside>')[1])
reveal(top, '', '0'); reveal(low, '', '0')
alice.go(low)
check('hidden parent does not show', 'Lownote' in rail(alice) and 'Midnote' not in alice.text and 'class="path"' not in alice.text)
check('nor on the grandparent', 'Lownote' not in alice.go(top).text.split('<aside>')[1] and 'Midnote' not in alice.text)
check('tree respects view as', 'Midnote' not in gm.post(C + '/view-as', C, **{'as': '0', 'back': top}).text)
gm.post(C + '/view-as', C, **{'as': '', 'back': ''})
def edit(path, **kw):
    gm.go(path + '/edit')
    d = dict(title=re.search(r'name="title" value="([^"]*)"', gm.text)[1], type='location', scope='world', tags='', aliases='', properties='', body='x', parent='', hash=gm.field('hash'), _csrf=gm.field('_csrf'))
    return gm.go(path + '/edit', {**d, **kw}).status
check('cannot go under its own child', edit(top, parent=u(low)) == 422)
priv = note('Private place', 'x', scope='campaign')
check('world note cannot go under a campaign note', edit(top, parent=u(priv)) == 422)
kids = [note(t, 'x', parent=u(top)) for t in ('Kid A', 'Kid B', 'Kid C')]
order = lambda: re.findall(r'(Kid \w|Midnote)</a></li>', gm.go(top).text.split('<aside>')[1])
def move(path, **d):
    return gm.post(path + '/move', path, **{'parent': u(top), 'where': 'before', 'next': '', 'back': top, **d})
check('children start in order of title', order() == ['Kid A', 'Kid B', 'Kid C', 'Midnote'])
move(kids[2], next=u(kids[0]))
check('move before a sibling', order() == ['Kid C', 'Kid A', 'Kid B', 'Midnote'])
move(kids[0], where='end')
check('move to the end', order() == ['Kid C', 'Kid B', 'Midnote', 'Kid A'])
for _ in range(14):
    move(kids[1], next=u(kids[2])); move(kids[2], next=u(kids[1]))
check('many moves into the same gap', order() == ['Kid C', 'Kid B', 'Midnote', 'Kid A'])
move(kids[1], parent=u(kids[0]), where='in')
check('move under another note', order() == ['Kid C', 'Midnote', 'Kid A'] and 'Kid B' in gm.go(kids[0]).text.split('<aside>')[1])
check('dragging into its own branch is refused', 'cannot be placed under itself' in move(kids[0], parent=u(kids[1]), where='in').text)
check('player cannot move notes', try_post(alice, top + '/move', parent='', where='in') == 404 and 'data-move' not in alice.go(C).text)
gm.post(C + '/reindex', C + '/settings')
check('order survives a rebuild', order() == ['Kid C', 'Midnote', 'Kid A'])
check('tree survives a rebuild', 'class="path"' in gm.go(low).text)
gm.post('/navigation', low, mode='type', back=low)
check('switch to by type', gm.path == low and '/type/faction' in rail(gm) and 'Topnote' not in rail(gm))
gm.post('/navigation', low, mode='tree', back='//evil.example')
check('switch back, and only to this site', gm.path == '/' and 'Topnote' in rail(gm.go(C)))
gm.post('/visual-editor', low, visual='1')
check('the visual editor is remembered', ' data-visual>' in gm.go(C + '/new?type=item').text or ' data-visual ' in gm.text)
gm.post('/visual-editor', low, visual='0')
check('and can be turned off', ' data-visual ' not in gm.go(C + '/new?type=item').text and ' data-visual>' not in gm.text)
gm.post(mid + '/delete', mid + '/edit')
check('children move up when the parent is deleted', re.search(r'class="path".*Topnote', gm.go(low).text, re.S))
gm.post(C + '/reindex', C + '/settings')
check('also in the files', re.search(r'class="path".*Topnote', gm.go(low).text, re.S))

def png(color, size=8):
    chunk = lambda t, d: struct.pack('>I', len(d)) + t + d + struct.pack('>I', zlib.crc32(t + d))
    row = b'\0' + bytes(color) * size
    return b'\x89PNG\r\n\x1a\n' + chunk(b'IHDR', struct.pack('>IIBBBBB', size, size, 8, 2, 0, 0, 0)) + chunk(b'tEXt', b'Comment\0GPSDATA') + chunk(b'IDAT', zlib.compress(row * size)) + chunk(b'IEND', b'')
I = C + '/images'
check('upload a picture', 'Added Traitor Dúke.png' in gm.upload(I, 'Traitor Dúke.png', png((200, 0, 0)), scope='world').text)
check('same name gets a number', 'Added Traitor Dúke 2.png' in gm.upload(I, 'Traitor Dúke.PNG', png((0, 200, 0)), scope='campaign').text)
check('type is judged by content', 'Added fake.png' in gm.upload(I, 'fake.php', png((0, 0, 200)), scope='world').text)
check('script is refused', 'Only JPEG' in gm.upload(I, 'x.png', b'<?php echo 1;', scope='world').text)
check('damaged picture is refused', 'damaged' in gm.upload(I, 'x.png', png((1, 1, 1))[:-30], scope='world').text)
check('path in the name is ignored', 'Added evil.png' in gm.upload(I, '../../../evil.png', png((9, 9, 9)), scope='world').text)
pic = note('Gallery', 'Open: ![[traitor dúke.png|A portrait|right|40]]\n\n:::secret Hidden\n![[Traitor Dúke 2.png]]\n:::\n\n![[nope.png]] `![[fake.png]]`', scope='campaign')
srcs = re.findall(r'<img[^>]* src="([^"]+)"', gm.text)
srcs = [s[s.index('/c/'):] for s in srcs]
check('two pictures shown, one missing', len(srcs) == 2 and 'Missing picture: nope.png' in gm.text and 'width="40" height="40"' in gm.text)
r = gm.go(srcs[0])
check('picture is served without hidden details', r.status == 200 and r.headers['Content-Type'] == 'image/png' and r.raw.startswith(b'\x89PNG') and b'GPSDATA' not in r.raw)
check('caches must ask every time', r.headers['Cache-Control'] == 'private, no-cache' and gm.go(srcs[0], None, {'If-None-Match': r.headers['ETag']}).status == 304)
check('player cannot open pictures in a hidden note', alice.go(srcs[0]).status == 404 and alice.go(srcs[1]).status == 404)
check('player cannot open the image list', alice.go(I).status == 404 and alice.upload(I, 'a.png', png((1, 2, 3))).status == 404)
check('not logged in gets no picture', Browser().go(srcs[0]).path == '/login')
reveal(pic, '', '0')
t = alice.go(pic).text
check('revealed note shows its open picture only', srcs[0] in t and srcs[1] not in t and 'nope' not in t and 'Missing' not in t)
check('file name is not given away', 'raitor' not in t and 'raitor' not in alice.go(C + '/search?q=portrait').text and 'No notes' in alice.go(C + '/search?q=raitor').text)
check('player can open the open picture only', alice.go(srcs[0]).status == 200 and alice.go(srcs[1]).status == 404)
reveal(pic, re.findall(r'name="secret" value="(\w+)"', gm.go(pic).text)[0], ids['Alice'])
check('secret picture opens for Alice only', alice.go(srcs[1]).status == 200 and bob.go(srcs[1]).status == 404 and olav.go(srcs[1]).status == 404)
gm.post(C + '/view-as', C, **{'as': ids['Bob'], 'back': ''})
check('view as Bob covers pictures', gm.go(srcs[1]).status == 404 and gm.go(srcs[0]).status == 200)
gm.post(C + '/view-as', C, **{'as': '', 'back': ''})
check('the form for maps links to map generators', re.search(r'<div class="field" data-only="map">(?:(?!</div>).)*href="https://watabou.itch.io/" target="_blank" rel="noopener"', gm.go(C + '/new?type=map').text, re.S))
unused = re.search(r'/image/(\w{12})"><img[^>]*></a>\s*<input readonly value="!\[\[fake', gm.go(I).text)[1]
check('unused picture is closed to players', alice.go(C + '/image/' + unused).status == 404)
gm.post(C + '/reindex', C + '/settings')
check('pictures survive a rebuild', alice.go(srcs[1]).status == 200 and bob.go(srcs[1]).status == 404)
reveal(pic, '')
check('hiding the note closes its pictures', alice.go(srcs[0]).status == 404)
gm.go(pic + '/edit')
gm.go(pic + '/edit', dict(title='Gallery', type='location', scope='world', tags='', aliases='', properties='', parent='', body='![[Traitor Dúke 2.png]]', hash=gm.field('hash'), _csrf=gm.field('_csrf')))
check('picture follows a note to the world', 'data-select' in gm.go(I).text and gm.go(srcs[1]).status == 200)
moved = srcs[1][len(C):]
gm.post(C + '/image/' + srcs[0][-12:] + '/delete', I)
check('deleted picture is gone', gm.go(srcs[0]).status == 404 and 'Traitor Dúke.png' not in gm.go(I).text)

gm.upload(I, 'Coast.png', png((20, 90, 160)), scope='campaign')
cove = note('Smugglers Cove', 'COVETEXT', scope='campaign')
inn2 = note('Lantern House', 'Bright.')
chart = note('The Coast', 'Rocky.', 'map', image='Coast.png')
check('map shows its picture', re.search(r'<img src="[^"]+/image/\w{12}"', gm.text) and 'On this map' in gm.text)
sea = re.search(r'<img src="([^"]+/image/\w{12})"', gm.text)[1]; sea = sea[sea.index('/c/'):]
def pin(**d):
    gm.post(chart + '/pin', **{'note': '', 'label': '', 'x': '10', 'y': '20', **d})
    return gm
pin(note=cove[-12:], label='PIRATELABEL', x='12,5', y='30')
check('pin links to its note', gm.path == chart and 'x="12.5%"' in gm.text and cove + '"' in gm.text and 'is-hidden' in gm.text)
pin(note=inn2[-12:]); pin(label='Shipwreck'); pin(note='new', label='UNWRITTEN Reef')
check('pin for a note not written yet', 'new?title=UNWRITTEN%20Reef' in gm.text and 'is-missing' in gm.text)
check('pin needs a note or a label', pin().status == 422 and 'Choose a note or write a label' in gm.text)
check('pin needs a real note', pin(note='000000000000').status == 422)
check('hidden map and its picture are closed', alice.go(chart).status == 404 and alice.go(sea).status == 404)
reveal(chart, '', '0')
t = alice.go(chart).text
check('player sees the map and the open pin', alice.go(sea).status == 200 and 'Shipwreck' in t and 'stage' in t)
check('pins for hidden or missing notes are left out', not re.search('PIRATELABEL|Smugglers|Lantern|UNWRITTEN|is-hidden|is-missing|data-id|Edit pins|Coast.png', t) and t.count('class="pin ') == 1)
check('nor does search give them away', all('No notes' in alice.go(C + '/search?q=' + q).text for q in ('PIRATELABEL', 'Smugglers', 'UNWRITTEN')) and 'The Coast' in alice.go(C + '/search?q=Shipwreck').text)
reveal(cove, '', ids['Alice'])
check('revealing the note reveals its pin, to Alice only', 'PIRATELABEL' in alice.go(chart).text and 'PIRATELABEL' not in bob.go(chart).text and 'Smugglers' not in bob.text)
check('map is a backlink of the note', 'The Coast</a></li>' in alice.go(cove).text)
gm.post(C + '/view-as', C, **{'as': ids['Bob'], 'back': ''})
check('view as Bob covers pins', 'Shipwreck' in gm.go(chart).text and not re.search('PIRATELABEL|Edit pins', gm.text))
gm.post(C + '/view-as', C, **{'as': '', 'back': ''})
pid = re.search(r'data-id="(\w+)"[^>]*data-label="PIRATELABEL"', gm.go(chart).text)[1]
check('player cannot change pins', try_post(alice, chart + '/pin', label='x', x='1', y='1') == 404 and try_post(alice, f'{chart}/pin/{pid}', x='1', y='1') == 404 and try_post(alice, f'{chart}/pin/{pid}/delete') == 404 and alice.go(f'{chart}/pin/{pid}').status == 404)
check('moving a pin keeps its note and label', gm.post(f'{chart}/pin/{pid}', x='150', y='44.444').status == 204 and re.search(rf'data-id="{pid}"[^>]*data-label="PIRATELABEL"[^>]*><svg x="100%" y="44.44%"', gm.go(chart).text))
gm.go(chart + '/edit')
gm.go(chart + '/edit', dict(title='The Coast', type='map', scope='world', tags='', aliases='', properties='', parent='', body='Rockier.', image='Coast.png', hash=gm.field('hash'), _csrf=gm.field('_csrf')))
check('editing the text keeps the pins', gm.text.count('class="pin ') == 4 and 'Rockier' in gm.text)
gm.post(C + '/reindex', C + '/settings')
check('maps survive a rebuild', gm.go(chart).text.count('class="pin ') == 4 and 'PIRATELABEL' in alice.go(chart).text and 'PIRATELABEL' not in bob.go(chart).text)
pin(label='AMBUSHSPOT', who='chosen')
amb = re.search(r'data-id="(\w+)"[^>]*data-label="AMBUSHSPOT"', gm.text)[1]
seen = lambda b, w='AMBUSHSPOT': w in b.go(chart).text
check('hidden pin is for the GM only', 'is-hidden' in gm.text and not seen(alice) and not seen(bob) and amb not in alice.text and 'No notes' in alice.go(C + '/search?q=AMBUSHSPOT').text)
reveal(chart, amb, ids['Alice'])
check('pin revealed to Alice only', seen(alice) and not seen(bob) and not seen(olav) and 'The Coast' in alice.go(C + '/search?q=AMBUSHSPOT').text and 'No notes' in bob.go(C + '/search?q=AMBUSHSPOT').text)
gm.post(f'{chart}/pin/{amb}', x='70', y='70')
gm.post(C + '/reindex', C + '/settings')
check('it stays that way after a move and a rebuild', seen(alice) and not seen(bob) and 'x="70%"' in alice.text)
gm.post(f'{chart}/pin/{amb}', note='', label='AMBUSHSPOT', x='1', y='1', who='chosen', **{'to[]': [ids['Bob']]})
check('the pin form changes who sees it', not seen(alice) and seen(bob))
gm.post(f'{chart}/pin/{amb}', note='', label='AMBUSHSPOT', x='1', y='1', who='open')
check('an open pin is for everyone', seen(alice) and seen(olav))
gm.post(f'{chart}/pin/{amb}', note='', label='AMBUSHSPOT', x='1', y='1', who='chosen')
check('hiding it again forgets old reveals', not seen(alice) and not seen(bob))
gm.post(f'{chart}/pin/{amb}', note=cult[-12:], label='AMBUSHSPOT', x='1', y='1', who='chosen')
check('a hidden pin to a revealed note stays hidden, backlink too', alice.go(cult).status == 200 and 'The Coast</a></li>' not in alice.text and not seen(alice))
reveal(chart, amb, '0')
check('both are shown once the pin is revealed', seen(alice) and 'The Coast</a></li>' in alice.go(cult).text)
gm.post(f'{chart}/pin/{amb}', note=inn2[-12:], label='AMBUSHSPOT', x='1', y='1', who='chosen', **{'to[]': ['0']})
check('a revealed pin does not reveal a hidden note', not seen(alice) and 'Its note is hidden' in gm.text)
check('player cannot reveal a pin', try_post(alice, chart + '/reveal', secret=amb, **{'to[]': '0'}) == 404)
city = note('Harbour Town', 'Busy.', 'map', image='Coast.png')
gm.post(f'{chart}/pin/{amb}', note=city[-12:], label='', x='1', y='1', who='chosen')
up = f'{chart}#{amb}'
check('a map links to the larger map', 'Zoom out to' in gm.go(city).text and up in gm.text and f'id="{amb}"' in gm.go(chart).text)
reveal(city, '', '0')
check('not through a hidden pin', alice.go(city).status == 200 and not re.search('Zoom out to|' + amb, alice.text) and chart + '#' not in alice.text)
reveal(chart, amb, ids['Alice'])
check('through a revealed pin, for Alice only', up in alice.go(city).text and 'Zoom out to' not in bob.go(city).text and chart + '#' not in bob.text and amb not in bob.text)
reveal(chart, '')
check('not to a hidden larger map', alice.go(city).status == 200 and not re.search('Zoom out to|The Coast', alice.text) and chart not in alice.text)
reveal(chart, '', '0')
check('a note links to its pin', 'Show on map' in alice.go(cove).text and f'{chart}#{pid}' in alice.text)
gm.post(f'{city}/pin', note=chart[-12:], label='', x='9', y='9')
check('maps that show each other work', 'Zoom out to' in gm.go(chart).text and 'Zoom out to' in gm.go(city).text)
gm.post(f'{chart}/pin/{amb}/delete', f'{chart}/pin/{amb}')
gm.post(f'{chart}/pin/{pid}/delete', f'{chart}/pin/{pid}')
check('pin is removed', gm.path == chart and 'PIRATELABEL' not in gm.text and gm.text.count('class="pin ') == 3)
check('only maps have pins', gm.go(cove + '/pin').status == 404)

cal = note('Harptos', 'About the calendar.', 'calendar')
check('a new calendar asks what to start from', '12 months of 30 days' in gm.text and gm.go(cal + '/calendar').path == cal)
gm.post(cal + '/calendar/start', cal, start='own')
check('it can start from our own', gm.path == cal + '/calendar' and 'value="February"' in gm.text)
def rows(name, *rs):
    return {f'{name}[{i}][{k}]': v for i, r in enumerate(rs) for k, v in r.items()}
def setup(months, page=None, **kw):
    gm.go(cal + '/calendar')
    return gm.post(cal + '/calendar', hash=kw.pop('hash', gm.field('hash')), **{'suffix': 'DR', 'weekdays': 'Firstday\nMidday\nLastday', 'first_weekday': '1', **months, **kw})
hammer, feast, alturiak = ({'name': 'HAMMERMONTH', 'days': '30', 'was': '1'}, {'name': 'Midwinter', 'days': '1', 'kind': 'festival', 'was': '2'}, {'name': 'Alturiak', 'days': '30', 'was': '3'})
moon = rows('moons', {'name': 'SELUNEMOON', 'cycle': '30,5', 'year': '1', 'month': '1', 'day': '1'})
old = gm.field('hash')
check('a bad month is explained and nothing is lost', setup(rows('months', hammer, {'name': 'Odd', 'days': 'many'})).status == 422 and 'Days in “Odd”' in gm.text and 'value="HAMMERMONTH"' in gm.text)
setup({**rows('months', hammer, feast, alturiak), **moon})
check('calendar is saved and shown', gm.path == cal and 'HAMMERMONTH 1 DR' in gm.text and 'Midwinter' in gm.text and 'SELUNEMOON: full moon' in gm.text)
check('someone else\'s changes are not overwritten', setup(rows('months', alturiak), hash=old).status == 422 and 'Someone else changed' in gm.text)
date = lambda y, m, d: gm.post(cal + '/date', cal, year=y, month=m, day=d)
date('1492', '1', '30')
check('current date is set', '30 HAMMERMONTH 1492 DR' in gm.go(C).text and 'Next week' in gm.text)
gm.post(C + '/date', C, by='1', back=C)
check('the next day can be a festival', gm.path == C and '>Midwinter 1492 DR<' in gm.text)
gm.post(C + '/date', C, days='-31', back=C)
check('days can go back into another year', '30 Alturiak 1491 DR' in gm.text)
check('impossible dates are refused', 'does not exist' in date('1492', '2', '2').text and '30 Alturiak 1491' in gm.go(C).text)
gm.post(C + '/date', C, days='99999999999', back=C)
check('so are dates too far away', 'too far away' in gm.text and '30 Alturiak 1491' in gm.text)
gm.go(cal + '?year=x&month=99&day=-5'); far = gm.status
check('odd addresses still show a month', far == 200 and gm.go(cal + '?year=99999999&month=1').status == 200 and gm.go(cal + '?year=-5&month=2&day=1').status == 200)
leak = r'Current date|Alturiak|\b1491\b|HAMMERMONTH|SELUNEMOON|Harptos'
check('players do not see a hidden calendar or its date', alice.go(cal).status == 404 and not re.search(leak, alice.go(C).text) and 'No notes' in alice.go(C + '/search?q=SELUNEMOON').text)
reveal(cal, '', ids['Alice'])
check('a revealed calendar shows the date, to Alice only', '30 Alturiak 1491 DR' in alice.go(C).text and 'SELUNEMOON' in alice.go(cal).text and not re.search(leak, bob.go(C).text) and bob.go(cal).status == 404)
check('without the tools to change it', not re.search('Next day|Make this|Change months|/date"', alice.go(cal + '?year=1491&month=1&day=3').text) and 'Next day' not in alice.go(C).text)
check('players cannot change calendars or dates', all(x == 404 for x in (try_post(alice, C + '/date', by='1'), try_post(alice, cal + '/date', year='1', month='1', day='1'), try_post(alice, cal + '/calendar', hash='x'), try_post(alice, cal + '/calendar/start', start='own'))) and alice.go(cal + '/calendar').status == 404 and '30 Alturiak 1491' in alice.go(C).text)
def day(w, d='', m='', y=''):
    return {w + '_day': d, w + '_month': m and f'{cal[-12:]}:{m}', w + '_year': y}
def shown(b, query, cal=cal):  # the calendar alone, without the sidebar
    m = re.search(r'<section class="calendar".*?</section>', b.go(cal + '?' + query).text, re.S)
    return m[0] if m else ''
war = note('WARNOTE', 'The siege.', 'event', **day('first', '29', '1', '1491'), **day('last', '2', '3'))
check('an event can last several days', '29 HAMMERMONTH – 2 Alturiak 1491 DR, 5 days' in gm.text and 'Players see this date once you reveal' not in gm.text)
feasting = note('FEASTNOTE', 'Food.', 'event', **day('first', '', '2', '1480'), yearly='1')
check('the month shows both, also on festival days', re.search('class="event-bar of-world span-[12] goes-on is-secret"[^>]*title="WARNOTE"', shown(gm, 'year=1491&month=1')) and re.search('class="during of-world is-secret"[^>]*>.*?FEASTNOTE', gm.text) and re.search('class="event-bar of-world span-[12] goes-back', shown(gm, 'year=1491&month=3')) and 'WARNOTE' not in shown(gm, 'year=1492&month=1') and 'FEASTNOTE' in shown(gm, 'year=1492&month=1'))
check('but not before the first year', 'FEASTNOTE' not in shown(gm, 'year=1479&month=1') and 'FEASTNOTE' in shown(gm, 'year=1480&month=1'))
bad = lambda **kw: gm.post(C + '/new', title='Bad date', body='KEEPME', type='event', scope='world', tags='', aliases='', properties='', hash='', **kw)
check('a last day before the first is explained', bad(**day('first', '5', '1', '1491'), **day('last', '4')).status == 422 and 'The last day is before' in gm.text and 'KEEPME' in gm.text and re.search(r'name="first_day" value="5"', gm.text))
check('so are days that do not exist', all(bad(**day('first', *d)).status == 422 for d in (('31', '1', '1491'), ('x', '1', '1'), ('1', '', '1'), ('1', '9', '1'), ('1', '1', ''))) and bad(first_day='1', first_month='nonsense', first_year='1').status == 422)
check('nor can something longer than a year repeat', bad(**day('first', '1', '1', '1491'), **day('last', '1', '1', '1492'), yearly='1').status == 422)
gm.go(f'{C}/new?type=event&calendar={cal[-12:]}&date=1491-3-7')
check('adding an event on a day fills in the date', 'name="first_day" value="7"' in gm.text and f'value="{cal[-12:]}:3" selected' in gm.text)
gm.go(C + '/new?type=session')
check('a new session starts on the current date', 'name="first_day" value="30"' in gm.text and 'name="first_year" value="1491"' in gm.text)
game = note('GAMENOTE', 'We fought.', 'session', 'campaign', **day('first', '30', '3', '1491'), **day('last', '3', '1', '1492'), played='2026-12-20', move_today='1')
check('a session has a real date, and moves the current date', 'Played 20 December 2026' in gm.text and '30 Alturiak 1491 DR – 3 HAMMERMONTH 1492 DR, 4 days' in gm.text and '3 HAMMERMONTH 1492 DR' in gm.go(C).text)
check('what happens today is on the front page', re.search('class="on-day".*GAMENOTE', gm.text))
check('a bad real date is refused', gm.post(C + '/new', title='Bad played', body='', type='session', scope='campaign', tags='', aliases='', properties='', hash='', played='2026-02-30').status == 422)
events = 'WARNOTE|FEASTNOTE|GAMENOTE'
months = lambda b: ''.join(b.go(cal + f'?year={y}&month={m}&day=1').text for y in (1491, 1492) for m in (1, 2, 3)) + b.go(C).text
check('players do not see hidden events', not re.search(events, months(alice)) and 'is-secret' not in alice.text)
reveal(war, '', ids['Alice']); reveal(game, '', ids['Bob'])
seen_by = months(alice)
check('Alice sees the revealed event only', 'WARNOTE' in shown(alice, 'year=1491&month=1') and not re.search('FEASTNOTE|GAMENOTE|is-secret|Add an event', seen_by) and '29 HAMMERMONTH – 2 Alturiak' in alice.go(war).text)
def part(t): return t.split('id="calendar"')[1].split('</section>')[0]
t = part(shown(gm, 'year=1491&month=1&day=30&view=week'))
check('a week shows its days and events', 'month week' in t and 'WARNOTE' in t and 'aria-current="true">Week' in t and 1 < t.count('class="to-day"') < 30 and 'rel="next"' in t and 'view=week' in re.search(r'href="([^"]*)" rel="next"', t)[1])
nxt = html.unescape(re.search(r'href="[^"?]*\?([^"#]*)#calendar" rel="next"', t)[1])
t2 = part(shown(gm, nxt))
check('the next week follows without a gap', not set(re.findall(r'class="to-day" href="([^"]*)"', t)) & set(re.findall(r'class="to-day" href="([^"]*)"', t2)) and html.unescape(re.search(r'href="[^"?]*\?([^"#]*)#calendar" rel="prev"', t2)[1]).replace('view=week', 'view=day') in html.unescape(t))
t = part(shown(gm, 'year=1491&month=1&day=30&view=day'))
check('a day shows its events', 'WARNOTE' in t and '<table' not in t and 'Add an event on' in t and 'Nothing on this day' in shown(gm, 'year=1491&month=1&day=5&view=day'))
t = part(shown(gm, 'year=1491&month=3&day=30&view=day'))
check('world and campaign have their own colours', 'class="of-campaign' in t and 'GAMENOTE' in t and 'GAMENOTE' not in shown(gm, 'year=1491&month=3&day=30&view=day&only=world') and 'GAMENOTE' in shown(gm, 'year=1491&month=3&day=30&view=day&only=campaign') and 'WARNOTE' not in shown(gm, 'year=1491&month=1&day=30&view=week&only=campaign'))
check('no view shows players what is hidden', all(not re.search('FEASTNOTE|GAMENOTE|is-secret|Add an event|add-here|New event', part(shown(alice, f'year={y}&month={m}&day={d}&view={v}{o}'))) for v in ('week', 'day') for y, m, d in ((1491, 1, 30), (1491, 3, 30), (1491, 2, 1)) for o in ('', '&only=campaign', '&only=world')) and 'WARNOTE' in shown(alice, 'year=1491&month=1&day=30&view=week'))
check('odd views are the month', all(shown(gm, q) and gm.status == 200 for q in ('view=year', 'view=week&year=0&month=1', 'view=day&year=1&month=1&day=1', 'view=week&year=1&month=1&day=1', 'view[]=week', 'only[]=x&view=week')))
check('without the calendar, Bob does not see its date', 'Played 20 December 2026' in bob.go(game).text and not re.search(r'HAMMERMONTH|Alturiak|\b149[12]\b|' + cal, bob.text))
gm.go('/campaigns/new'); w1 = re.search(r'name="world_id" value="([1-9]\d*)"> Midgård', gm.text)[1]
gm.post('/campaigns/new', name='Third', summary='', world_name='', world_id=w1)
check('another campaign sees shared events, not our sessions', 'WARNOTE' in shown(gm, 'year=1491&month=1', '/c/third' + cal[len(C):]) and 'GAMENOTE' not in shown(gm, 'year=1491&month=3&day=30', '/c/third' + cal[len(C):]) and 'GAMENOTE' in shown(gm, 'year=1491&month=3'))
private = note('Private calendar', '', 'calendar', 'campaign')
gm.post(private + '/calendar/start', private, start='simple')
check('a shared note cannot use a private calendar', bad(first_day='1', first_month=private[-12:] + ':1', first_year='1').status == 422 and 'this campaign only' in gm.text)
check('both days must be in one calendar', bad(**day('first', '1', '1', '1'), last_day='2', last_month=private[-12:] + ':1', last_year='1').status == 422 and 'same calendar' in gm.text)
secret_war = note('Private event', '', 'event', 'campaign', first_day='4', first_month=private[-12:] + ':2', first_year='7')
gm.post(private + '/delete', private + '/edit')
def edit(n, title, type, scope='world', **kw):
    gm.go(n + '/edit')
    old = {f'{w}_{k}': gm.field(f'{w}_{k}') for w in ('first', 'last') for k in ('day', 'year')} | {f'{w}_month': (re.search(rf'name="{w}_month".*?</select>', gm.text)[0].split(' selected')[0].split('value="')[-1].split('"')[0] if ' selected' in re.search(rf'name="{w}_month".*?</select>', gm.text)[0] else '') for w in ('first', 'last')} if 'name="first_day"' in gm.text else {}
    return gm.post(n + '/edit', **{'title': title, 'type': type, 'scope': scope, 'tags': '', 'aliases': '', 'properties': '', 'body': 'Edited', 'hash': gm.field('hash'), **old, **kw})
check('a date in a deleted calendar is kept', 'was deleted or cannot be read' in gm.go(secret_war + '/edit').text and edit(secret_war, 'Private event', 'event', 'campaign').status == 200 and 'was deleted or cannot be read' in gm.go(secret_war + '/edit').text)
edit(war, 'WARNOTE', 'event')
check('editing the text keeps the date', '29 HAMMERMONTH – 2 Alturiak 1491 DR, 5 days' in gm.text and 'Edited' in gm.text)
def line(b, query=''):  # the timeline alone, without the sidebar
    return b.go(C + '/timeline?' + query).text.split('<main')[1]
t = line(gm)
check('the timeline is in order, with the current date', t.index('FEASTNOTE') < t.index('WARNOTE') < t.index('GAMENOTE') < t.index('id="now"') and 'Every year' in t and 'Still going on, played 20 December 2026' in t and t.index('1480 DR') < t.index('1491 DR'))
check('it can be filtered', 'WARNOTE' in line(gm, 'type=event') and 'GAMENOTE' not in gm.text.split('<main')[1])
t = line(alice)
check('Alice sees only what is revealed there', 'WARNOTE' in t and not re.search(r'FEASTNOTE|GAMENOTE|Hidden|\b1480\b|New event|value="session"', t))
check('Bob sees nothing without the calendar', not re.search(events + r'|\b1491\b|HAMMERMONTH|Harptos', line(bob)) and 'Nothing here has been revealed' in bob.text)
elf = note('ELFCAL', '', 'calendar')
gm.post(elf + '/calendar/start', elf, start='simple')
check('calendars that are not linked are named', 'Not shown' in line(gm) and 'ELFCAL' in gm.text and 'Link to another calendar' in gm.go(elf).text)
def link(n, to, page=None, **kw):
    gm.go(n + '/link')
    return gm.post(n + '/link', hash=gm.field('hash'), **{'day': '1', 'month': '1', 'year': '1', 'other_day': '1', 'other_month': to[-12:] + ':1', 'other_year': '1491', **kw})
check('a link needs days that exist', link(elf, cal, day='31').status == 422 and 'ELFCAL' in gm.text and link(elf, cal, other_month='').status == 422 and link(elf, elf).status == 422)
link(elf, cal)
check('calendars are linked by a day', gm.path == elf and '1 First 1 is the same day as 1 HAMMERMONTH 1491 DR' in gm.text and '1 HAMMERMONTH 1491 DR is the same day as 1 First 1' in gm.go(cal).text and 'Link to another calendar' not in gm.text)
check('they cannot be linked twice', link(cal, elf, other_year='1', year='1491').status == 422 and 'already linked' in gm.text)
check('events and the current date show in both', 'WARNOTE' in shown(gm, 'year=1&month=1', elf) and re.search('<li class="on-day|4 Third 1', shown(gm, '', elf)) and '29 First – 3 Second 1' in gm.go(war).text and '4 Third 1' in shown(gm, ''))
check('the timeline converts dates', '29 First – 3 Second 1, 5 days' in line(gm, 'calendar=' + elf[-12:]) and 'Not shown' not in gm.text)
check('players see no trace of a hidden calendar', not re.search('ELFCAL|Second|Third|same day|' + elf[-12:], alice.go(war).text + shown(alice, 'year=1491&month=1&day=30') + line(alice, 'calendar=' + elf[-12:]) + alice.go(C).text) and alice.go(elf).status == 404 and alice.go(cal + '/link').status == 404 and try_post(alice, cal + '/link', action='remove') == 404)
reveal(elf, '', '0')
check('once revealed, dates are converted for them too', '29 First – 3 Second 1' in alice.go(war).text and 'WARNOTE' in shown(alice, 'year=1&month=1', elf) and not re.search('GAMENOTE|FEASTNOTE|same day as', alice.text))
t = shown(bob, 'year=1&month=3', elf) + bob.go(game).text + line(bob)
check('but not from a calendar they cannot see', 'Third' in t and not re.search(r'GAMENOTE</a>|HAMMERMONTH|Harptos|\b1492\b|is-today', shown(bob, 'year=1&month=3', elf) + line(bob)) and 'Third' not in bob.go(game).text)
elf_game = note('ELFGAME', '', 'session', 'campaign', first_day='5', first_month=elf[-12:] + ':3', first_year='1', move_today='1')
check('a session in a linked calendar moves the date in the campaign\'s own', '4 HAMMERMONTH 1492 DR' in gm.go(C).text)
gm.post(elf_game + '/delete', elf_game + '/edit')
date('1491', '3', '30')
setup({**rows('months', {'name': 'Newmonth', 'days': '10', 'was': '0'}, hammer, alturiak), **moon})
check('the current date follows its month to a new place', '30 Alturiak 1491 DR' in alice.go(C).text)
check('and so do notes', '29 HAMMERMONTH – 2 Alturiak 1491 DR, 4 days' in gm.go(war).text)
check('and so do links', '1 HAMMERMONTH 1491 DR is the same day as 1 First 1' in gm.go(cal).text)
check('a note on a removed day is listed', 'FEASTNOTE' in shown(gm, '') and 'no longer exist in this calendar' in gm.text and 'Set it again' in gm.go(feasting).text and 'no longer exist' not in alice.go(cal).text)
check('and so does the full moon', re.search(r'1</a><svg[^>]*aria-label="SELUNEMOON: full moon"', gm.go(cal + '?year=1&month=2').text))
gm.go(cal + '/edit'); gm.post(cal + '/edit', title='Harptos', type='calendar', scope='world', tags='', aliases='', properties='', body='New words', hash=gm.field('hash'))
gm.post(C + '/reindex', C + '/settings')
check('dates survive a rebuild', '29 HAMMERMONTH – 2 Alturiak 1491 DR' in gm.go(war).text and 'WARNOTE' in shown(gm, 'year=1491&month=2'))
check('editing the text and a rebuild keep the calendar', 'New words' in gm.go(cal).text and 'Newmonth' in gm.text and '30 Alturiak 1491 DR' in gm.go(C).text)
setup(rows('months', {**hammer, 'was': '2'}))
check('a date in a removed month has to be set again', 'set it again' in gm.text and 'Set it again there' in gm.go(C).text and 'Current date' not in alice.go(C).text)
edit(war, 'WARNOTE', 'event', first_day='', first_month='', first_year='', last_day='', last_month='', last_year='')
check('a date can be removed', 'class="when"' not in gm.text and 'WARNOTE' not in shown(gm, 'year=1491&month=2'))
gm.go(elf + '/link'); gm.post(elf + '/link', hash=gm.field('hash'), action='remove')
check('a link can be removed', gm.path == elf and 'same day as' not in gm.text and 'Link to another calendar' in gm.text)
check('only calendars have dates', gm.go(cult + '/calendar').status == 404)

s = note('Session 1', 'SESSIONTEXT', 'session', 'campaign')
gm.go('/campaigns/new'); w = re.search(r'name="world_id" value="([1-9]\d*)"> Midgård\s*<small>Used by Æsir Rising[,<]', gm.text)[1]
check('others do not see my worlds', 'Midgård' not in alice.go('/campaigns/new').text)
check('nor can they use them', try_post(alice, '/campaigns/new', name='Theft', world_id=w) == 404)
check('a new world needs a name', gm.post('/campaigns/new', name='Second', world_name='', world_id='0').status == 422 and 'value="Second"' in gm.text)
gm.post('/campaigns/new', name='Second', summary='', world_name='', world_id=w)
check('world notes are shared', gm.go('/c/second' + cult[len(C):]).status == 200)
check('the moved picture works in the other campaign', gm.go('/c/second' + moved).status == 200)
check('a shared map brings its picture', gm.go('/c/second' + sea[len(C):]).status == 200 and 'Shipwreck' in gm.go('/c/second' + chart[len(C):]).text)
check('campaign notes are not', gm.go('/c/second' + s[len(C):]).status == 404)
check('reveals are per campaign', 'Hidden</summary>' in gm.go('/c/second' + cult[len(C):]).text)
check('non-members cannot see that a campaign exists', alice.go('/c/second').status == 404)

gm.post(C + f"/members/{ids['Bob']}", C + '/settings', role='remove')
check('removed player loses access', bob.go(C).status == 404)
# The trash
T = C + '/trash'
def in_trash(b, title, t=T):
    m = re.search(rf'<strong>{re.escape(title)}</strong>.*?action="[^"]*?(/c/[^"]+)/restore"', b.go(t).text, re.S)
    return m and m[1]
def child(parent, title, **kw):
    return note(title, title + 'TEXT', parent=parent[-12:], **kw)
count = lambda: gm.text.count('/restore"')
gm.go(T); start = count()
check('the trash has what was deleted before, but no templates', start > 0 and '<strong>location' not in gm.text)
reveal(olga, '', '0')
kid = child(olga, 'Olga junior'); own = child(olga, 'Olga secret', scope='campaign')
check('Olga is revealed before', alice.go(olga).status == 200)
gm.post(olga + '/delete', olga + '/edit')
check('deleted note is gone', gm.go(olga).status == 404 and alice.go(olga).status == 404)
o = in_trash(gm, 'Olga')
check('and is in the trash', bool(o) and 'Belonged to Midgård' in gm.text)
check('players cannot open the trash', alice.go(T).status == 404 and try_post(alice, o + '/restore') == 404 and try_post(alice, o + '/remove') == 404 and 'Trash' not in alice.go(C).text)
note('Olga', 'IMPOSTOR', 'opponent')
taken = gm.path
gm.post(o + '/restore', T)
check('a taken title gets a number', gm.path == olga and 'Olga 2</h1>' in gm.text and 'Restored as' in gm.text)
check('restored with its reveals, but not its secrets', 'Innkeeper' in alice.go(olga).text and 'POLGATRUTH' not in alice.text)
check('child notes are back under it', all(f'value="{olga[-12:]}" selected' in gm.go(p + '/edit').text for p in (kid, own)))
check('restored once', in_trash(gm, 'Olga') is None and gm.post(o + '/restore', T).status == 404)
gm.post(own + '/delete', own + '/edit')
s2 = in_trash(gm, 'Olga secret')
check("another campaign's game master does not see it", in_trash(gm, 'Olga secret', '/c/second/trash') is None and gm.post('/c/second' + s2[len(C):] + '/remove', '/c/second/trash').status == 404)
gm.post(taken + '/delete', taken + '/edit')
check('but does see what belonged to the world', bool(in_trash(gm, 'Olga', '/c/second/trash')))
gm.post(in_trash(gm, 'Olga') + '/remove', T)
check('removed for good', 'for good' in gm.text and in_trash(gm, 'Olga') is None and in_trash(gm, 'Olga secret') == s2)
pic = in_trash(gm, re.search(r'<strong>([^<]+\.(?:png|jpg))</strong>', gm.go(T).text)[1])
check('deleted pictures can be seen by the game master only', gm.go(pic).headers['Content-Type'].startswith('image/') and alice.go(pic).status == 404)
gm.post(pic + '/restore', T)
check('a picture is restored', 'Restored' in gm.text and in_trash(gm, 'Olga secret') and count() == start)
gm.post(kid + '/delete', kid + '/edit')
gm.go(T); before = count()
gm.post(T, T, ids=gm.field('ids').split()[-1])
check('emptying spares what was not on the page', count() == before - 1 > 0)
gm.post(T, T, ids=gm.go(T).field('ids'))
check('the trash can be emptied', 'trash is empty' in gm.text)
gm.post(olga + '/delete', olga + '/edit')
gm.post(C + '/reindex', C + '/settings')
check('a rebuild leaves the trash alone', gm.go(olga).status == 404 and bool(in_trash(gm, 'Olga 2')))

for p in ('/data/worlds/midgard/Factions/Cult%20of%20Hel.md', '/config/config.php', '/composer.json', '/src/App.php', '/.git/config', '/data/logs/error.log', '/migrations/001_core.sql', '/../config/config.php', '/.htaccess', '/README.md', '/compose.yaml', '/vendor/autoload.php', '/data/.gitignore', '/tests/e2e.py', '/editor/package.json'):
    b = Browser().go(p)
    check(f'not downloadable: {p}', b.status in (400, 403, 404) or (b.path == '/login' and 'CULTTEXT' not in b.text))
HOST = re.match(r'https?://[^/]+', BASE)[0]
creds = dict(username='Alice', password=PW, _csrf='stale')
b = Browser(); b.go('/login', creds, {'Origin': HOST})
check('login works from a page whose session is gone', b.status == 200 and 'Your campaigns' in b.text)
for name, h in {'other site': {'Origin': 'https://evil.example'}, 'other site, modern browser': {'Origin': HOST, 'Sec-Fetch-Site': 'cross-site'},
                'sibling subdomain': {'Sec-Fetch-Site': 'same-site'}, 'opaque origin': {'Origin': 'null'}, 'no headers': {}}.items():
    check(f'stale form refused: {name}', Browser().go('/login', creds, h).status == 400)
check('login without cookies is explained', 'Allow cookies' in Browser().go('/?login=done').text)
try:
    urllib.request.build_opener(urllib.request.ProxyHandler({})).open(BASE + '/favicon.ico')
except urllib.error.HTTPError as err:
    check('a missing file does not start a session', err.status == 404 and 'Set-Cookie' not in err.headers)

check('the visual editor is served', Browser().go('/assets/editor.js').status == 200)
check('styles are served', Browser().go('/assets/app.css').status == 200)
check('old /public addresses still work', gm.go('/public' + C).path == C and gm.go('/public').path == '/')

# Email, and new passwords for those who forgot theirs
def mails():
    return sorted(glob.glob(MAIL + '/*.eml'))
def new_mail(before):
    """The one email sent since then, as (to, subject, text), or None."""
    new = [f for f in mails() if f not in before]
    if len(new) != 1:
        return None
    m = email.message_from_file(open(new[0]))
    return m['To'], str(email.header.make_header(email.header.decode_header(m['Subject']))), m.get_payload(decode=True).decode()
def token(text, kind):
    m = re.search(rf'^{re.escape(BASE)}(/{kind}/[a-f0-9]{{48}})$', text, re.M)
    return m and m[1]
def solve(b):
    """Does the work a browser does for the bot check."""
    c = json.loads(b.go('/captcha').text)
    p = c['parameters']
    n = 0
    while True:
        key = hashlib.pbkdf2_hmac('sha256', bytes.fromhex(p['nonce']) + struct.pack('>I', n), bytes.fromhex(p['salt']), p['cost'], p['keyLength']).hex()
        if key.startswith(p['keyPrefix']):
            return base64.b64encode(json.dumps({'challenge': c, 'solution': {'counter': n, 'derivedKey': key, 'time': 1}}).encode()).decode()
        n += 1

check('without email there is no reset form', Browser().go('/forgot').status == 404 and 'administrator' in Browser().go('/login').text and 'name="email"' not in alice.go('/account').text)
check('only administrators change the email settings', try_post(alice, '/admin/email', **{'from': 'a@b.example', 'to': 'a@b.example'}) == 404)
for bad in ('x', 'a b@c.example', '"-X/tmp/x"@c.example', '-oQ/tmp@c.example', 'a@c.example\nBcc: d@e.example'):
    gm.post('/admin/email', '/admin', **{'from': bad, 'to': 'gunnar@example.com'})
check('strange senders are refused', Browser().go('/forgot').status == 404 and not mails())
gm.post('/admin/email', '/admin', **{'from': 'noreply@example.com', 'to': 'gunnar@example.com'})
test = new_mail([])
check('test email arrives', test and test[0] == 'gunnar@example.com' and BASE + '/' in test[2] and 'From: DjevelLama <noreply@example.com>' in open(mails()[0]).read())

seen = mails()
alice.post('/account/email', '/account', email='Alice@Example.com', current='wrong')
check('email needs the password', mails() == seen and 'not right' in alice.text)
alice.post('/account/email', '/account', email='Alice@Example.com', current=PW)
sent = new_mail(seen)
link = sent and token(sent[2], 'email')
check('a link to confirm is sent', bool(link) and sent[0] == 'alice@example.com' and 'Alice' in sent[2])
check('not saved before it is confirmed', '<strong>alice@example.com' not in alice.go('/account').text)
Browser().go(link); Browser().go(link)
check('opening the link changes nothing', '<strong>alice@example.com' not in alice.go('/account').text)
Browser().post(link)
check('the button confirms, also in another browser', '<strong>alice@example.com' in alice.go('/account').text and Browser().go(link).status == 404)
check('administrators see it, others do not', 'alice@example.com' in gm.go('/admin').text and 'alice@example.com' not in gm.go(C + '/settings').text)
seen = mails()
gm.post('/account/email', '/account', email='alice@example.com', current=PW)
taken = new_mail(seen)
check('an address in use is not given away', taken and token(taken[2], 'email') is None and 'on its way to alice@example.com' in gm.text)
check('log in with the email address', Browser().post('/login', username='ALICE@example.com', password=PW).path.startswith('/?login'))

x = Browser()
seen = mails()
check('no bot check, no email', x.post('/forgot', email='alice@example.com').status == 422 and x.post('/forgot', email='alice@example.com', altcha='e30=').status == 422 and mails() == seen)
stolen = solve(Browser())
check('work done for another visitor does not count', x.post('/forgot', email='alice@example.com', altcha=stolen).status == 422 and mails() == seen)
done = solve(x)
start = time.time()
x.go('/forgot', {'email': 'alice@example.com', 'altcha': done, '_csrf': re.search(r'name="_csrf" value="(\w+)"', x.go('/forgot').text)[1]}, {'Host': 'evil.example'})
known = time.time() - start
answer = x.text.replace('alice@', '')
sent = new_mail(seen)
link = sent and token(sent[2], 'reset')
# The request was made with a faked address, which must not end up in the link.
check('reset link is sent, and leads to this site', bool(link) and 'evil' not in sent[2] and sent[0] == 'alice@example.com' and 'Alice' in sent[2] and x.path == '/login')
seen = mails()
for _ in range(3):
    x.go('/forgot', {'email': 'alice@example.com', 'altcha': solve(x), '_csrf': re.search(r'name="_csrf" value="(\w+)"', x.go('/forgot').text)[1]})
check('nobody can flood an inbox', len(mails()) - len(seen) <= 1 and x.path == '/login')
seen = mails()
check('the same work counts once', x.post('/forgot', email='alice@example.com', altcha=done).status == 422 and mails() == seen)
y = Browser()
done = solve(y)
page = y.go('/forgot').text
start = time.time()
y.go('/forgot', {'email': 'nobody@example.com', 'altcha': done, '_csrf': re.search(r'name="_csrf" value="(\w+)"', page)[1]})
clean = lambda t: re.sub(r'value="\w{48}"', '', t)
check('the answer does not tell who has an account', clean(y.text.replace('nobody@', '')) == clean(answer) and mails() == seen and abs(time.time() - start - known) < .4)
check('a confirm link is not a reset link', Browser().go(link.replace('/reset/', '/email/')).status == 404)
check('short password refused, link still works', Browser().post(link, password='short').status == 422 and Browser().go(link).status == 200)
seen = mails()
check('new password chosen', Browser().post(link, password='a whole new password').path == '/login')
told = new_mail(seen)
check('and it is told by email', told and told[0] == 'alice@example.com' and 'new password' in told[2] and 'a whole new' not in told[2])
check('the link works once, and everyone is logged out', Browser().go(link).status == 404 and alice.go('/account').path == '/login')
check('old password is gone, new one works', alice.post('/login', username='Alice', password=PW).status == 422 and alice.post('/login', username='Alice', password='a whole new password').path.startswith('/?login'))
seen = mails()
alice.post('/account/email', '/account', email='', current='a whole new password', action='remove')
check('address removed, and the old one is told', '<strong>alice@' not in alice.go('/account').text and new_mail(seen)[0] == 'alice@example.com')

# Asking for an account
def ask(b=None, **kw):
    b = b or Browser()
    d = {'username': 'Dagny', 'email': 'dagny@example.com', 'password': PW, 'message': 'FRIENDTEXT <b>of Alice</b>', 'altcha': solve(b), **kw}
    return b.post('/sign-up', **d)
def requests():
    return dict(re.findall(r'<li><strong>([^<]+)</strong>.*?/admin/sign-up/(\d+)"', gm.go('/admin').text, re.S))
check('sign-up is closed at first', Browser().go('/sign-up').status == 404 and 'ask for an account' not in Browser().go('/login').text)
check('only administrators open it', try_post(alice, '/admin/sign-up', action='on') == 404)
gm.post('/admin/sign-up', '/admin', action='on')
check('an administrator without an address is asked for one', 'You have none yet' in gm.text)
check('sign-up is open', 'ask for an account' in Browser().go('/login').text and Browser().go('/sign-up').status == 200)
seen = mails()
check('sign-up needs the bot check', ask(altcha='').status == 422 and mails() == seen)
check('and a free username and a long password', ask(username='alice').status == 422 and 'taken' in ask(username='Alice').text and ask(password='short').status == 422 and mails() == seen)
d = ask()
answer = d.text
sent = new_mail(seen)
link = sent and token(sent[2], 'sign-up')
check('a link is sent, without what they wrote', bool(link) and sent[0] == 'dagny@example.com' and 'FRIENDTEXT' not in sent[2] and d.path == '/login')
check('nobody is asked before the address is confirmed', not requests() and d.post('/login', username='Dagny', password=PW).status == 422 and 'waiting' not in d.text)
gm.post('/account/email', '/account', email='gunnar@example.com', current=PW)
new = [f for f in mails() if f not in seen]
gmlink = next(filter(None, (token(email.message_from_file(open(f)).get_payload(decode=True).decode(), 'email') for f in new)))
Browser().post(gmlink)
seen = mails()
Browser().go(link)
check('opening the link changes nothing', not requests() and mails() == seen)
Browser().post(link)
told = new_mail(seen)
check('the administrator is told', told and told[0] == 'gunnar@example.com' and 'FRIENDTEXT' in told[2] and 'dagny@example.com' in told[2])
check('the request waits, with what they wrote', 'Dagny' in requests() and 'FRIENDTEXT &lt;b&gt;' in gm.text and '(1 waiting)' in gm.text and Browser().go(link).status == 404)
check('the front page tells administrators, and nobody else', '<strong>Dagny</strong> asks' in gm.go('/').text and 'Dagny' not in alice.go('/').text)
check('login explains the wait, but only with the right password', 'waiting for an administrator' in d.post('/login', username='Dagny', password=PW).text and 'waiting' not in d.post('/login', username='Dagny', password='wrong password').text and d.go('/account').path == '/login')
check('the name is kept for them', 'taken' in ask(username='dagny', email='other@example.com').text)
rid = requests()['Dagny']
check('others cannot approve', try_post(alice, f'/admin/sign-up/{rid}', action='approve') == 404)
seen = mails()
gm.post(f'/admin/sign-up/{rid}', '/admin', action='approve')
ok = new_mail(seen)
check('approved, and told by email', 'Approved Dagny' in gm.text and not requests() and ok and ok[0] == 'dagny@example.com' and 'ready' in ok[1])
check('then the notice is gone', 'for an account' not in gm.go('/').text and 'You have none yet' not in gm.go('/admin').text)
check('approved only once', 'already decided' in gm.post(f'/admin/sign-up/{rid}', '/admin', action='approve').text)
check('the new account works, with its email, and is nothing special', d.post('/login', username='dagny@example.com', password=PW).path.startswith('/?login') and d.go('/admin').status == 404 and d.go(C).status == 404)
seen = mails()
z = ask(username='Someone', email='gunnar@example.com')
sent = new_mail(seen)
check('an address in use is only told to its owner', clean(z.text.replace('gunnar@', '')) == clean(answer.replace('dagny@', '')) and sent and token(sent[2], 'sign-up') is None and 'Gunnar' in sent[2])
seen = mails()
ask(username='Spammer', email='spam@example.com')
Browser().post(token(new_mail(seen)[2], 'sign-up'))
seen = mails()
gm.post(f"/admin/sign-up/{requests()['Spammer']}", '/admin', action='decline')
check('declined, told and forgotten', not requests() and new_mail(seen)[0] == 'spam@example.com' and Browser().post('/login', username='Spammer', password=PW).status == 422)
seen = mails()
ask(username='Late', email='late@example.com')
late = token(new_mail(seen)[2], 'sign-up')
gm.post('/admin/sign-up', '/admin', action='off')
check('closed again, also for links already sent', Browser().go('/sign-up').status == 404 and Browser().go(late).status == 404)
gm.post(C + '/invites', C + '/settings', role='player')
check('invites still need no approval', Browser().post(re.search(r'value="http[^"]+(/invite/\w+)"', gm.text)[1], username='Eivor', password=PW).path == C)
gm.post('/admin/email', '/admin', action='off')
gm.post('/admin/sign-up', '/admin', action='on')
check('email can be turned off, and there is no sign-up without it', Browser().go('/forgot').status == 404 and Browser().go('/sign-up').status == 404 and 'Turn on email first' in gm.text)

# Places in other notes that could be links
castle = note('Black Ice Castle', 'Cold.', aliases='Frostkeep')
road = note('Mention Road', 'It leads to Black Ice Castle and Frostkeep.\n\n:::secret Tunnel\nUnder black ice castle.\n:::', properties='Ends at: Black Ice Castle', scope='campaign')
tale = note('Mention Tale', 'See [[Black Ice Castle]]. Frostkeep <b>&fell</b>.')
note('Mention Not', 'Black Ice Castles and `Black Ice Castle`')
M = castle + '/mentions'
def boxes(): return [(html.unescape(re.sub('<[^>]+>', '', t)).strip(), bool(c), v) for v, c, t in re.findall(r'name="link\[\]" value="([^"]+)"( checked)?> <span>(.*?)</span>', gm.go(M).text)]
b0 = boxes()
check('mentions are found by title and other names', [b[0] for b in b0] == ['It leads to Black Ice Castle and Frostkeep.', 'It leads to Black Ice Castle and Frostkeep.', 'Under black ice castle.', 'Ends at: Black Ice Castle', 'See Black Ice Castle. Frostkeep <b>&fell</b>.'])
check('the first in each note without a link is ticked', [b[1] for b in b0] == [True, False, False, False, False] and 'One note has a link already' in gm.text and 'Mention Not' not in gm.text.split('<main')[1])
check('the note links to the search', M in gm.go(castle).text and 'mentions' not in alice.go(road).text)
check('players cannot search or change', alice.go(M).status == 404 and try_post(alice, M, **{'link[]': b0[0][2]}) == 404 and d.go(M).status == 404)
def tick(*v):
    csrf = gm.go(M).field('_csrf')
    return gm.go(M, [('_csrf', csrf), *[('link[]', x) for x in v]]).text
check('nothing ticked, nothing done', 'Tick the places' in tick() and 'No links were made' in tick(b0[0][2][:-2] + '99999'))
check('chosen places become links', 'Made 3 links in one note.' in tick(b0[0][2], b0[2][2], b0[3][2]) and len(boxes()) == 2)
gm.go(road + '/edit')
check('only those are changed', 'It leads to [[Black Ice Castle]] and Frostkeep.' in gm.text and 'Under [[black ice castle]].' in gm.text and 'Ends at: [[Black Ice Castle]]' in gm.text)
check('the old version is kept', gm.go(road + '/history').text.count('/history/') >= 1 and 'Mention Road' in gm.go(castle).text)
check('a note changed since then is left alone', 'Left out “Mention Road”' in tick(b0[1][2]) and 'and Frostkeep.' in gm.go(road + '/edit').text)
reveal(road, '', '0')
check('players see no link to a hidden note', 'Black Ice Castle' in alice.go(road).text and castle not in alice.text and 'black ice castle' not in alice.text)
reveal(castle, '', '0')
check('and get it once it is revealed', castle in alice.go(road).text)
note('Frostkeep', 'Another place')
check('names that lead elsewhere are not offered', all('Frostkeep <b>' not in b[0] for b in boxes()) and '“Frostkeep”' not in gm.text)

# Pictures of people, and the list of campaigns
def face(b, name, page):
    m = re.search(r'<img class="face[^"]*" src="[^"]*(/picture/\w{24})"[^>]*>\s*(?:<div>)?(?:<strong>)?' + name + '<', b.go(page).text)
    return m and m[1]
check('without a picture there is a letter', re.search(r'<span class="face face-\d large" aria-hidden="true">A</span> <div><strong>Alice<', gm.go(C).text) and face(gm, 'Alice', C) is None)
alice.upload('/account/picture', 'me.png', b'<script>alert(1)</script>', '/account')
check('only pictures are accepted', 'Only JPEG' in alice.text)
alice.upload('/account/picture', 'me.png', png((9, 9, 9)) + b'x' * 1_000_000, '/account')
check('and only small ones', 'too large' in alice.text)
alice.upload('/account/picture', 'me.png', png((200, 10, 10)), '/account')
p = face(gm, 'Alice', C)
r = gm.go(p) if p else gm
check('others in the campaign see it', bool(p) and r.status == 200 and r.headers['Content-Type'] == 'image/png' and b'GPSDATA' not in r.raw and face(gm, 'Alice', C + '/settings') == p and alice.go(p).status == 200)
check('strangers do not', d.go('/account').status == 200 and d.go(p).status == 404 and Browser().go(p).path == '/login')
alice.upload('/account/picture', 'me.png', png((10, 200, 10)), '/account')
p2 = face(gm, 'Alice', C)
check('a new picture replaces the old one', p2 and p2 != p and gm.go(p).status == 404)
check('only administrators remove others\' pictures', try_post(alice, f"/admin/users/{ids['Alice']}/picture") == 404 and gm.go(p2).status == 200)
gm.post(f"/admin/users/{ids['Alice']}/picture", '/admin')
check('an administrator can', gm.go(p2).status == 404 and face(gm, 'Alice', C) is None)
alice.upload('/account/picture', 'me.png', png((10, 10, 200)), '/account')
alice.post('/account/picture', '/account', action='remove')
check('and you can remove your own', 'has been removed' in alice.text and face(gm, 'Alice', C) is None)
d.post('/campaigns/new', name='Dagny <i>plays</i>', summary='SUMMARYTEXT', world_name='Hidden World', world_id='0')
check('administrators see every campaign, and which are not theirs', re.search(r'<tr class="not-mine"><td>Dagny &lt;i&gt;plays&lt;/i&gt;</td>\s*<td>Hidden World</td><td>Dagny</td><td>Not part of it', gm.go('/admin').text)
      and re.search(r'<tr><td><a href="[^"]*/c/aesir-rising">Æsir Rising</a></td>', gm.text) and 'SUMMARYTEXT' not in gm.text)
check('but cannot open them', gm.go('/c/dagny-i-plays-i').status == 404 and d.go('/').text.count('/c/dagny') == 1)

# Worlds on their own
W = '/w/midgard'
def wnote(title, body='x', type='location', page=W, b=None, **kw):
    b = b or gm
    b.post(page + '/new', title=title, body=body, type=type, scope='campaign', **{'tags': '', 'aliases': '', 'properties': '', 'hash': '', **kw})
    return b.path
def on_w(path): return W + path[len(C):]
check('the owner can open the world', gm.go(W).status == 200 and '/c/aesir-rising">' in gm.text and W + '"' in gm.go(C).text and W + '"' in gm.go('/').text)
hid = note('Only In Campaign', 'CAMPAIGNTEXT ![[campaign pic.png]] [[Worldly]]', scope='campaign')
gm.upload(I, 'campaign pic.png', png((3, 3, 3)), scope='campaign')
cpic = re.search(r'/image/(\w{12})"><img[^>]*></a>\s*<input readonly value="!\[\[campaign pic', gm.go(I).text)[1]
worldly = wnote('Worldly', 'WORLDTEXT\n\n:::secret Under\nWORLDSECRET\n:::\n\n[[Only In Campaign]]')
check('a note made there belongs to the world', worldly.startswith(W + '/note/') and 'shared by every campaign' in gm.go(C + worldly[len(W):]).text)
check('it is hidden from players', alice.go(C + worldly[len(W):]).status == 404 and 'Worldly' not in alice.go(C).text)
pages = ['', '/search?q=CAMPAIGNTEXT', '/type/location', '/names', '/images', '/trash', '/timeline', '/new', worldly[len(W):], worldly[len(W):] + '/mentions']
seen = [p for p in pages if gm.go(W + p).status != 200 or hid[-12:] in gm.text or '"Only In Campaign"' in gm.text or 'campaign pic' in gm.text or 'CAMPAIGNTEXT</' in gm.text]
check(f'notes and pictures of campaigns are not there {seen}', seen == [] and gm.go(on_w(hid)).status == 404 and gm.go(W + '/image/' + cpic).status == 404 and gm.go(C + '/image/' + cpic).status == 200)
check('what belongs to campaigns cannot be done there', all(try_post(gm, W + p, **{'to[]': '0', 'secret': '', 'as': '0', 'by': '1', 'role': 'player'}) == 404 for p in ('/view-as', '/date', '/invites', worldly[len(W):] + '/date', '/members/' + ids['Alice'])))
check('the note page leads to the campaigns', '/c/aesir-rising' + worldly[len(W):] in gm.go(worldly).text and 'Revealed to' not in gm.text and 'name="to[]"' not in gm.text and try_post(gm, worldly + '/reveal', secret='', **{'to[]': '0'}) == 200 and 'Not public' in gm.text and alice.go(C + worldly[len(W):]).status == 404)
gm.post(on_w(hid) + '/delete', W)
check('nor can their notes be deleted there', gm.go(hid).status == 200)
gm.post(hid + '/delete', hid + '/edit')
check('their trash is not shown', 'Only In Campaign' in gm.go(C + '/trash').text and 'Only In Campaign' not in gm.go(W + '/trash').text)
reveal(C + worldly[len(W):], '', '0')
wedit = worldly + '/edit'
gm.go(wedit)
gm.post(wedit, wedit, title='Worldly', body=html.unescape(re.search(r'<textarea id="body"[^>]*>\n(.*?)</textarea>', gm.text, re.S)[1]).replace('WORLDTEXT', 'NEWTEXT'), type='location', scope='world', tags='', aliases='', properties='', parent='', hash=gm.field('hash'))
check('a change there is seen in the campaign', 'NEWTEXT' in alice.go(C + worldly[len(W):]).text and 'WORLDSECRET' not in alice.text)
check('everyone else is kept out', all(b.go(W + p).status == 404 for b in (alice, bob, d) for p in ('', '/settings', '/names', '/images', worldly[len(W):], '/search?q=NEWTEXT')) and Browser().go(W).path == '/login' and try_post(alice, W + '/editors', username='Alice') == 404 and W + '"' not in alice.go(C).text)
gm.post(W + '/editors', W + '/settings', username='nobody here')
check('an editor must exist', 'Nobody else here' in gm.text)
gm.post(W + '/editors', W + '/settings', username='alice')
check('an editor can read and write the world', 'Alice can now edit' in gm.text and 'WORLDSECRET' in alice.go(worldly).text and wnote('By Alice', b=alice).startswith(W) and 'Editor, owned by Gunnar' in alice.go('/').text)
check('but nothing more in the campaign', 'WORLDSECRET' not in alice.go(C + worldly[len(W):]).text and alice.go(C + '/settings').status == 404 and 'By Alice' not in alice.go(C).text and W + '"' not in alice.text)
check('and only the owner decides who else', try_post(alice, W + '/editors', username='Bob') == 403 and try_post(alice, W + '/settings', name='Mine') == 403 and try_post(alice, W + '/editors/' + ids['Bob']) == 403 and 'Add an editor' not in alice.go(W + '/settings').text)
alice.post(W + '/editors/' + ids['Alice'], W + '/settings')
check('an editor can leave', 'no longer an editor' in alice.text and alice.go(W).status == 404)
gm.post(W + '/editors', W + '/settings', username='Alice'); gm.post(W + '/editors/' + ids['Alice'], W + '/settings')
check('or be removed', 'can no longer edit' in gm.text and alice.go(W).status == 404)
gm.post(W + '/settings', W + '/settings', name='Midgård <2>')
check('a world can be renamed', 'Midgård &lt;2&gt;' in gm.go(W).text and gm.go(C).status == 200)
gm.post(W + '/settings', W + '/settings', name='Midgård')
wmap = wnote('World Map', type='map', image='fake.png')
cmap = C + wmap[len(W):]
gm.post(cmap + '/pin', cmap + '/pin', note='', label='PINONE', x='10', y='10', who='chosen', **{'to[]': '0'})
pin_id = re.search(r'id="(p[0-9a-f]{6})"', gm.go(cmap).text)[1]
reveal(cmap, '', '0')
gm.post(f'{wmap}/pin/{pin_id}', f'{wmap}/pin/{pin_id}', note='', label='PINTWO', x='20', y='10', who='chosen')
check('changing a pin in the world keeps who can see it', 'PINTWO' in alice.go(cmap).text and 'PINTWO' in gm.go(wmap).text and 'The whole party' not in gm.go(f'{wmap}/pin/{pin_id}').text)
wcal = wnote('World Calendar', '', 'calendar')
gm.post(wcal + '/calendar/start', wcal, start='simple')
check('calendars work without a current date', gm.go(wcal + '?year=3&month=2&day=1').status == 200 and 'current date' not in gm.text.split('<main')[1].lower() and 'Add an event' in gm.text)
wev = wnote('World Event', type='session', first_day='1', first_month=wcal[-12:] + ':2', first_year='3', last_day='', last_month='', last_year='', move_today='1', played='')
check('and so do dates and the timeline', 'World Event' in gm.go(W + '/timeline?calendar=' + wcal[-12:]).text and 'is-secret' not in gm.text and 'moved the current date' not in gm.go(wev).text and 'World Event' in gm.go(wcal + '?year=3&month=2').text)
gm.post(wev + '/delete', wev + '/edit')
wt = re.search(r'/trash/([\da-f-]{24})/restore"[^>]*>(?:(?!</form>).)*Restore World Event', gm.go(W + '/trash').text, re.S)[1]
gm.post(f'{W}/trash/{wt}/restore', W + '/trash')
check('trash, templates and rebuilding work there', 'World Event' in gm.go(W).text and gm.go(W + '/templates/item').status == 200 and 'notes from disk' in gm.post(W + '/reindex', W + '/settings').text and 'campaigns/' not in gm.text and 'NEWTEXT' in alice.go(C + worldly[len(W):]).text)
b2 = d.post('/worlds/new', name='')
check('a world needs a name', b2.status == 422)
d.post('/worlds/new', name='Æther')
check('a world can start without a campaign', d.path == '/w/aether' and wnote('First', b=d, page='/w/aether').startswith('/w/aether/note/') and 'Æther' in d.go('/campaigns/new').text and gm.go('/w/aether').status == 404)
check('back in the world after sorting the tree', d.post('/navigation', '/w/aether', mode='type', back='/w/aether').path == '/w/aether')

# The public wiki
P = '/wiki/midgard'
anon = Browser()
def public(path, secret='', on=True, b=None, **kw):
    (b or gm).post(path + '/reveal', path, secret=secret, **({'public': '1'} if on else {}), **kw)
def gone(b, path):
    missing = b.go('/wiki/nowhere').text
    return b.status == 404 and b.go(path).status == 404 and b.text == missing
pub = wnote('Wiki Town', 'TOWNTEXT [[Wiki Inn]] [[Wiki Secret Lair]] [[Wiki Diary]]\n\n![[wiki pic.png]]\n\n:::secret Below\nBELOWTEXT [[Wiki Inn]]\n\n:::secret Deeper\nDEEPERTEXT\n:::\n:::\n\n:::secret Other\nOTHERTEXT ![[wiki hidden.png]]\n:::', tags='coast', properties='Mayor: [[Wiki Secret Lair]]')
inn2 = wnote('Wiki Inn', 'INNTEXT [[Wiki Town]]')
lair = wnote('Wiki Secret Lair', 'LAIRTEXT [[Wiki Town]]')
diary = note('Wiki Diary', 'DIARYTEXT [[Wiki Town]] [[Wiki Secret Lair]]', scope='campaign')
gm.upload(W + '/images', 'wiki pic.png', png((9, 9, 9))); gm.upload(W + '/images', 'wiki hidden.png', png((8, 8, 8)))
pic = {n: re.search(r'/image/(\w{12})"><img[^>]*></a>\s*<input readonly value="!\[\[wiki ' + n, gm.go(W + '/images').text)[1] for n in ('pic', 'hidden')}
def pw(path): return P + path[len(W):]
off = [P, P + '/search?q=TOWNTEXT', pw(pub), P + '/image/' + pic['pic'], P + '/c/aesir-rising']
check('the wiki is off at first', all(gone(anon, p) for p in off) and 'Public wikis' not in anon.go('/login').text)
check('nobody else in the campaign gets a preview', all(gone(b, p) for b in (alice, bob) for p in off))
ks = re.findall(r'name="secret" value="(\w+)"', gm.go(pub).text)
check('three secrets have keys', len(ks) == 3)
check('the choice for everyone is apart from the party', 'name="public"' in gm.text and 'The whole party' not in gm.text and 'name="public"' in gm.go(C + pub[len(W):]).text and 'The whole party' in gm.text)
reveal(C + lair[len(W):], '', '0')
check('the whole party is not everyone', alice.go(C + lair[len(W):]).status == 200 and gm.go(P).status == 200 and 'Lair' not in gm.text and gm.go(pw(lair)).status == 404)
public(pub)
check('everyone includes the players of all campaigns', 'is-revealed' in gm.text and 'TOWNTEXT' in alice.go(C + pub[len(W):]).text and 'BELOWTEXT' not in alice.text and 'Revealed to everyone' in gm.go('/c/second' + pub[len(W):]).text)
check('each choice has its own look', 'to-everyone' in gm.go(pub).text and 'to-party' in gm.go(C + lair[len(W):]).text and not re.search('to-(everyone|party|some)', alice.go(C + pub[len(W):]).text.split('<main')[1] + alice.go(C + lair[len(W):]).text.split('<main')[1]))
check('there is a preview while it is off', 'This wiki is off' in gm.go(pw(pub)).text and 'TOWNTEXT' in gm.text and all(gone(b, p) for b in (anon, alice) for p in off))
check('only an editor turns it on', try_post(alice, W + '/wiki', on='1') == 404 and gone(anon, P))
gm.post(W + '/wiki', W + '/settings', on='1')
check('then anyone can read it', 'TOWNTEXT' in anon.go(pw(pub)).text and 'Wiki Town' in anon.go(P).text and P + '"' in Browser().go('/login').text and P + '"' in alice.go(C).text and P + '"' in alice.go('/').text)
SECRET = r'BELOWTEXT|DEEPERTEXT|OTHERTEXT|Below|Deeper|LAIRTEXT|DIARYTEXT|INNTEXT|class="secret|Gunnar|Alice|csrf|/new\\?|wiki hidden|Hidden'
t = anon.go(pw(pub)).text
check('without anything hidden', not re.search(SECRET, t) and 'Wiki Inn</a>' not in t and 'Lair</a>' not in t and 'Diary</a>' not in t and 'Linked from' not in t)
check('and search engines are told to stay away', anon.headers['X-Robots-Tag'] == 'noindex, nofollow' and 'content="noindex, nofollow"' in t and 'no-store' in anon.headers['Cache-Control'])
listed = anon.go('/wiki').text
check('all public worlds are on one page', anon.status == 200 and P + '"' in listed and 'Log in' in listed and 'noindex' in listed)
check('only those with the wiki on', 'Second' not in listed and listed.count('class="card"') == 1 and 'Gunnar' not in listed)
check('hidden pages look like missing ones', all(gone(anon, p) for p in (pw(inn2), pw(lair), pw(diary), P + '/note/zzzzzzzzzzzz', P + '/c/aesir-rising', P + '/c/nothing', P + '/image/' + pic['hidden'], P + '/image/' + cpic)))
check('pictures follow the text', anon.go(P + '/image/' + pic['pic']).raw[:4] == b'\x89PNG' and anon.headers['X-Robots-Tag'] == 'noindex, nofollow')
check('search finds only what is public', all('/note/' not in re.sub(r'(?s)<nav class="rail".*?</nav>', '', anon.go(P + '/search?q=' + q).text) for q in ('BELOWTEXT', 'DEEPERTEXT', 'OTHERTEXT', 'LAIRTEXT', 'DIARYTEXT', 'INNTEXT')) and 'TOWNTEXT' in re.sub(r'(?s)<header.*?</header>', '', anon.go(P + '/search?q=TOWNTEXT').text) and '/note/' in anon.go(P + '/search?q=%23coast').text)
check('someone logged in sees the same wiki', re.sub('Your campaigns|Log in', '', gm.go(pw(pub)).text) == re.sub('Your campaigns|Log in', '', anon.go(pw(pub)).text))
public(pub, ks[1])
check('a secret inside a hidden one stays hidden', 'DEEPERTEXT' not in anon.go(pw(pub)).text)
public(pub, ks[0])
check('secrets are made public one by one', 'BELOWTEXT' in anon.go(pw(pub)).text and 'DEEPERTEXT' in anon.text and 'OTHERTEXT' not in anon.text and 'BELOWTEXT' in alice.go(C + pub[len(W):]).text)
public(inn2)
check('links and links back appear with the notes', 'Wiki Inn</a>' in anon.go(pw(pub)).text and 'Linked from' in anon.text and 'Wiki Town</a>' in anon.go(pw(inn2)).text)
public(diary, **{'to[]': '0'})
t = anon.go(P + '/c/aesir-rising').text
check('a campaign gets its own section', 'Wiki Diary' in t and 'Wiki Town' not in t and 'Hello' not in t and 'Æsir Rising' in anon.go(P).text and 'Wiki Diary' not in anon.text and gone(anon, pw(diary)))
t = anon.go(P + '/c/aesir-rising' + diary[len(C):]).text
check('which leads to the main part for world notes', 'DIARYTEXT' in t and f'{pw(pub)}"' in t and 'Lair</a>' not in t and anon.go(P + '/c/aesir-rising' + pub[len(W):]).path == pw(pub))
check('search looks in the sections too', '/c/aesir-rising/note/' in anon.go(P + '/search?q=DIARYTEXT').text and 'LAIRTEXT' not in anon.go(P + '/search?q=Lair').text)
check('other campaigns do not get our notes', gm.go('/c/second' + diary[len(C):]).status == 404 and 'Wiki Diary' not in gm.go('/c/second').text)
gm.post(W + '/wiki', W + '/settings', on='0')
check('off again, it is gone at once', all(gone(anon, p) for p in off + [P + '/c/aesir-rising' + diary[len(C):]]) and 'Public wikis' not in anon.go('/login').text)
gm.post(W + '/editors', W + '/settings', username='Alice')
check('an editor previews without campaigns they do not run', 'Wiki Town' in alice.go(P).text and 'Æsir Rising' not in alice.text.split('banner')[1] and gone(alice, P + '/c/aesir-rising') and 'DIARYTEXT' not in alice.go(P + '/search?q=DIARYTEXT').text.split('<main')[1].replace('“DIARYTEXT”', ''))
gm.post(W + '/editors/' + ids['Alice'], W + '/settings'); gm.post(W + '/wiki', W + '/settings', on='1')
# A game master who does not edit the world
gm.post(C + f"/members/{ids['Alice']}", C + '/settings', role='cogm')
check('a game master cannot make world notes public', 'name="public"' not in alice.go(C + lair[len(W):]).text and 'name="public"' in alice.go(diary).text and try_post(alice, C + lair[len(W):] + '/reveal', secret='', public='1') == 200 and gone(anon, pw(lair)))
alice.post(C + pub[len(W):] + '/reveal', C + pub[len(W):], secret='')
check('nor hide them', 'Everyone can see it already' in alice.text and anon.go(pw(pub)).status == 200)
mine = note('Wiki Handover', 'HANDTEXT', scope='campaign'); public(mine)
alice.go(mine + '/edit')
alice.post(mine + '/edit', mine + '/edit', title='Wiki Handover', body='HANDTEXT', type='location', scope='world', tags='', aliases='', properties='', parent='', hash=alice.field('hash'))
check('nor by giving a public note to the world', 'not revealed to everyone any more' in alice.text and gone(anon, P + mine[len(C):]) and gone(anon, P + '/c/aesir-rising' + mine[len(C):]))
mine = note('Wiki Handover 2', 'HANDTEXT', scope='campaign'); public(mine)
gm.go(mine + '/edit')
gm.post(mine + '/edit', mine + '/edit', title='Wiki Handover 2', body='HANDTEXT', type='location', scope='world', tags='', aliases='', properties='', parent='', hash=gm.field('hash'))
check('but someone who edits the world can', 'HANDTEXT' in anon.go(P + mine[len(C):]).text)
gm.post(C + f"/members/{ids['Alice']}", C + '/settings', role='player')
gm.post(W + mine[len(C):] + '/delete', W + mine[len(C):] + '/edit')
check('a deleted note leaves the wiki', gone(anon, P + mine[len(C):]) and 'Handover' not in anon.go(P).text)
gm.post(W + '/reindex', W + '/settings')
check('rebuilding the index changes nothing', 'BELOWTEXT' in anon.go(pw(pub)).text and 'OTHERTEXT' not in anon.text and 'Wiki Diary' in anon.go(P + '/c/aesir-rising').text)
public(pub, on=False)
check('and it can be hidden again', gone(anon, pw(pub)) and gone(anon, P + '/image/' + pic['pic']) and alice.go(C + pub[len(W):]).status == 404 and 'Wiki Town' not in anon.go(P).text)
check('nothing can be sent to the wiki', anon.go(P, {'a': 'b'}, {'Sec-Fetch-Site': 'same-origin'}).status == 404)

# Pictures of campaigns and worlds
def logo(b, page, tag='main'): m = re.search(r'<img class="cover" src="[^"]*(/logo/\w{24})"', b.go(page).text.split('<main')[-1] if tag == 'main' else b.go(page).text); return m and m[1]
gm.upload(W + '/picture', 'w.png', png((1, 2, 3)), W + '/settings'); wl = logo(gm, W + '/settings')
gm.upload(C + '/picture', 'c.png', png((3, 2, 1)), C + '/settings'); cl = logo(gm, C + '/settings')
check('campaigns and worlds get a picture', wl and cl and wl != cl and gm.go(wl).raw[:4] == b'\x89PNG' and wl in gm.go('/').text and cl in gm.text)
check('members see it', alice.go(cl).status == 200 and alice.go(wl).status == 200 and cl in alice.go(C).text)
check('and so does the wiki', wl in anon.go('/wiki').text and wl in anon.go(P).text and anon.go(wl).status == 200 and anon.go(cl).status == 200 and cl in anon.go(P).text)
check('only the one who runs it can change it', try_post(alice, C + '/picture', action='remove') in (403, 404) and try_post(alice, W + '/picture', action='remove') == 404 and gm.go(cl).status == 200)
gm.upload(C + '/picture', 'x.png', b'<svg onload="x"/>', C + '/settings')
check('and only to a picture', 'Only JPEG' in gm.text and gm.go(cl).status == 200)
public(diary, on=False); public(ses, on=False) if 'ses' in globals() else None
check('a campaign with nothing public keeps its picture to itself', gone(anon, cl) and alice.go(cl).status == 200 and cl not in anon.go(P).text)
public(diary)
gm.post(W + '/wiki', W + '/settings', on='0')
check('so does a world without a wiki', gone(anon, wl) and gone(anon, cl) and wl not in anon.go('/wiki').text and 'No worlds here are public' in anon.text and alice.go(wl).status == 200)
gm.post(W + '/wiki', W + '/settings', on='1')
gm.post(C + '/picture', C + '/settings', action='remove'); gm.post(W + '/picture', W + '/settings', action='remove')
check('and it can be removed', gm.go(cl).status == 404 and gm.go(wl).status == 404 and 'class="cover face-' in gm.go('/').text)

# Maps, calendars and the timeline in the wiki
def main(b, p): return b.go(p).text.split('<main')[-1]
wm = wnote('Wiki Map', 'MAPTEXT', type='map', image='wiki pic.png')
gm.post(wm + '/pin', wm + '/pin', note=inn2[-12:], label='', x='10', y='10', who='open')
gm.post(wm + '/pin', wm + '/pin', note=lair[-12:], label='LAIRPIN', x='20', y='10', who='open')
gm.post(wm + '/pin', wm + '/pin', note='', label='OPENPIN', x='30', y='10', who='open')
gm.post(wm + '/pin', wm + '/pin', note='', label='CLOSEDPIN', x='40', y='10', who='chosen')
gm.post(wm + '/pin', wm + '/pin', note='', label='CHOSENPIN', x='50', y='10', who='chosen', **{'to[]': '-1'})
check('a hidden map is not in the wiki', gone(anon, pw(wm)) and 'Show on map' not in anon.go(pw(inn2)).text and gone(anon, P + '/image/' + pic['pic']))
public(wm)
t = main(anon, pw(wm))
check('a public map shows its open pins', 'class="stage"' in t and 'OPENPIN' in t and 'CHOSENPIN' in t and f'{pw(inn2)}"' in t and anon.go(P + '/image/' + pic['pic']).status == 200)
check('and nothing of the others', not re.search('LAIRPIN|CLOSEDPIN|Lair|hidden from|data-to|data-name|Edit pins|pin-dialog|/pin|Add a pin', t) and '/note/' not in main(anon, P + '/search?q=CLOSEDPIN') and '/note/' not in main(anon, P + '/search?q=LAIRPIN'))
check('notes lead to their pin', f'{pw(wm)}#p' in anon.go(pw(inn2)).text and 'Show on map' in anon.text)
closed = re.search(r'data-id="(p\w{6})"[^>]*data-label="CLOSEDPIN"', gm.go(wm).text)[1]
chosen = re.search(r'data-id="(p\w{6})"[^>]*data-label="CHOSENPIN"', gm.text)[1]
cm = C + wm[len(W):]
gm.post(f'{cm}/pin/{closed}', f'{cm}/pin/{closed}', note='', label='CLOSEDPIN', x='40', y='10', who='chosen', **{'to[]': '0'})
check('a pin for the party is not for everyone', 'CLOSEDPIN' in alice.go(cm).text and 'CLOSEDPIN' not in anon.go(pw(wm)).text)
gm.post(f'{wm}/pin/{closed}', f'{wm}/pin/{closed}', note='', label='CLOSEDPIN', x='40', y='10', who='chosen', **{'to[]': '0'})
check('the world cannot choose the party', gm.status == 200 and 'CLOSEDPIN' in alice.go(cm).text and 'CLOSEDPIN' not in anon.go(pw(wm)).text)
public(wm, closed)
check('a pin can be shown to everyone from the map', 'CLOSEDPIN' in anon.go(pw(wm)).text)
gm.post(f'{wm}/pin/{chosen}', f'{wm}/pin/{chosen}', note='', label='CHOSENPIN', x='50', y='10', who='chosen')
check('and hidden again in its form', 'CHOSENPIN' not in anon.go(pw(wm)).text)
gm.post(f'{wm}/pin/{closed}', f'{wm}/pin/{closed}', note='', label='CLOSEDPIN', x='40', y='10', who='open')
gm.post(f'{wm}/pin/{closed}', f'{wm}/pin/{closed}', note='', label='CLOSEDPIN', x='40', y='10', who='chosen')
check('opening and hiding a pin brings nothing back', 'CLOSEDPIN' not in anon.go(pw(wm)).text and 'CLOSEDPIN' not in alice.go(cm).text)
cmapn = note('Wiki Camp Map', '', 'map', 'campaign', image='wiki pic.png')
gm.post(cmapn + '/pin', cmapn + '/pin', note=inn2[-12:], label='', x='10', y='10', who='open'); public(cmapn)
check('a campaign map leads to the main part', f'{pw(inn2)}"' in main(anon, P + '/c/aesir-rising' + cmapn[len(C):]) and 'Camp Map' not in anon.go(pw(inn2)).text)

wc = wnote('Wiki Calendar', 'CALTEXT', 'calendar'); gm.post(wc + '/calendar/start', wc, start='simple')
wc2 = wnote('Wiki Hidden Calendar', '', 'calendar'); gm.post(wc2 + '/calendar/start', wc2, start='simple')
def on(y, mo, da, cal=None): return {'first_day': str(da), 'first_month': f'{(cal or wc)[-12:]}:{mo}', 'first_year': str(y), 'last_day': '', 'last_month': '', 'last_year': ''}
ev = wnote('WEVENT', 'x', 'event', tags='feast', **on(7, 3, 4))
ev2 = wnote('WHIDDEN', 'x', 'event', tags='treason', **on(7, 3, 5))
ses = note('WSESSION', 'x', 'session', 'campaign', played='2026-11-05', move_today='1', **on(7, 3, 9))
public(ev); public(ses)
check('no dates or timeline without a public calendar', 'class="when"' not in anon.go(pw(ev)).text and gone(anon, P + '/timeline') and '/timeline"' not in anon.go(P).text and gone(anon, pw(wc)))
public(wc)
t = main(anon, pw(ev))
check('then notes have their date', 'class="when"' in t and f'{pw(wc)}?year=7&amp;month=3&amp;day=4#calendar' in t)
t = main(anon, pw(wc))
check('a calendar opens where something happens', 'WEVENT' in t and 'name="year"' in t and 'value="7"' in t)
check('and shows only what is public', not re.search('WHIDDEN|WSESSION|Current date|is-secret|hidden from|Add an event|Make this|Change months|Hidden Calendar', t))
t = main(anon, pw(wc) + '?year=7&month=3&day=9#calendar')
check('nor is the current date of a campaign there', not re.search('current date|WSESSION', t, re.I) and 'WHIDDEN' not in main(anon, pw(wc) + '?year=7&month=3&day=5'))
check('no view of a public calendar shows more', all(not re.search('WHIDDEN|WSESSION|current date|is-secret|of-campaign|/new\\?|New event', main(anon, f'{pw(wc)}?year=7&month=3&day={d}&view={v}{o}'), re.I) for d in (4, 5, 9) for v in ('week', 'day') for o in ('', '&only=campaign')) and 'WEVENT' in main(anon, pw(wc) + '?year=7&month=3&day=4&view=week'))
t = main(anon, P + '/timeline')
check('the timeline has public events', 'WEVENT' in t and not re.search('WHIDDEN|WSESSION|treason|Current date|New event|Hidden Calendar|is-secret', t) and '/timeline"' in anon.text)
check('also when asking for hidden things', not re.search('WHIDDEN|treason', main(anon, P + '/timeline?tag=treason')) and 'Hidden Calendar' not in main(anon, P + '/timeline?calendar=' + wc2[-12:]))
Q = P + '/c/aesir-rising'
t = main(anon, Q + '/timeline')
check('a campaign has its own events among those of the world', 'WSESSION' in t and 'WEVENT' in t and f'{pw(ev)}"' in t and f'{Q}{ses[len(C):]}"' in t and 'WHIDDEN' not in t)
check('without saying when it was played', not re.search('Played|2026|Current date', t) and not re.search('Played|2026|November', main(anon, Q + ses[len(C):])) and 'Played 5 November 2026' in gm.go(ses).text and f'{pw(wc)}?year=7' in anon.text)
gm.post(W + '/wiki', W + '/settings', on='0')
check('all of it is gone when the wiki is off', all(gone(anon, p) for p in (pw(wm), pw(wc), P + '/timeline', Q + '/timeline', P + '/image/' + pic['pic'])))
gm.post(W + '/wiki', W + '/settings', on='1')

# Fields for game systems
F = C + '/fields'
def system(b, page, name, to): b.post(page, page, name=name, summary='', system=to)
def stat(sys, **kw): return {f'stats[{sys}][{k.replace("_", "%20")}]': v for k, v in kw.items()}
def group(path, name, b=None):
    m = re.search(rf'<h4>{name}</h4>.*?name="secret" value="(\+\w+)"', (b or gm).go(path).text, re.S)
    return m and m[1]
bea = join('player', 'Beate'); ids['Beate'] = re.search(r'<option value="(\d+)">Beate<', gm.go(C).text)[1]
check('without a game system nothing changes', 'class="fields"' not in gm.go(C + '/new?type=opponent').text and 'Game statistics' in gm.text and 'Sort and filter' not in gm.go(C + '/type/opponent').text)
check('players cannot open the fields', all(alice.go(F + p).status == 404 and try_post(alice, F + p, name='x') == 404 for p in ('', '/dnd5e', '/dnd5e/opponent')) and gm.go(F + '/nothing').status == 404 and gm.go(F + '/dnd5e/nothing').status == 404)
check('a player cannot choose the system', try_post(alice, C + '/settings', name='x', system='pf2') == 403)
system(gm, C + '/settings', 'Æsir Rising', 'dnd5e')
check('the campaign has a system', '<option value="dnd5e" selected>' in gm.go(C + '/settings').text and 'Used by this campaign' in gm.go(F).text)
gm.go(C + '/new?type=opponent')
check('so the form has its fields', 'name="stats[dnd5e][Armor%20Class]"' in gm.text and 'Game statistics' not in gm.text.split('<textarea id="body"')[1].split('</textarea>')[0] and 'data-fields="item" hidden disabled' in gm.text and 'stats[pf2]' not in gm.text)
troll = note('Field Troll', 'TROLLTEXT', 'opponent', **stat('dnd5e', Armor_Class='15 (TROLLHIDE)', Challenge_Rating='5', Strength='18', Gear='[[Field Sword]] GEARWORD', Languages='-'))
sword = note('Field Sword', 'SWORDTEXT', 'item', **stat('dnd5e', Cost='1,500 gp', Damage='[[Field Troll|TROLLBANE]] 1d8', Charges='7 CHARGEWORD'))
rat = note('Field Rat', 'RATTEXT', 'opponent', **stat('dnd5e', Armor_Class='12', Challenge_Rating='1/8'))
t = main(gm, troll)
check('the game master sees them', all(x in t for x in ('15 (TROLLHIDE)', '<h4>Combat</h4>', '<h4>Abilities</h4>', '<dd>-</dd>', '>Field Sword</a> GEARWORD')) and t.count('class="secret is-hidden"') == 3)
check('and can change them', 'value="15 (TROLLHIDE)"' in gm.go(troll + '/edit').text)
saved = [open(f, encoding='utf8').read() for f in glob.glob(MAIL + '/../worlds/midgard/Opponents/Field Troll.md')]
check('they are in the file', not saved or "stats:\n  dnd5e:\n    'Armor Class': '15 (TROLLHIDE)'" in saved[0] or "Armor Class: '15 (TROLLHIDE)'" in saved[0])
imp = note('Field Imp', 'IMPTEXT', 'opponent')
for n in (troll, sword, rat): reveal(n, '', '0')
LEAK = r'TROLLHIDE|GEARWORD|CHARGEWORD|Armor Class|Challenge|Strength|Charges|Combat|Abilities</h4>|Hidden|secret'
check('hidden groups stay hidden when the note is revealed', all('TROLLTEXT' in (t := main(b, troll)) and not re.search(LEAK, t) for b in (alice, bea, olav)))
check('open groups come with the note', '1,500 gp' in (t := main(alice, sword)) and 'TROLLBANE</a> 1d8' in t and not re.search(LEAK, t))
def finds(b, q): return 'Field ' in b.go(C + '/search?q=' + q).text.split('<main')[1]
check('search obeys it', finds(gm, 'TROLLHIDE') and finds(gm, 'CHARGEWORD') and not any(finds(b, q) for b in (alice, olav) for q in ('TROLLHIDE', 'GEARWORD', 'CHARGEWORD')) and finds(alice, '1,500'))
check('so do backlinks', 'Field Troll</a>' not in main(alice, sword).split('Linked from')[1] and 'Field Troll</a>' in main(gm, sword).split('Linked from')[1] and 'Field Sword</a>' in main(alice, troll).split('Linked from')[1])
L = C + '/type/opponent'
check('a list offers players no hidden fields', 'Sort and filter' not in alice.go(L).text and 'Sort and filter' in alice.go(C + '/type/item').text and 'Charges' not in alice.text and 'Charges' in gm.go(C + '/type/item').text)
key = {html.unescape(n): k for k, n in re.findall(r'<option value="(~\w+)">([^<]+)<', gm.go(L).text)}
def rows_in(b, **q): return re.findall(r'</svg> (Field \w+)</a>', b.go(L + '?' + urllib.parse.urlencode({k.replace('_0', '[0]').replace('_1', '[1]'): v for k, v in q.items()})).text.split('<main')[-1])
ac, cr = key['Armor Class'], key['Challenge Rating']
check('a game master can filter', rows_in(gm, field_0=ac, from_0='13') == ['Field Troll'] and '1 of ' in gm.text and '15 (TROLLHIDE)' in gm.text and rows_in(gm, field_0=ac, from_0='12', to_0='15', field_1=cr, to_1='1/4') == ['Field Rat'] and rows_in(gm, field_0=ac, has_0='trollh') == ['Field Troll'])
check('and sort, with the empty ones last', rows_in(gm, sort=cr)== ['Field Rat', 'Field Troll', 'Field Imp'] and rows_in(gm, sort=cr, down='1') == ['Field Troll', 'Field Rat', 'Field Imp'])
both = sorted(rows_in(alice))
check('players learn nothing by asking', both == ['Field Rat', 'Field Troll'] and sorted(rows_in(alice, field_0=ac, from_0='13')) == both and rows_in(alice, sort=cr) == rows_in(alice) and rows_in(alice, sort=cr, down='1') == rows_in(alice) and not re.search('TROLLHIDE|Armor Class', alice.text))
combat = group(troll, 'Combat')
check('a player cannot reveal a group', try_post(alice, troll + '/reveal', secret=combat, **{'to[]': '0'}) == 404)
check('a made-up group cannot be revealed', try_post(gm, troll + '/reveal', secret='+00000000000') == 404 and try_post(gm, troll + '/reveal', secret=ac) == 404 and try_post(gm, troll + '/reveal', secret=group(sword, 'Magic')) == 404)
reveal(troll, combat, ids['Alice'])
check('a group is revealed to one player', 'TROLLHIDE' in (t := main(alice, troll)) and not re.search('GEARWORD|Challenge|Strength|Alice', t) and not any('TROLLHIDE' in main(b, troll) for b in (bea, olav)) and 'to-some' in main(gm, troll))
check('in that note only', '12' not in main(alice, rat).split('RATTEXT')[1].split('<aside')[0])
check('search and lists follow', finds(alice, 'TROLLHIDE') and not finds(bea, 'TROLLHIDE') and rows_in(alice, field_0=ac, from_0='1') == ['Field Troll'] and 'Challenge' not in alice.text and 'Armor Class' not in bea.go(L).text)
gm.post(C + '/view-as', C, **{'as': ids['Beate']})
check('seen as another player it is hidden', not re.search(LEAK, main(gm, troll).replace('view', '')) and 'Sort and filter' not in gm.go(L).text)
gm.post(C + '/view-as', C, **{'as': ''})
gear = group(troll, 'Abilities'); reveal(troll, gear, '0')
check('links in a revealed group count', 'Field Troll</a>' in main(bea, sword).split('Linked from')[1] and 'GEARWORD' in main(olav, troll))
reveal(troll, gear)
check('and can be hidden again', 'GEARWORD' not in main(bea, troll) and 'Field Troll</a>' not in main(bea, sword).split('Linked from')[1])

# Changing a set
def groups(page, *g, b=None, **kw):
    b = b or gm; b.go(page); d = {'hash': b.field('hash')}
    for i, (name, is_open, fields) in enumerate(g): d |= {f'group[{i}][name]': name, f'group[{i}][open]': str(int(is_open)), f'group[{i}][fields]': '\n'.join(fields)}
    return b.post(page, page, **{**d, **kw})
O = F + '/dnd5e/opponent'
gm.go(O); old = gm.field('hash')
check('names must be unique and given', all(groups(O, *g).status == 422 and say in gm.text for g, say in (([('A', 0, ['X', 'x '])], 'two fields'), ([('A', 0, ['X']), ('a', 1, ['Y'])], 'two groups'), ([('', 0, ['X'])], 'a name'))))
groups(O, ('Basics', 0, ['Challenge Rating']), ('Fight', 0, ['Armor Class']), ('Abilities', 1, ['strength', 'Mood']))
check('the set is changed', gm.path == F + '/dnd5e' and 'Mood' in gm.text and 'Changed' in gm.go(F).text and 'Mood' in gm.go(C + '/new?type=opponent').text)
check('but not by two at once', groups(O, ('A', 1, ['Armor Class']), hash=old).status == 422 and 'Someone else' in gm.text)
t = main(alice, troll)
check('an opened group is seen, a renamed one is hidden again', '<dt>strength</dt> <dd>18</dd>' in t and not re.search('TROLLHIDE|GEARWORD|Gear|not used here', t) and not finds(alice, 'TROLLHIDE') and not finds(alice, 'GEARWORD'))
t = main(gm, troll)
check('a removed field is kept for game masters', 'not used here' in t and 'GEARWORD' in t.split('not used here')[1] and 'GEARWORD' in gm.go(troll + '/edit').text)
edit(troll, 'Field Troll', 'opponent', body='TROLLTEXT', **stat('dnd5e', strength='19'))
check('saving keeps what the form left out', 'GEARWORD' in (t := main(gm, troll)) and 'TROLLHIDE' in t and '>19<' in t and '>18<' not in t)
groups(O, action='reset')
check('the ready-made fields come back', 'TROLLHIDE' in main(alice, troll) and 'strength' not in gm.go(O).text and 'Ready-made' in gm.go(F).text and '19' in main(gm, troll))
edit(troll, 'Field Troll', 'opponent', body='TROLLTEXT', **stat('dnd5e', Armor_Class='', Gear='GEARWORD'))
check('an emptied field is gone', 'TROLLHIDE' not in main(gm, troll) and not finds(gm, 'TROLLHIDE'))
rev = troll + '/edit?revision=' + re.search(r'/history/([\w-]+)', gm.go(troll + '/history').text)[1]
gm.go(rev)
check('an earlier version has its fields', 'value="15 (TROLLHIDE)"' in gm.text)
gm.post(troll + '/edit', rev, title='Field Troll', type='opponent', scope='world', body='TROLLTEXT', tags='', aliases='', properties='', parent='', hash=gm.field('hash'), **stat('dnd5e', Armor_Class='15 (TROLLHIDE)', Gear='[[Field Sword]] GEARWORD'))
check('and can be restored', 'TROLLHIDE' in main(alice, troll))
gm.post(C + '/reindex', C + '/settings')
check('rebuilding the index keeps it', finds(alice, 'TROLLHIDE') and not finds(alice, 'GEARWORD') and rows_in(gm, field_0=ac, from_0='13') == ['Field Troll'])

# One world, two systems
wid = re.search(r'name="world_id" value="(\d+)"[^>]*> Midgård', gm.go('/campaigns/new').text)[1]
gm.post('/campaigns/new', name='Second Table', summary='', world_id=wid, system='pf2'); C2 = gm.path
check('a campaign starts with a system', '<option value="pf2" selected>' in gm.go(C2 + '/settings').text)
t2 = C2 + troll[len(C):]
check('another system has its own fields', 'stats[pf2][AC]' in gm.go(t2 + '/edit').text and 'stats[dnd5e]' not in gm.text and 'TROLLHIDE' in main(gm, t2).split('not used here')[1])
gm.go(t2 + '/edit')
gm.post(t2 + '/edit', t2 + '/edit', title='Field Troll', type='opponent', scope='world', body='TROLLTEXT', tags='', aliases='', properties='', parent='', hash=gm.field('hash'), **stat('pf2', AC='22 PFWORD', Traits='[[Field Rat]]'))
check('a note holds both', 'PFWORD' in main(gm, t2) and 'TROLLHIDE' in main(gm, troll).split('not used here')[0] and 'PFWORD' in main(gm, troll).split('not used here')[1])
gm.post(C2 + '/invites', C2 + '/settings', role='player')
carl = Browser(); carl.post(re.search(r'value="http[^"]+?(/invite/\w+)"', gm.text)[1], username='Carl', password=PW)
for k in ('', group(t2, 'Defenses'), group(t2, 'Basics')): gm.post(t2 + '/reveal', t2, secret=k, **{'to[]': '0'})
check('each campaign shows its own', 'PFWORD' in main(carl, t2) and 'TROLLHIDE' not in carl.text and 'PFWORD' not in main(alice, troll) and not finds(alice, 'PFWORD') and 'Field Troll' not in main(alice, rat))
check('the world has both', all(x in gm.go(on_w(troll) + '/edit').text for x in ('stats[pf2][AC]', 'stats[dnd5e][Armor%20Class]')) and '<h3>Pathfinder 2</h3>' in main(gm, on_w(troll)))
system(gm, C + '/settings', 'Æsir Rising', 'pf2')
check('after a change of system the old fields are gone for players', not re.search('TROLLHIDE|PFWORD', main(alice, troll)) and '1,500' not in main(alice, sword) and not finds(alice, 'TROLLHIDE'))
system(gm, C + '/settings', 'Æsir Rising', 'dnd5e')
check('and come back with it', 'TROLLHIDE' in main(alice, troll))

# In the public wiki
public(on_w(troll)); public(on_w(sword))
t = main(anon, pw(on_w(troll)))
check('the wiki has no hidden fields', 'TROLLTEXT' in t and not re.search(LEAK + '|PFWORD|not used here', t) and '1,500 gp' in main(anon, pw(on_w(sword))) and not any('Field Troll' in main(anon, P + '/search?q=' + q) for q in ('TROLLHIDE', 'PFWORD', 'GEARWORD')) and 'Field Troll</a>' not in main(anon, pw(on_w(sword))).split('Linked from')[-1])
gm.post(C + f"/members/{ids['Alice']}", C + '/settings', role='cogm')
try_post(alice, troll + '/reveal', secret=combat, public='1')
check('a game master cannot publish them', 'TROLLHIDE' not in main(anon, pw(on_w(troll))))
gm.post(C + f"/members/{ids['Alice']}", C + '/settings', role='player')
public(on_w(troll), combat)
check('a public group is there for everyone', 'TROLLHIDE' in main(anon, pw(on_w(troll))) and not re.search('PFWORD|GEARWORD|Gunnar', anon.text) and 'TROLLHIDE' in main(bea, troll) and 'Field Troll' in main(anon, P + '/search?q=TROLLHIDE'))
public(on_w(troll), combat, on=False)
own = note('Field Goblin', 'GOBTEXT', 'opponent', 'campaign', **stat('dnd5e', Armor_Class='GOBWORD', Gear='GOBGEAR'))
public(own); public(own, group(own, 'Combat'))
check('also in the section of a campaign', 'GOBWORD' in main(anon, Q + own[len(C):]) and 'GOBGEAR' not in anon.text)
edit(own, 'Field Goblin', 'opponent', body='GOBTEXT')
check('a note given to the world keeps its groups', 'GOBWORD' in main(anon, pw(on_w(own))) and 'GOBGEAR' not in anon.text)
own = on_w(own); gm.post(own + '/delete', own + '/edit')
check('nothing is left in the lists of a deleted note', 'GOBWORD' not in gm.go(L + f'?field[0]={ac}').text and gone(anon, pw(own)))
back = re.search(r'Field Goblin</strong>.*?action="[^"]*?(/w/[^"]+/restore)"', gm.go(W + '/trash').text, re.S)[1]
gm.post(back, W + '/trash')
check('restored, it has its fields and reveals', 'GOBWORD' in main(anon, pw(own)) and 'GOBGEAR' in main(gm, own))

# A set of one's own
gm.post(W + '/fields', name='Home Rules', copy='')
X = gm.path; gm.go(X)
check('a world can have its own set', re.search(r'/fields/own-\w{8}$', X) and gm.text.count('No fields') == 11)
check('with a name of its own', gm.post(W + '/fields', name='pathfinder 2', copy='').status == 422 and 'already a set' in gm.text)
groups(X + '/location', ('Town <b>', 1, ['Folk & kin', 'Mood/air', '100%']), ('Rumours', 0, ['Truth']))
H = X.split('/')[-1]
system(gm, W + '/settings', 'Midgård', H)
loc = wnote('Field Town', 'FTOWN', **{f'stats[{H}][Folk%20%26%20kin]': '<i>900', f'stats[{H}][Mood%2Fair]': 'MOODWORD', f'stats[{H}][100%25]': '1', f'stats[{H}][Truth]': 'TRUTHWORD'})
t = main(gm, loc)
check('any name works, and nothing is code', '<dt>Folk &amp; kin</dt> <dd>&lt;i&gt;900</dd>' in t and 'MOODWORD' in t and '<dt>100%</dt>' in t and '<h4>Rumours</h4>' in t)
public(loc)
check('it counts in the wiki', 'MOODWORD' in main(anon, pw(loc)) and 'TRUTHWORD' not in anon.text)
check('but not in a campaign with another system', alice.go(C + loc[len(W):]).status == 200 and not re.search('MOODWORD|TRUTHWORD', alice.text))
check('a set in use cannot be deleted', gm.post(X, X, action='delete').status == 422 and 'in use' in gm.text)
check('a ready-made set cannot be', try_post(gm, F + '/dnd5e', action='delete') == 404)
gm.post(X, X, name='House Rules', hash=gm.go(X).field('hash'))
check('it can be renamed', 'House Rules' in gm.go(W + '/fields').text and 'Home Rules' not in gm.text and 'MOODWORD' in main(anon, pw(loc)))
gm.post('/campaigns/new', name='Third Table', summary='', world_id=wid, system='')
check('a new campaign starts with the system of the world', f'<option value="{H}" selected>' in gm.go(gm.path + '/settings').text)
system(gm, gm.path, 'Third Table', ''); system(gm, W + '/settings', 'Midgård', '')
check('with no campaign using it, the wiki leaves it out', 'MOODWORD' not in main(anon, pw(loc)))
gm.post(X, X, action='delete')
check('then it can be deleted, and the values are kept', 'House Rules' not in gm.go(W + '/fields').text and 'TRUTHWORD' in main(gm, loc).split('not used here')[1] and gm.go(X).status == 404)
check('another world does not have it', gm.post('/worlds/new', name='Elsewhere', system='general') and 'House Rules' not in gm.go(gm.path + '/fields').text and '<option value="general" selected>' in gm.go('/w/elsewhere/settings').text)

check('standard tags are suggested for the type', re.search(r'data-only="location" hidden>.*?>noble house</button>', gm.go(C + '/new').text.replace('\n', ' ')) and '>inn</button>' in gm.text and '>inn</button>' in gm.go(C + '/templates/location').text and '>spell</button>' not in gm.text)

# Filtering by tag
def tags_in(b, kind='faction', *tags, at=C): return re.findall(r'</svg> (Tag \w+)</a>', b.go(at + f'/type/{kind}?' + urllib.parse.urlencode([('tag[]', t) for t in tags])).text.split('<main')[-1])
def offered(b): return re.findall(r'name="tag\[\]" value="([^"]*)"', b.text)
one = note('Tag One', 'x', 'faction', tags='guild, Noble House, 1492'); two = note('Tag Two', 'x', 'faction', tags='#Guild'); three = note('Tag Three', 'x', 'faction', tags='guild, HIDDENTAG, <b>"x')
reveal(one, '', '0'); reveal(two, '', ids['Alice'])
check('a list can be filtered by tag', sorted(tags_in(gm, 'faction', 'guild')) == ['Tag One', 'Tag Three', 'Tag Two'] and ' of ' in gm.text and tags_in(gm, 'faction', 'guild', 'noble house') == ['Tag One'] and tags_in(gm, 'faction', '1492') == ['Tag One'] and 'value="1492" checked' in gm.text and tags_in(gm, 'faction', 'hiddentag', '1492') == [] and 'None of them match' in gm.text)
check('a tag is never code', '&lt;b&gt;&quot;x' in gm.text and '<b>"x' not in gm.text)
both = sorted(tags_in(alice))
check('players get the tags of what they can see', both == ['Tag One', 'Tag Two'] and offered(alice) == ['1492', 'guild', 'noble house'] and re.search(r'guild <span class="quiet">2<', alice.text, re.I) and sorted(tags_in(alice, 'faction', 'hiddentag')) == both and 'hiddentag' not in alice.text.split('<main')[1].lower())
check('and no others', tags_in(bea, 'faction', 'guild') == ['Tag One'] and re.search(r'guild <span class="quiet">1<', bea.text))
check('broken addresses do no harm', gm.go(C + '/type/faction?tag=x&field=1&from[0][a]=2&tag[a][b]=c').status == 200 and gm.go(C + '/type/faction?tag[a][b]=c&tag[]=guild').status == 200)
edit(two, 'Tag Two', 'faction', tags='guild', scope='campaign'); edit(one, 'Tag One', 'faction', tags='company')
check('the filter follows changes', tags_in(alice, 'faction', 'guild') == ['Tag Two'] and tags_in(alice, 'faction', 'company') == ['Tag One'])
gm.post(C + '/reindex', C + '/settings')
check('also after rebuilding the index', tags_in(alice, 'faction', 'company') == ['Tag One'] and tags_in(gm, 'faction', 'company', at=W) == ['Tag One'])

# Rules libraries
gm.post('/libraries/new', name='Core Rules', system='dnd5e'); R = gm.path; A = C + '/rules/' + R[3:]
check('a library is made', re.match(r'/w/core-rules$', R) is not None and 'Rules library' in gm.text and 'Core Rules' in main(gm, '/').split('Your rules libraries')[1] and 'Core Rules' not in main(gm, '/').split('Your rules libraries')[0])
check('and is not a world', 'Core Rules' not in gm.go('/campaigns/new').text and try_post(gm, '/campaigns/new', name='No', world_id=re.search(r'name="library" value="(\d+)"', gm.go(C + '/rules').text)[1], world_name='') == 404)
def rule(title, body, type='ability', page=R, b=None, **kw):
    b = b or gm; b.post(page + '/new', title=title, body=body, type=type, scope='world', **{'tags': '', 'aliases': '', 'properties': '', 'hash': '', **kw}); return b.path
def inside(path): return A + path[len(R):]
gm.upload(R + '/images', 'rune.png', png((9, 9, 200)), R + '/images')
bolt = rule('Fire Bolt', 'BOLTTEXT burns a [[Rule Ogre]] and [[Lost Rule]]. ![[rune.png]]\n\n:::secret Optional\nBOLTSECRET\n:::', tags='fire', aliases='Firebolt')
ogre = rule('Rule Ogre', 'OGRETEXT', 'opponent', **stat('dnd5e', Armor_Class='11', Challenge_Rating='2'))
check('entries are written like notes', '/note/' in bolt and '/note/' in ogre and 'Who can see this' not in gm.go(bolt).text and 'wikilink missing' in gm.text and '>Not public<' not in gm.go(ogre).text)
check('a library has no wiki', gm.go('/wiki/core-rules').status == 404 and try_post(gm, R + '/wiki', on='1') == 404 and 'ublic wiki of' not in gm.go(R).text and try_post(gm, bolt + '/reveal', secret='', public='1') == 404)
lid = re.search(r'name="library" value="(\d+)"', gm.go(C + '/rules').text)[1]
check('it is not in a campaign before it is chosen', all(gm.go(p).status == 404 for p in (A, inside(bolt), C + bolt[len(R):])) and 'Fire Bolt' not in gm.go(C + '/search?q=BOLTTEXT').text)
check('players cannot choose libraries', alice.go(C + '/rules').status in (403, 404) and try_post(alice, C + '/rules', action='add', library=lid) in (403, 404) and alice.go(R).status == 404 and alice.go(bolt).status == 404)
gm.post(C + '/rules', action='add', library=lid)
check('the game master reads it in the campaign', 'BOLTTEXT' in gm.go(inside(bolt)).text and 'Core Rules' in gm.go(C).text and 'Fire Bolt</a>' in main(gm, C + '/search?q=BOLTTEXT') and '>2</dd>' in gm.go(inside(ogre)).text)
caster = note('Caster', 'Casts [[fire bolt]] and [[Firebolt|another]] at a [[Rule Ogre]].', 'opponent'); reveal(caster, '', '0')
check('links lead to the library', gm.go(caster).text.count(inside(bolt) + '"') >= 2 and 'wikilink missing' not in main(gm, caster) and 'Caster' in main(gm, inside(bolt)).split('Linked from')[1] and 'Fire Bolt' in json.loads(gm.go(C + '/names').text)['notes'])
rune = re.search(r'/image/\w{12}', gm.go(inside(bolt)).text)[0]
def shut(b): return all(b.go(p).status == 404 for p in (A, inside(bolt), inside(ogre), A + rune, A + '/type/ability', C + bolt[len(R):], C + rune)) and 'Core Rules' not in b.go(C).text and 'BOLT' not in b.go(C + '/search?q=BOLT').text.split('<main')[1].replace('BOLT”', '') and 'rules/' not in b.go(caster).text and 'rules/' not in b.go(C + '/type/ability').text
check('players see nothing of it yet', shut(alice) and shut(bea) and shut(olav))
check('a hidden entry looks like one that does not exist', alice.go(inside(bolt)).text == alice.go(A + '/note/000000000000').text == alice.go(C + '/rules/nothing/note/000000000000').text)
reveal(inside(bolt), '', ids['Alice'])
check('an entry is revealed to one player', 'BOLTTEXT' in alice.go(inside(bolt)).text and 'BOLTSECRET' not in alice.text and 'Optional' not in alice.text and 'Rule Ogre</a>' not in alice.text and 'Lost Rule</a>' not in alice.text and alice.go(A + rune).status == 200 and shut(bea) and alice.go(inside(ogre)).status == 404)
ogres = main(alice, C + '/search?q=OGRE')
check('and so are links, lists and search', inside(bolt) in alice.go(caster).text and inside(ogre) not in alice.text and 'Opponents' not in main(alice, A) and 'Fire Bolt' in main(alice, A + '/type/ability') and 'Core Rules' in main(alice, C + '/type/ability') and 'Fire Bolt</a>' in main(alice, C + '/search?q=BOLTTEXT') and 'Rule Ogre</a>' not in ogres and 'OGRETEXT' not in ogres and 'Fire Bolt' not in main(alice, C + '/search?q=BOLTSECRET') and 'Nothing here' in main(alice, A + '/type/opponent'))
key = re.search(r'name="secret" value="(\w{6,})"', main(gm, inside(bolt)))[1]
reveal(inside(bolt), key, ids['Alice'])
check('a secret in an entry too', 'BOLTSECRET' in alice.go(inside(bolt)).text)
gm.post(C + '/rules', action='save', library=lid, **{'open[]': ['opponent', 'bogus']})
check('a type can be open to players', all('OGRETEXT' in b.go(inside(ogre)).text and 'Armor Class' not in b.text and 'Challenge' not in b.text and 'Armor' not in main(b, A + '/type/opponent') for b in (alice, bea, olav)) and bea.go(inside(bolt)).status == 404 and inside(ogre) in bea.go(caster).text and inside(bolt) not in bea.text and inside(ogre) in alice.go(inside(bolt)).text)
check('the game master is told so', 'Open to players' in gm.go(inside(ogre)).text and try_post(gm, inside(ogre) + '/reveal', secret='') == 422 and 'Revealed to the whole party' in main(gm, A + '/type/opponent'))
g = group(inside(ogre), 'Combat')
reveal(inside(ogre), g, ids['Beate'])
check('hidden fields are still revealed one by one', 'Armor Class' in bea.go(inside(ogre)).text and 'Challenge' not in bea.text and 'Armor Class' not in alice.go(inside(ogre)).text and 'Armor Class' in main(bea, A + '/type/opponent?sort=' + urllib.parse.quote(ac)) and 'Armor Class' not in main(alice, A + '/type/opponent?sort=' + urllib.parse.quote(ac)))
check('nothing in it can be changed from the campaign', all(gm.go(inside(bolt) + p).status == 404 for p in ('/edit', '/history', '/mentions', '/pin')) and all(try_post(gm, inside(bolt) + p, title='x', body='x', type='ability') == 404 for p in ('/edit', '/delete', '/move')) and try_post(gm, A + '/new', title='x', body='x', type='ability') == 404 and try_post(gm, C + bolt[len(R):] + '/edit', title='x', body='x', type='ability') == 404)
check('players cannot reveal or copy', try_post(alice, inside(bolt) + '/reveal', secret='', **{'to[]': '0'}) == 404 and try_post(alice, inside(bolt) + '/copy', scope='world') == 404)
gm.post(C + '/view-as', C, **{'as': ids['Beate'], 'back': inside(bolt)})
check('the view of a player counts there', gm.path == inside(bolt) and 'hidden from Beate' in gm.text and 'BOLTTEXT' not in gm.text and 'OGRETEXT' in gm.go(inside(ogre)).text and 'name="secret"' not in gm.text)
gm.post(C + '/view-as', C, **{'as': ''})
hers = note('Rule Ogre', 'HEROGRE', 'opponent', 'campaign')
check('the campaign comes first, but a hidden note takes no link away', hers in gm.go(caster).text and inside(ogre) not in main(gm, caster) and inside(ogre) in alice.go(caster).text and hers not in alice.text and 'Caster' not in main(gm, inside(ogre)).split('Linked from')[1] and 'Caster' in main(alice, inside(ogre)).split('Linked from')[1])
gm.post(inside(bolt) + '/copy', inside(bolt), scope='world'); copy = gm.path
check('an entry can be copied', copy.startswith(C + '/note/') and copy[-12:] != bolt[-12:] and 'BOLTTEXT' in gm.text and '#fire' in gm.text and C + '/image/' in gm.text and gm.go(re.search(re.escape(C) + r'/image/\w{12}', gm.text)[0]).status == 200 and copy in gm.go(caster).text)
check('and the copy is hidden', all(b.go(copy).status == 404 and copy not in b.go(caster).text for b in (alice, bea)) and inside(bolt) in alice.go(caster).text)
gm.post(inside(bolt) + '/copy', inside(bolt), scope='world')
check('but not twice', gm.path == inside(bolt) and 'already a note called' in gm.text)
edit(copy, 'Fire Bolt', 'ability', body='CHANGEDBOLT')
check('changing the copy leaves the library alone', 'CHANGEDBOLT' in gm.go(copy).text and 'BOLTTEXT' in gm.go(bolt).text and 'CHANGEDBOLT' not in gm.text)
gm.post(C + '/reindex', C + '/settings'); gm.post(R + '/reindex', R + '/settings')
check('rebuilding keeps it all', 'BOLTSECRET' in alice.go(inside(bolt)).text and bea.go(inside(bolt)).status == 404 and 'CHANGEDBOLT' in gm.go(copy).text)
check('the public wiki has nothing from it', 'Core Rules' not in Browser().go('/wiki').text and 'rules/' not in gm.go(P).text and 'Rule Ogre' not in gm.go(P + '/search?q=OGRETEXT').text)
bea.post('/campaigns/new', name='Hers', summary='', world_name='Her World', world_id='0'); H = bea.path
check('others cannot use it', 'Core Rules' not in bea.go(H + '/rules').text and try_post(bea, H + '/rules', action='add', library=lid) == 404 and try_post(bea, H + '/rules', action='save', library=lid) == 404 and try_post(bea, R + '/share', on='1') == 404)
gm.post(R + '/share', R + '/settings', on='1')
bea.post(H + '/rules', action='add', library=lid)
check('until it is shared', 'BOLTSECRET' in bea.go(H + inside(bolt)[len(C):]).text and 'Edit in the library' not in bea.text and bea.go(R).status == 404 and bea.go(inside(bolt)).status == 404 and bea.go(bolt + '/edit').status == 404)
gm.post(R + '/share', R + '/settings', on='0')
check('campaigns that use it keep it', bea.go(H + inside(bolt)[len(C):]).status == 200 and '2 campaigns use it' in gm.go(R + '/settings').text)
chart = rule('Rule Chart', 'CHARTTEXT', 'map', image='rune.png'); cal5 = rule('Rule Calendar', 'CALTEXT', 'calendar')
gm.post(cal5 + '/calendar/start', cal5, start='gregorian' if 'value="gregorian"' in gm.go(cal5).text else re.search(r'name="start" value="([^"]+)"|<option value="([^"]+)"', gm.text.split('calendar/start')[1]).group(1) or re.search(r'<option value="([^"]+)"', gm.text.split('calendar/start')[1])[1])
gm.post(chart + '/pin', label='OPENPIN', note='', who='open', x='10', y='10'); gm.post(chart + '/pin', label='HIDDENPIN', note='', who='chosen', x='20', y='20')
check('maps and calendars have no reveal controls in the library', 'HIDDENPIN' in gm.go(chart).text and 'name="secret"' not in gm.text and gm.go(cal5).status == 200)
reveal(inside(chart), '', '0'); reveal(inside(cal5), '', '0')
check('they can be read in the campaign', 'OPENPIN' in alice.go(inside(chart)).text and 'HIDDENPIN' not in alice.text and 'CALTEXT' in alice.go(inside(cal5)).text and 'id="calendar"' in alice.text and 'id="calendar"' in gm.go(inside(cal5)).text)
pk = re.search(r'name="secret" value="(p\w{6})"', gm.go(inside(chart)).text)[1]; reveal(inside(chart), pk, ids['Alice'])
check('and a pin revealed', 'HIDDENPIN' in alice.go(inside(chart)).text and 'HIDDENPIN' not in bea.go(inside(chart)).text)
gm.post(inside(chart) + '/copy', inside(chart), scope='campaign'); own = gm.path
check('a copied map keeps its picture and pins', 'HIDDENPIN' in gm.go(own).text and C + '/image/' in gm.text and 'only in this campaign' in gm.text and alice.go(own).status == 404)
gm.post(C + '/rules', action='remove', library=lid)
check('a campaign can stop using it', gm.go(inside(bolt)).status == 404 and alice.go(inside(bolt)).status == 404 and alice.go(A + rune).status == 404 and 'rules/' not in alice.go(caster).text)
gm.post(C + '/rules', action='add', library=lid)
check('what was revealed is remembered, and nothing is open', 'BOLTTEXT' in alice.go(inside(bolt)).text and alice.go(inside(ogre)).status == 404)
gm.post(bolt + '/delete', bolt + '/edit')
check('a deleted entry is gone', alice.go(inside(bolt)).status == 404 and inside(bolt) not in alice.go(caster).text and 'Fire Bolt' not in alice.go(A + '/type/ability').text and 'Spells' not in main(alice, A))

# Encounters
def foes(*rows): return {'foe[]': [n for _, n in rows] + [''], 'foe_count[]': [str(k) for k, _ in rows] + ['']}
def table(b, path): return [re.sub(r'\s+', ' ', re.sub('<[^>]+>', ' ', r)).strip() for r in re.findall(r'<tr>.*?</tr>', main(b, path).split('class="foes"')[1].split('</section>')[0], re.S)] if 'class="foes"' in main(b, path) else None
grunt = note('Foe Grunt', 'GRUNTBODY', 'opponent', **stat('dnd5e', XP='50', Hit_Points='7 (2d6)', Armor_Class='15'))
chief = note('Foe Chief', 'CHIEFBODY\n\n:::secret Plan\nCHIEFPLAN\n:::', 'opponent', 'campaign', **stat('dnd5e', XP='1,100'))
beast = rule('Foe Beast', 'BEASTBODY', 'opponent', **stat('dnd5e', XP='200', Hit_Points='30'))
fight = note('Foe Ambush', 'FIGHTTEXT', 'encounter', **foes((3, 'foe grunt'), (1, '[[Foe Chief]]'), (2, 'Foe Beast'), (4, 'Foe Nobody')))
check('an encounter adds up its opponents', table(gm, fight) == ['Count Name XP Hit Points', '3 Foe Grunt 50 7', '1 Foe Chief 1,100 –', '2 Foe Beast 200 30', '4 Foe Nobody – –', '10 In all 1,650 4 not counted 81 5 not counted'])
check('and links to them', all(x in main(gm, fight) for x in (grunt + '"', chief + '"', inside(beast) + '"', 'new?type=opponent&amp;title=Foe%20Nobody')) and 'Foe Ambush' in main(gm, grunt).split('Linked from')[1] and 'Foe Ambush' in main(gm, inside(beast)).split('Linked from')[1] and 'Foe Ambush</a>' in main(gm, C + '/search?q=nobody'))
for p in (fight, grunt): reveal(p, '', '0')
def knows(b): return any(re.search('class="foes"|Foe Chief|Foe Beast|Foe Nobody|1,650|Only game masters', x) for x in (main(b, fight), b.go(fight + '/print').text)) or 'Foe Ambush' in main(b, grunt) or any('Foe Ambush' in main(b, C + '/search?q=' + q) for q in ('grunt', 'nobody', 'chief'))
check('players never see the list', all('FIGHTTEXT' in main(b, fight) and not knows(b) for b in (alice, bea, olav)))
gm.post(C + '/view-as', C, **{'as': '0'})
check('nor does a game master who looks as they do', 'FIGHTTEXT' in main(gm, fight) and not knows(gm))
gm.post(C + '/view-as', C, **{'as': ''})
t = gm.go(fight + '/print').text
check('it prints with its opponents', all(t.count(x) == 1 for x in ('FIGHTTEXT', 'GRUNTBODY', 'CHIEFBODY', 'CHIEFPLAN', 'BEASTBODY', '15</dd>')) and 'name="secret"' not in t and '<form' not in t and 'secrets included' in t and 'class="rail"' not in t)
reveal(chief, '', ids['Alice'])
check('a player prints only what they can read', 'CHIEFBODY' in alice.go(chief + '/print').text and 'CHIEFPLAN' not in alice.text and 'Plan' not in alice.text and '1,100' not in alice.text and 'secrets included' not in alice.text and bea.go(chief + '/print').status == 404 and alice.go(inside(beast) + '/print').status == 404 and gm.go(inside(beast) + '/print').status == 200 and Browser().go(fight + '/print').path == '/login')
gm.go(fight + '/edit')
check('the editor has the rows', re.findall(r'name="foe\[\]" value="([^"]*)"', gm.text) == ['foe grunt', 'Foe Chief', 'Foe Beast', 'Foe Nobody', '', '', ''] and 'Foe Beast' in json.loads(gm.go(C + '/names').text)['opponents'] and 'Foe Ambush' not in json.loads(gm.text)['opponents'])
def refit(**kw): gm.go(fight + '/edit'); return gm.post(fight + '/edit', **{'title': 'Foe Ambush', 'type': 'encounter', 'scope': 'world', 'tags': '', 'aliases': '', 'properties': '', 'body': 'FIGHTTEXT', 'hash': gm.field('hash'), **kw})
check('a wrong count is refused', refit(**foes((0, 'Foe Grunt'), (2, 'Foe Beast'))).status == 422 and 'from 1 to 999' in gm.text and 'value="Foe Beast"' in gm.text)
refit(**foes((5, 'Foe Grunt')))
check('rows can be changed', table(gm, fight)[1:] == ['5 Foe Grunt 50 7', '5 In all 250 35'])
refit()
check('a form without rows keeps them', table(gm, fight)[1] == '5 Foe Grunt 50 7')
check('a player cannot change totals', try_post(alice, F + '/dnd5e', action='totals') == 404)
gm.post(F + '/dnd5e', action='totals', hash=gm.go(F + '/dnd5e').field('hash'), **{'total[]': ['Armor Class', 'Nonsense']})
check('the game master chooses what is added up', table(gm, fight) == ['Count Name Armor Class', '5 Foe Grunt 15', '5 In all 75'] and 'value="Armor Class" checked' in gm.go(F + '/dnd5e').text and 'value="XP">' in gm.text)
gm.post(F + '/dnd5e', action='totals', hash=gm.go(F + '/dnd5e').field('hash'))
check('or nothing', table(gm, fight)[0] == 'Count Name')
gm.post(C + '/reindex', C + '/settings')
check('encounters survive a rebuild', table(gm, fight)[1] == '5 Foe Grunt' and not knows(alice))
public(fight); public(grunt)
check('the wiki does not show opponents', 'FIGHTTEXT' in gm.go(pw(W + fight[len(C):])).text and 'class="foes"' not in gm.text and 'Foe Ambush' not in main(gm, pw(W + grunt[len(C):])))
refit(**foes())
check('all rows can be removed', table(gm, fight) is None and 'No opponents have been added' in gm.text)

# The initiative tracker
I = C + '/fight'
lurker = note('Ini Lurker', 'x', 'opponent', **stat('dnd5e', Hit_Points='33', Initiative='+2 (12)'))
sprite = rule('Ini Sprite', 'x', 'opponent', **stat('dnd5e', Hit_Points='19'))
brawl = note('Ini Brawl', 'x', 'encounter', **foes((2, 'Ini Lurker'), (1, 'Ini Sprite'), (1, 'Ini Stranger')))
def fighters(b=None):
    t = (b or gm).go(I).text; out = {}
    for id, k, v in re.findall(r'name="row\[(f\d+)\]\[(\w+)\]" value="([^"]*)"', t):
        if k != 'out': out.setdefault(id, {})[k] = html.unescape(v)
    for id, s in re.findall(r'name="row\[(f\d+)\]\[see\]">(.*?)</select>', t, re.S): out[id]['see'] = re.search(r'value="(\w+)" selected', s)[1]
    for id in re.findall(r'name="row\[(f\d+)\]\[out\]" value="1" checked', t): out[id]['out'] = '1'
    return out
def act(action, change={}, b=None, who='', **kw):
    b = b or gm; f = fighters(b); by = {r['name']: id for id, r in f.items()}
    for name, c in change.items(): f[by[name]].update(c)
    return b.post(I + '/change', I, action=action + by.get(who, ''), version=b.field('version'), **{f'row[{id}][{k}]': v for id, r in f.items() for k, v in r.items()}, **kw)
def turns(b, path=I + '/now'):
    t = b.go(path).text
    return [re.sub('<[^>]+>', '', x).strip() + ('*' if 'aria-current' in a else '') for a, x in re.findall(r'<li([^>]*)>(.*?)</li>', t.split('class="order"')[1])] if 'class="order"' in t else None
check('players see nothing to start', 'Set up the fight' in main(gm, brawl) and 'Set up the fight' not in main(gm, on_w(brawl)) and 'Initiative</a>' in gm.go(C).text and 'Initiative' not in alice.go(C).text and turns(alice) is None and 'Set up' not in main(alice, I))
check('players cannot run a fight', all(try_post(b, p, **d) == 404 for b in (alice, olav) for p, d in ((I, {'note': brawl[-12:]}), (I + '/change', {'action': 'end'}))) and olav.go(I).status == 200 and Browser().go(I).path == '/login')
gm.post(I, brawl, note=brawl[-12:])
names = [r['name'] for r in fighters().values()]
check('a fight is set up from an encounter', names[-4:] == ['Ini Lurker 1', 'Ini Lurker 2', 'Ini Sprite', 'Ini Stranger'] and {'Alice', 'Beate'} < set(names) and [r['health'] for r in fighters().values()][-4:] == ['33', '33', '19', ''])
check('and players do not know yet', turns(alice) is None and 'Initiative' not in alice.go(C).text.split('<main')[0] and alice.go(I + '/now').text == '')
act('roll')
r = {x['name']: x for x in fighters().values()}
check('it rolls for opponents', r['Ini Lurker 1']['init'] == r['Ini Lurker 2']['init'] and 3 <= int(r['Ini Lurker 1']['init']) <= 22 and 1 <= int(r['Ini Stranger']['init']) <= 20 and r['Alice']['init'] == '')
act('begin', {'Alice': {'init': '30'}, 'Ini Lurker 1': {'init': '25', 'conditions': 'PRONEMARK'}, 'Ini Lurker 2': {'init': '24', 'health': '-7'}, 'Ini Sprite': {'init': '23.5'}, 'Ini Stranger': {'init': '22'}, 'Beate': {'init': '21'}})
check('round 1 begins', list(x['name'] for x in fighters().values())[:6] == ['Alice', 'Ini Lurker 1', 'Ini Lurker 2', 'Ini Sprite', 'Ini Stranger', 'Beate'] and 'value="26"' in gm.text and 'Health of 33' in gm.text and 'Initiative, round 1' in gm.text)
check('players see the order, and not who is unknown', turns(bea)[:6] == ['Alice*', 'Unknown', 'Unknown', 'Unknown', 'Unknown', 'Beate you'] and turns(alice)[0] == 'Alice you*' and turns(olav)[0] == 'Alice*' and 'data-mine' in alice.text and 'data-mine' not in bea.text and 'Initiative</a>' in bea.go(C).text)
def quiet(b): return all(not re.search(r'Ini (?!Brawl)|PRONEMARK|\b(33|26|25|24|23\.5|22|21|30)\b(?!rem)|Health|Conditions|' + lurker[-12:] + '|' + sprite[-12:] + r'|row\[|version"', b.go(p).text.split('<main')[-1]) for p in (I, I + '/now'))
check('nothing else is sent to them', all(quiet(b) for b in (bea, alice, olav)))
k = re.search('data-key="(\\w+)"', bea.go(I).text)[1]
check('their screens ask for changes only', bea.go(I + '/now?have=' + k).status == 204)
act('next', {'Ini Lurker 2': {'health': '-100'}})
check('the turn goes on', turns(bea)[:2] == ['Alice', 'Unknown*'] and bea.go(I + '/now?have=' + k).status == 200 and quiet(bea))
k = re.search('data-key="(\\w+)"', bea.go(I).text)[1]
act('save', {'Ini Lurker 1': {'health': '-3', 'conditions': 'on fire'}})
check('a change they may not know of is not noticed', bea.go(I + '/now?have=' + k).status == 204)
act('save', {'Ini Lurker 2': {'see': 'hidden'}}); act('next')
check('nor is the turn of someone hidden', turns(bea)[:5] == ['Alice', 'Unknown*', 'Unknown', 'Unknown', 'Beate you'])
reveal(lurker, '', ids['Alice']); reveal(inside(sprite), '', '0')
check('a name shows once its note is revealed', turns(alice)[1:3] == ['Ini Lurker 1*', 'Ini Sprite'] and turns(bea)[1:3] == ['Unknown*', 'Ini Sprite'] and inside(sprite) in bea.text and lurker not in bea.text and lurker in alice.text)
act('save', {'Ini Stranger': {'see': 'name', 'name': 'A Hooded Stranger'}})
check('or when the game master lets it', turns(bea)[3] == 'A Hooded Stranger')
gm.post(C + '/view-as', C, **{'as': ids['Beate']})
check('the game master can look as a player', turns(gm) == turns(bea) and not re.search('Health|on fire|PRONEMARK', main(gm, I)) and 'class="fighters"' not in gm.go(I).text and try_post(gm, I + '/change', action='next') == 404)
gm.post(C + '/view-as', C, **{'as': ''})
fighters(); old = gm.field('version'); act('next')
check('an old page saves nothing', gm.post(I + '/change', I, action='end2', version=old, **{'row[f1][name]': 'LOST'}).status == 422 and 'changed somewhere else' in gm.text and 'LOST' not in gm.text)
check('a mistake keeps what was written', act('next', {'Alice': {'health': 'lots', 'conditions': 'KEPTWORDS'}}).status == 422 and 'value="lots"' in gm.text and 'KEPTWORDS' in gm.text and 'KEPTWORDS' not in gm.go(I).text)
act('save', add='Ini Lurker', add_count='2'); act('save', add='<b>Rat</b>')
check('others can join', [x['name'] for x in fighters().values()][-3:] == ['Ini Lurker 3', 'Ini Lurker 4', '<b>Rat</b>'] and '<b>Rat' not in gm.text)
act('up:', who='<b>Rat</b>'); check('and be moved', [x['name'] for x in fighters().values()][-2:] == ['<b>Rat</b>', 'Ini Lurker 4'])
act('save', {'<b>Rat</b>': {'name': ''}, 'Alice': {'out': '1'}})
check('or leave', '<b>Rat</b>' not in [x['name'] for x in fighters().values()] and not any('Alice' in x for x in turns(bea)))
check('only one fight at a time', 'already going on' in gm.post(I, brawl, note=brawl[-12:]).text and len(fighters()) > 6)
check('another campaign knows nothing of it', bea.go(H + '/fight/now').text == '' and 'None, only the player characters' in bea.go(H + '/fight').text and 'Ini Brawl' not in bea.text and try_post(bea, H + '/fight', note=brawl[-12:]) == 404 and bea.go(W + '/fight').status == 404)
gm.post(I + '/change', I, action='end')
check('the fight ends', gm.path == brawl and turns(bea) is None and 'Initiative' not in bea.go(C).text.split('<main')[0])
gm.post(I, I, note='')
check('a fight without an encounter', {'Alice', 'Beate'} <= {x['name'] for x in fighters().values()} and not any('Ini' in x['name'] for x in fighters().values()))
act('save', {x['name']: {'name': ''} for x in fighters().values()})
check('nobody is left to begin', act('begin').status == 422 and 'Add someone' in gm.text)
gm.post(I + '/change', I, action='end')

# Journals
J = C + '/journal'
cora = join('cogm', 'Cora')
def entry(b, title, body, readers, page=J): b.post(page + '/new', page + '/new', title=title, body=body, readers=readers); return b.path
def jfiles(): return ''.join(open(f, encoding='utf8').read() for f in glob.glob(MAIL + '/../worlds/midgard/.journals/aesir-rising/*.md'))
knows1 = note('Jou Known', 'x'); hidden1 = note('Jou Hidden', 'x'); reveal(knows1, '', '0')
secret = entry(alice, 'My Doubts', 'DOUBTTEXT about [[Jou Known]]', 'me')
shared = entry(alice, 'The Road North', 'ROADTEXT [[Jou Known]] [[Jou Hidden]] ![[wiki pic.png]] <script>x</script>', 'party')
plan = entry(alice, 'A Secret Plan', 'PLANTEXT', 'gm')
def reads(b): t = main(b, J); return [x in t for x in ('My Doubts', 'A Secret Plan', 'The Road North')]
check('each entry has its own readers', reads(alice) == [True] * 3 and all(reads(b) == [False, True, True] for b in (gm, cora)) and all(reads(b) == [False, False, True] for b in (bea, olav)))
check('and so do their pages', [[b.go(p).status for p in (secret, plan, shared)] for b in (alice, gm, cora, bea, olav)] == [[200] * 3, [404, 200, 200], [404, 200, 200], [404, 404, 200], [404, 404, 200]] and Browser().go(shared).path == '/login')
check('an entry for the writer alone is nowhere for a game master', all('DOUBTTEXT' not in b.go(p).text and 'My Doubts' not in b.text and secret not in b.text for b in (gm, cora) for p in (C, J, J + '/names', C + '/search?q=doubttext', C + '/search?q=Doubts', C + '/trash')) and 'My Doubts' in alice.go(C + '/search?q=DOUBTTEXT').text and 'The Road North' in main(bea, C + '/search?q=ROADTEXT') and 'Secret Plan' not in main(bea, C + '/search?q=PLANTEXT'))
gm.post(C + '/view-as', C, **{'as': ids['Alice']})
check('also not when they look as the writer', reads(gm) == [False, True, True] and gm.go(secret).status == 404 and gm.go(J + '/new').status == 403 and gm.go(shared + '/edit').status == 403)
gm.post(C + '/view-as', C, **{'as': ids['Beate']})
check('and what they see as another player is right', reads(gm) == [False, False, True])
gm.post(C + '/view-as', C, **{'as': ''})
t = main(bea, shared)
check('links lead to what the reader knows', knows1 + '"' in t and 'Jou Hidden' in t and hidden1 not in t and '/image/' not in t and '<script>x' not in t and hidden1 in gm.go(shared).text)
check('only titles the writer knows are suggested', 'Jou Known' in json.loads(alice.go(J + '/names').text)['notes'] and 'Jou Hidden' not in alice.text and 'wiki pic' not in alice.text)
check('only the writer can change it', all(try_post(b, shared + p, title='x', body='x', readers='me') == 404 for b in (gm, bea) for p in ('/edit', '/delete')) and gm.go(shared + '/edit').status == 404 and 'Edit</a>' not in main(gm, shared))
alice.go(shared + '/edit'); h = alice.field('hash')
alice.post(shared + '/edit', shared + '/edit', title='The Road South', body='SOUTHTEXT', readers='party', hash=h)
check('an entry can be changed', 'SOUTHTEXT' in bea.go(shared).text and 'The Road South' in main(bea, J))
check('but not over a newer one', alice.post(shared + '/edit', shared + '/edit', title='Old', body='KEEPME', readers='party', hash=h).status == 422 and 'KEEPME' in alice.text and 'SOUTHTEXT' in bea.go(shared).text)
check('a reader has to be chosen', alice.post(J + '/new', J + '/new', title='No one', body='NOTLOST').status == 422 and 'NOTLOST' in alice.text and alice.post(J + '/new', J + '/new', title='No one', body='x', readers='all').status == 422)
check('entries are files', not jfiles() or 'readers: me' in jfiles() and 'author: Alice' in jfiles() and 'DOUBTTEXT' in jfiles())
gm.post(C + '/reindex', C + '/settings')
check('and survive a rebuild', reads(gm)[:2] == [False, True] and reads(alice)[:2] == [True, True] and 'Doubts' not in gm.go(C + '/trash').text and bea.go(secret).status == 404)
alice.post(secret + '/delete', secret + '/edit')
check('a deleted entry is gone', alice.go(secret).status == 404 and 'DOUBTTEXT' not in jfiles() and 'My Doubts' not in gm.go(C + '/trash').text)
check('another campaign has its own journal', 'The Road' not in bea.go(H + '/journal').text and bea.go(H + shared[len(C):]).status == 404 and gm.go(W + '/journal').status == 404)

# Comments
def say(b, path, text): b.post(path + '/comments', path, body=text); return b.status
def said(b, path): return re.findall(r'<div class="said">(.*?)</div>', b.go(path).text, re.S)
def cid(b, path, text): return re.search(r'/comments/(\d+)"', b.go(path).text.split(text)[1])[1]
say(alice, knows1, 'ALICESAYS [[Jou Hidden]] <b>x</b>'); say(olav, knows1, 'OLAVSAYS'); say(gm, knows1, 'GMSAYS [[Jou Hidden]]')
check('all who see a note share its comments', all(len(said(b, knows1)) == 3 for b in (gm, cora, alice, bea, olav)) and hidden1 in gm.go(knows1).text and hidden1 not in bea.go(knows1).text and '<b>x' not in bea.text and gm.path == knows1)
check('nobody can comment on what they cannot see', all(try_post(b, hidden1 + '/comments', body='x') == 404 for b in (alice, olav)) and try_post(alice, C + '/note/000000000000/comments', body='x') == 404)
say(gm, hidden1, 'EARLYWORDS')
check('comments on a hidden note are hidden with it', 'This note is hidden' in gm.go(hidden1).text and 'This note is hidden' not in gm.go(knows1).text and bea.go(hidden1).status == 404 and 'EARLYWORDS' not in bea.text)
i = cid(alice, knows1, 'ALICESAYS')
check('others cannot change a comment', all(try_post(b, f'{knows1}/comments/{i}', body='CHANGED') == 404 for b in (bea, gm)) and try_post(bea, f'{knows1}/comments/{i}', action='delete') == 404 and try_post(alice, f'{hidden1}/comments/{i}', body='x') == 404 and '/comments/' + i not in bea.go(knows1).text)
alice.post(f'{knows1}/comments/{i}', knows1, body='BETTERWORDS')
check('the writer can', 'BETTERWORDS' in bea.go(knows1).text and 'ALICESAYS' not in bea.text and ', edited' in bea.text)
gm.post(f'{knows1}/comments/{cid(gm, knows1, "OLAVSAYS")}', knows1, action='delete'); alice.post(f'{knows1}/comments/{i}', knows1, action='delete', body='')
check('game masters can delete all, and others their own', len(said(bea, knows1)) == 1 and try_post(bea, knows1 + '/comments', body='  ') == 422 and try_post(bea, knows1 + '/comments', body='x' * 5001) == 422)
say(bea, inside(sprite), 'SPRITESAYS')
check('library entries have them too, in each campaign', len(said(gm, inside(sprite))) == 1 and 'SPRITESAYS' not in gm.go(sprite).text and 'id="comments"' not in gm.text and 'id="comments"' not in gm.go(on_w(knows1)).text)
public(knows1)
check('the wiki never shows comments', 'Jou Known' in Browser().go(pw(on_w(knows1))).text and all(x not in Browser().go(pw(on_w(knows1))).text for x in ('GMSAYS', 'omment')))

# Messages
M = C + '/messages'
alice.post(M, M, body='MSGONE [[Jou Hidden]]'); alice.post(M, M, body='MSGTWO')
check('game masters are told of new messages', all('Messages, 2 new' in b.go(C).text for b in (gm, cora)) and all('new</a>' not in b.go(C).text and 'MSGONE' not in b.go(M).text for b in (bea,)) and 'Messages</a>' in alice.go(C).text and 'Messages' not in olav.go(C).text and olav.go(M).status == 404)
aid = M + '/' + ids['Alice']
check('others cannot open the conversation', all(b.go(p).status == 404 for b in (bea, olav) for p in (aid, M + '/' + ids['Beate'])) and try_post(bea, aid, body='x') == 404 and try_post(olav, M, body='x') == 404 and alice.go(aid).status == 404 and gm.go(M + '/99999').status == 404 and try_post(gm, M, body='x') == 404 and Browser().go(aid).path == '/login')
check('reading it counts for one game master', len(said(gm, aid)) == 2 and 'Messages</a>' in gm.text and 'Messages, 2 new' in cora.go(C).text and '2 new' in main(cora, M) and '2 new' not in main(gm, M))
gm.post(aid, aid, body='ANSWER [[Jou Hidden]]')
check('the player gets the answer', 'Messages, 1 new' in alice.go(C).text and 'ANSWER' in alice.go(M).text and hidden1 not in alice.text and 'Messages</a>' in alice.go(C).text and 'ANSWER' not in bea.go(M).text and 'Messages, 3 new' in cora.go(C).text)
gm.post(C + '/view-as', C, **{'as': ids['Alice']})
check('not while looking as a player', gm.go(M).status == 403 and gm.go(aid).status == 403 and 'MSGONE' not in gm.text and try_post(gm, aid, body='x') == 403 and try_post(gm, knows1 + '/comments', body='x') == 403)
gm.post(C + '/view-as', C, **{'as': ''})
check('each campaign has its own', 'MSGONE' not in bea.go(H + '/messages/' + ids['Alice']).text and bea.status == 404)

# New since last time
def news(b): t = b.go(C).text; return dict(re.findall(r'</svg> ([^<]+)</a> <span>([^<]*)</span>', t.split('class="news"')[1].split('</section>')[0])) if 'class="news"' in t else {}
def caught_up(*who):
    time.sleep(1.1)
    for b in who: b.go(C); 'class="news"' in b.text and b.post(C + '/news', C, until=re.search(r'name="until" value="(\d+)"', b.text)[1])
def rewrite(path, title, body): gm.go(path + '/edit'); gm.post(path + '/edit', path + '/edit', title=title, type='location', scope='world', tags='', aliases='', properties='', body=body, hash=gm.field('hash'))
old = note('New Old', 'OPENTEXT\n\n:::secret One {#aaaa11}\nDEEP\n\n:::secret Two {#bbbb22}\nDEEPER\n:::\n:::'); reveal(old, '', '0')
fresh = note('New Fresh', 'x'); never = note('New Never', 'x'); foe = note('New Foe', 'x', 'opponent', **stat('dnd5e', Hit_Points='9')); reveal(foe, '', '0')
caught_up(alice, bea, olav, gm, cora)
check('nothing is new after marking it as read', all(news(b) == {} for b in (alice, bea, olav, gm, cora)))
time.sleep(1.1); reveal(fresh, '', '0'); reveal(never, '', ids['Alice'])
check('revealed notes are new', news(alice) == {'New Fresh': 'Revealed to you', 'New Never': 'Revealed to you'} and news(bea) == news(olav) == {'New Fresh': 'Revealed to you'} and news(gm) == {})
reveal(never, '')
check('hidden again is not', 'New Never' not in alice.go(C).text)
caught_up(alice, bea, olav); time.sleep(1.1)
reveal(fresh, '', '0'); reveal(old, 'bbbb22', '0')
check('nothing is told of what they still cannot see', news(alice) == {} and news(olav) == {})
reveal(old, 'aaaa11', ids['Alice'])
check('a revealed passage is new', news(alice) == {'New Old': 'More of it revealed to you'} and news(bea) == {})
reveal(foe, group(foe, 'Combat'), '0')
check('and so are statistics', news(bea) == {'New Foe': 'More of it revealed to you'})
caught_up(alice, bea, olav); time.sleep(1.1)
rewrite(old, 'New Old', 'OPENTEXT\n\n:::secret One {#aaaa11}\nDEEP changed\n\n:::secret Two {#bbbb22}\nDEEPER\n:::\n:::\n\n:::secret Three\nx\n:::\n\n{{a hint}}')
check('a change shows only to those who can see it', news(alice) == {'New Old': 'Changed'} and news(bea) == {} and news(olav) == {})
rewrite(old, 'New Old', 'OPENTEXT and more'); check('a change in the open text shows to all', news(bea) == {'New Old': 'Changed'} and news(gm) == {})
time.sleep(1.1); rewrite(old, 'New Old', 'OPENTEXT\n'); check('and is gone when it is taken back', news(bea) == {})
caught_up(alice, bea, gm); time.sleep(1.1)
say(bea, old, 'hello'); say(gm, never, 'psst'); entry(alice, 'Jou News', 'x', 'party'); entry(alice, 'Jou Private', 'x', 'me'); entry(alice, 'Jou Plan', 'x', 'gm')
check('comments and journal entries are new to others', news(gm) == {'New Old': 'A new comment by Beate', 'Jou News': 'Journal entry by Alice', 'Jou Plan': 'Journal entry by Alice'} and news(alice) == {'New Old': 'A new comment by Beate'} and news(bea) == {'Jou News': 'Journal entry by Alice'})
gm.post(C + '/view-as', C, **{'as': '0'}); check('no news while looking as someone else', news(gm) == {}); gm.post(C + '/view-as', C, **{'as': ''})
new = join('player', 'Nora'); check('someone new does not start with a long list', len(news(new)) <= 3)

# Export
import io, zipfile
def export(b, page, kind='site', parts='world pictures sessions reveals journal comments history', see='all', **kw):
    b.post(page + '/export', **{'kind': kind, 'see': see, 'parts[]': parts.split(), **{k + '[]': v for k, v in kw.items()}})
    if b.headers['Content-Type'] != 'application/zip': return None
    z = zipfile.ZipFile(io.BytesIO(b.raw)); assert z.testzip() is None and len(set(z.namelist())) == len(z.namelist())
    return {n: z.read(n) for n in z.namelist()}
def words(z): return '\n'.join([*z, *(v.decode() for n, v in z.items() if not n.endswith('.png'))])
def info(z): return json.loads(z['djevellama.json'])
def file(z, title): return next((v.decode() for n, v in z.items() if n.endswith(f'/{title}.md')), '')
up = lambda name, where, c: re.search(r'!\[\[([^\]]+)\]\]', gm.upload(C + '/images', name, png(c), C + '/images', scope=where).text)
up('Traitor Olga.png', 'world', (1, 2, 3)); up('Exp Campaign.png', 'campaign', (4, 5, 6)); up('Exp Spare.png', 'world', (7, 8, 9))
expo = note('Exp Open', 'OPENWORDS [[SECRETALIAS2|the keeper]] [[Exp Hidden|a stranger]] [[Exp Hidden#Deep]] ![[Traitor Olga.png|left]]\n\n[//]: # (NOTETOSELF)\n\n{{HINTWORDS}}\n\n:::secret Exp Known {#eeee11}\nKNOWNWORDS\n\n:::secret Exp Deep {#eeee22}\nDEEPWORDS ![[Exp Spare.png]]\n:::\n:::\n\n:::secret Exp Alice {#eeee33}\nALICEWORDS\n:::', 'opponent', tags='exptag', aliases='EXPALIAS', properties='Lives: [[Exp Hidden|somewhere]]', **stat('dnd5e', Hit_Points='4747'))
expk = note('Exp Keeper', 'x', aliases='SECRETALIAS2'); exph = note('Exp Hidden', 'HIDDENWORDS'); expc = note('Exp Own', 'CAMPWORDS ![[Exp Campaign.png]]', scope='campaign'); exps = note('Exp Session', 'SESSIONWORDS', 'session', 'campaign', played='2026-11-12')
for p in (expo, expk, expc, exps): reveal(p, '', '0')
reveal(expo, 'eeee11', '0'); reveal(expo, 'eeee33', ids['Alice']); reveal(exph, '', ids['Alice'])
say(alice, expo, 'EXPCOMMENT [[Exp Hidden|whisper]] ![[Exp Spare.png]]'); say(gm, exph, 'HUSHCOMMENT')
entry(alice, 'Exp Mine', 'EXPMINE', 'me'); entry(alice, 'Exp Plan', 'EXPPLAN', 'gm'); entry(alice, 'Exp All', 'EXPALL [[Exp Hidden|shade]]', 'party'); entry(gm, 'Exp Gm Mine', 'EXPGMMINE', 'me')
check('only those who can edit may export', all(b.go(C + '/export').status == 404 and try_post(b, C + '/export', kind='site') == 404 for b in (alice, olav)) and all(b.go(W + '/export').status == 404 for b in (alice, olav)) and Browser().go(C + '/export').path == '/login' and cora.go(C + '/export').status == 200 and '/export"' in gm.go(C + '/settings').text and '/export"' in gm.go(W + '/settings').text)
gm.post(C + '/view-as', C, **{'as': '0'}); check('not while looking as a player', gm.go(C + '/export').status == 403 and try_post(gm, C + '/export', kind='site') == 403); gm.post(C + '/view-as', C, **{'as': ''})
check('a kind has to be chosen', try_post(gm, C + '/export') == 422 and try_post(gm, C + '/export', kind='markdown', see='public') == 422)
z = export(gm, C); t = words(z); d = info(z); me = d['campaigns'][0]
check('the file holds the campaign and its world', all(x in t for x in ('OPENWORDS', 'DEEPWORDS', 'HIDDENWORDS', 'CAMPWORDS', 'SESSIONWORDS')) and z['world/Opponents/Exp Open.md'].decode().startswith('---\nid: ') and 'world/campaigns/aesir-rising/images/Exp Campaign.png' in z and z['world/images/Exp Spare.png'][:4] == b'\x89PNG' and d['kind'] == 'campaign' and d['world']['name'] == 'Midgård' and me['name'] == 'Æsir Rising')
check('with who sees what', {'name': 'Alice', 'role': 'player'} in me['members'] and {(r['part'], r['to']) for r in me['reveals'] if r['note'] == expo[-12:]} == {('', None), ('eeee11', None), ('eeee33', 'Alice')} and any(x['text'].startswith('EXPCOMMENT') and x['by'] == 'Alice' for x in me['comments']) and any(p['note'] == knows1[-12:] for p in d['public']))
check('entries for one person alone are never exported', all(x in t for x in ('EXPPLAN', 'EXPALL')) and all(x not in t for x in ('EXPMINE', 'Exp Mine', 'EXPGMMINE')))
check('nor messages, the trash, other campaigns, addresses and passwords', all(x not in t for x in ('MSGONE', 'MSGTWO', '.trash', '@example', '$2y$', 'password_hash')) and all(n.split('/')[2] == 'aesir-rising' for n in z if n.startswith('world/campaigns/')) and not [n for n in z if '.lock' in n or 'data' in n.split('/')])
check('earlier versions are in it', any(n.startswith(f'world/.history/{old[-12:]}/') for n in z))
z = export(gm, C, parts='world'); d = info(z); t = words(z)
check('parts can be left out', not [n for n in z if n.endswith('.png') or '.history' in n or '.journals' in n or 'Sessions/' in n] and 'SESSIONWORDS' not in t and 'reveals' not in d['campaigns'][0] and 'comments' not in d['campaigns'][0] and 'members' not in d['campaigns'][0] and 'public' not in d and 'EXPCOMMENT' not in t and 'Alice' not in json.dumps(d))
z = export(gm, C, parts='pictures reveals comments'); t = words(z); d = info(z)
check('also the notes of the world', 'CAMPWORDS' in t and 'OPENWORDS' not in t and 'HUSHCOMMENT' not in t and not [n for n in z if n.startswith('world/Opp')] and expo[-12:] not in json.dumps(d) and 'world/images/Exp Spare.png' not in z)
z = export(gm, C, libraries=['core-rules']); t = words(z); own = [n for n in z if n.startswith('libraries/')]
check('a library is in it for those who edit it', any('Ini Sprite' in n for n in own) and info(z)['libraries'][0]['folder'] == 'core-rules')
z = export(cora, C, libraries=['core-rules']); check('and only for them', z and not [n for n in z if n.startswith('libraries/')] and info(z)['campaigns'][0]['libraries'][0]['name'] == 'Core Rules' and 'EXPPLAN' in words(z) and 'EXPMINE' not in words(z))

z = export(gm, C, 'markdown'); t = words(z); o = file(z, 'Exp Open')
check('plain Markdown has everything, marked', '> [!secret] Exp Known (revealed to the whole party)' in o and '> > [!secret] Exp Deep (hidden)' in o and 'Exp Alice (revealed to Alice)' in o and '4747' in o and "visible_to: 'the whole party'" in o and 'visible_to: Alice' in file(z, 'Exp Hidden') and 'EXPPLAN' in t and 'EXPMINE' not in t and 'EXPGMMINE' not in t and 'Pictures/Traitor Olga.png' in z and 'djevellama.json' not in z)
z = export(gm, C, 'markdown', see='party', libraries=['core-rules']); t = words(z); o = file(z, 'Exp Open')
check('the party gets what it knows', all(x in o for x in ('OPENWORDS [[Exp Keeper|the keeper]] a stranger Exp Hidden ![[Picture ', 'KNOWNWORDS', 'exptag', 'Lives: somewhere', 'EXPCOMMENT whisper')) and 'EXPALL shade' in t and '2026-11-12' in file(z, 'Exp Session') and 'CAMPWORDS' in t)
check('and nothing else', all(x not in t for x in ('ALICEWORDS', 'Exp Alice', 'DEEPWORDS', 'Exp Deep', 'HIDDENWORDS', 'HUSHCOMMENT', 'EXPALIAS', 'SECRETALIAS', 'NOTETOSELF', 'HINTWORDS', '4747', 'Traitor', 'Exp Spare', 'EXPPLAN', 'EXPMINE', 'hidden', 'visible_to', 'eeee', exph[-12:], 'CULTTEXT meets' if olav.go(cult).status == 404 else 'nothingatall')))
titles = {n.split('/')[-1][:-3] for n in z if n.endswith('.md')}
def listed(b): return set(html.unescape(x).strip() for k in ('location', 'opponent', 'map', 'faction', 'item', 'session', 'event', 'calendar', 'encounter', 'knowledge', 'ability') for x in re.findall(r'</svg> ([^<]+)</a>', main(b, C + '/type/' + k)))
seen = listed(olav); mine = {n.split('/')[-1][:-3] for n in z if n.endswith('.md') and 'Journal/' not in n and not n.startswith('Rules/')}
check('the same notes as an observer sees', len(mine) > 10 and mine == seen)
pics = [v for n, v in z.items() if n.startswith('Pictures/')]
everything = export(gm, C, 'markdown')
check('only pictures they can see, under new names', everything['Pictures/Traitor Olga.png'] in pics and everything['Pictures/Exp Campaign.png'] in pics and everything['Pictures/Exp Spare.png'] not in pics and {n[9:] for n in z if n.startswith('Pictures/')} == set(re.findall(r'!\[\[(Picture \d+\.\w+)', t)))

public(expo)
z = export(gm, W, 'markdown', see='public', campaigns=['aesir-rising']); t = words(z)
check('what is for everyone names nobody', 'OPENWORDS a stranger' not in t and 'OPENWORDS' in t and all(x not in t for x in ('KNOWNWORDS', 'EXPCOMMENT', 'EXPALL', 'CAMPWORDS', 'Alice', 'Gunnar', 'Exp Keeper', 'SESSIONWORDS', 'HIDDENWORDS', '4747')))
z = export(gm, W, campaigns=['aesir-rising', H[3:] if H.startswith('/c/') else H]); d = info(z)
check('a world is exported with campaigns they run', [x['folder'] for x in d['campaigns']] == ['aesir-rising'] and 'CAMPWORDS' in words(z) and 'OPENWORDS' in words(z))
z = export(gm, W); check('or without any', info(z)['campaigns'] == [] and 'CAMPWORDS' not in words(z) and 'OPENWORDS' in words(z) and 'EXPCOMMENT' not in words(z) and 'Alice' not in json.dumps(info(z)))
z = export(gm, R); check('a library can be exported', info(z)['kind'] == 'library' and any('Ini Sprite' in n for n in z) and export(gm, R, 'markdown') and 'name="see" value="p' not in gm.go(R + '/export').text)

# Export for a player
O = C + '/export/mine'
def take(b, parts, **kw):
    b.post(O, O, **{'parts[]': parts.split(), **{k + '[]': v for k, v in kw.items()}})
    if b.headers['Content-Type'] != 'application/zip': return {}
    z = zipfile.ZipFile(io.BytesIO(b.raw)); assert z.testzip() is None
    return {n: z.read(n) for n in z.namelist()}
ALLOWN = 'mine said messages notes sessions pictures comments journal'
say(alice, exph, 'ALICEHUSH about [[Exp Keeper]]'); say(alice, expk, 'LOSTCOMMENT'); gm.post(expk + '/reveal', expk, secret='')
aid2 = M + '/' + ids['Alice']; gm.post(aid2, aid2, body='GMANSWER [[Exp Deep Thing|a hint]] ![[Exp Spare.png]]')
p = alice.go(O).text; on = set(re.findall(r'name="parts\[\]" value="(\w+)" checked', p)); every = set(re.findall(r'name="parts\[\]" value="(\w+)"', p))
check('a player can export, with their own words chosen', on == {'mine', 'said', 'messages'} and every == set(ALLOWN.split()) and '/export/mine"' in alice.go(C + '/journal').text and 'value="core-rules"' in p)
check('only members can', Browser().go(O).path == '/login' and alice.go('/c/second/export/mine').status == 404 and alice.go(C + '/export').status == 404)
z = take(alice, 'mine said messages'); t = words(z)
check('what they wrote is in it', all(x in t for x in ('EXPMINE', 'EXPPLAN', 'EXPALL [[Exp Hidden|shade]]', 'EXPCOMMENT', 'ALICEHUSH', 'MSGONE', 'GMANSWER a hint')) and 'visible_to: \'only me\'' in t and set(n.split('/')[0] for n in z) == {'My journal', 'My comments.md', 'My messages.md'})
check('and nothing of others', all(x not in t for x in ('EXPGMMINE', 'OLAVSAYS', 'GMSAYS', 'HUSHCOMMENT', 'OPENWORDS', 'Exp Deep Thing', 'LOSTCOMMENT')))
z = take(alice, ALLOWN, libraries=['core-rules']); t = words(z); o = file(z, 'Exp Open'); rest = '\n'.join(v.decode() for n, v in z.items() if not n.startswith(('My ', 'Pictures/')))
check('what is revealed to them can be added', all(x in o for x in ('OPENWORDS', 'KNOWNWORDS', 'ALICEWORDS', 'EXPCOMMENT')) and 'HIDDENWORDS' in t and 'HUSHCOMMENT' in t and 'SESSIONWORDS' in t and any(n.startswith('Rules/Core Rules/') for n in z) and any(n.startswith('Pictures/Picture ') for n in z))
check('without what is hidden from them', all(x not in t for x in ('DEEPWORDS', 'Exp Deep', 'SECRETALIAS', 'EXPALIAS', 'NOTETOSELF', 'HINTWORDS', '4747', 'Traitor', 'EXPGMMINE', 'visible_to: everyone')) and 'eeee' not in rest and 'Exp Keeper' not in rest.replace('ALICEHUSH about Exp Keeper', ''))
mine = {n.split('/')[-1][:-3] for n in z if n.endswith('.md') and 'ournal/' not in n and not n.startswith(('Rules/', 'My '))}
check('exactly the notes they see on the site', len(mine) > 10 and mine == listed(alice))
z = take(alice, 'sessions'); check('sessions alone', 'SESSIONWORDS' in words(z) and {n.split('/')[0] for n in z} == {'Sessions'} and 'EXPCOMMENT' not in words(z))
say(olav, expo, 'OLAVHERE'); z = take(olav, ALLOWN); t = words(z)
check('an observer gets less', z and all(x not in t for x in ('ALICEWORDS', 'HIDDENWORDS', 'MSGONE', 'EXPMINE', 'EXPPLAN')) and 'EXPALL shade' in t and 'OLAVHERE' in z['My comments.md'].decode() and 'EXPCOMMENT' not in z['My comments.md'].decode() and 'value="messages"' not in olav.go(O).text)
z = take(gm, ALLOWN, libraries=['core-rules']); t = words(z)
check('a game master gets their own entries only', 'EXPGMMINE' in t and 'GMSAYS' in t and all(x not in t for x in ('EXPMINE', 'EXPPLAN', 'MSGONE', 'OPENWORDS')) and 'value="notes"' not in gm.go(O).text)
gm.post(C + '/view-as', C, **{'as': ids['Alice']}); check('never those of a player they look as', gm.go(O).status == 403 and try_post(gm, O, **{'parts[]': 'mine'}) == 403 and '/export/mine"' not in gm.go(C + '/journal').text); gm.post(C + '/view-as', C, **{'as': ''})
check('an empty export says so', take(bea, '') == {} and bea.status == 422 and 'nothing to export' in bea.text)
reveal(expk, '', '0')

# Import
def packed(files):
    b = io.BytesIO()
    with zipfile.ZipFile(b, 'w', zipfile.ZIP_DEFLATED) as z:
        for n, v in files.items(): z.writestr(n, v)
    return b.getvalue()
def bring(b, data, name='x.zip'):
    b.go('/import'); token = b.field('_csrf')
    body = f'--XX\r\nContent-Disposition: form-data; name="_csrf"\r\n\r\n{token}\r\n--XX\r\nContent-Disposition: form-data; name="file"; filename="{name}"\r\nContent-Type: application/zip\r\n\r\n'.encode() + data + b'\r\n--XX--\r\n'
    try: r = b.o.open(urllib.request.Request(BASE + '/import', body, {'Content-Type': 'multipart/form-data; boundary=XX', 'Origin': re.match(r'https?://[^/]+', BASE)[0]}))
    except urllib.error.HTTPError as e: r = e
    b.status, b.text, b.path = r.status, r.read().decode(), r.url[len(BASE):]
    return b.path
def whos(b): return {html.unescape(n).strip(): i for n, i in re.findall(r'<label>([^<]+) <input name="people\[(\d+)\]"', b.text)}
def confirm(b, at, name, people={}, libs={}):
    w = whos(b.go(at))
    return b.post(at, at, name=name, **{f'people[{w[k]}]': v for k, v in people.items()}, **{f'libraries[{k}]': v for k, v in libs.items()})
def opened(b): return re.findall(r'href="[^"]*?(/[cw]/[a-z0-9-]+)">Open the', b.text)
full = export(gm, C, libraries=['core-rules']); before = words(full); f0 = info(full)
check('import asks for a login', Browser().go('/import').path == '/login' and '/import"' in gm.go('/').text)
bad = {'not a zip': b'hello', 'cut short': packed(full)[:-4000], 'plain Markdown': packed(export(gm, C, 'markdown')), 'another zip': packed({'a.txt': 'x'}), 'newer': packed({'djevellama.json': json.dumps({**f0, 'format': 99})}), 'damaged list': packed({'djevellama.json': '{"format":1'})}
why = {k: (bring(gm, v), gm.status, re.search(r'role="alert">([^<]+)', gm.text)) for k, v in bad.items()}
check('other files are refused, and say why', all(v[1] == 422 and v[2] for v in why.values()) and 'plain Markdown' in why['plain Markdown'][2][1] and 'newer' in why['newer'][2][1])
at = bring(gm, packed(full)); page = main(gm, at)
check('first it shows what is in the file', re.fullmatch(r'/import/[a-f0-9]{24}', at) and 'Import Midgård' in page and 'Æsir Rising' in page and set(whos(gm)) >= {'Alice', 'Gunnar'} and 'Core Rules' in page and re.search(r'value="Gunnar"><small>', page) and 'value="Alice"><small>' not in page)
check('and only to the one who uploaded it', alice.go(at).status == 404 and try_post(alice, at, name='X') == 404 and Browser().go(at).path == '/login')
check('an unknown name stops it', confirm(gm, at, 'Copy', {'Alice': 'Nobodyhere'}).status == 422 and 'Nobodyhere' in gm.text and confirm(gm, at, 'Copy', {'Alice': 'Beate', 'Gunnar': 'Beate'}).status == 422 and 'two people' in gm.text and confirm(gm, at, '').status == 422 and 'Copy' not in main(gm, '/'))
confirm(gm, at, 'Midgård Copy', {'Alice': 'Alice', 'Gunnar': 'Gunnar'}, {'core-rules': 'new'})
links = opened(gm); C2, W2, R2 = links if len(links) == 3 else ('/c/x', '/w/x', '/w/x')
check('it becomes a new world', gm.status == 200 and len(links) == 3 and C2 != C and W2 != W and R2 != R and 'Left out' in gm.text)
check('once', gm.go(at).status == 404 and try_post(gm, at, name='X') == 404)
def asked_to(b, c): return f'/offers/{c[3:]}"' in b.go('/').text
def reply(b, c, yes=True): b.go('/'); return b.post('/offers/' + c[3:], None, _csrf=b.field('_csrf'), answer='join' if yes else 'no')
early = json.dumps(info(export(gm, C2))['campaigns'][0]['members'])
check('nobody is a member before they say yes', asked_to(alice, C2) and all(alice.go(p).status == 404 for p in (C2, C2 + '/journal', C2 + '/search?q=a')) and C2 + '"' not in alice.go('/').text and 'Waiting for an answer' in gm.go(C2 + '/settings').text and 'Alice' not in early)
check('and only they can answer', not asked_to(bob, C2) and not asked_to(gm, C2) and reply(bob, C2).status == 404 and bob.go(C2).status == 404)
check('saying yes lets them in', reply(alice, C2).status == 200 and alice.go(C2).status == 200 and not asked_to(alice, C2) and reply(alice, C2).status == 404 and 'Waiting for an answer' not in gm.go(C2 + '/settings').text)
again = export(gm, C2, libraries=[R2[3:]]); d2 = info(again); x, y = f0['campaigns'][0], d2['campaigns'][0]
short = lambda n: re.sub(r'^(world/\.\w+|world/campaigns|libraries)/[^/]+', r'\1', n)
content = lambda z: sorted((short(n), re.sub(r"'?\b[a-z0-9]{12}\b'?", 'ID', v.decode())) for n, v in z.items() if n.endswith('.md') and '.journals' not in n and '.history' not in n)
pix = lambda z: sorted((short(n), v) for n, v in z.items() if n.startswith(('world/', 'libraries/')) and not n.endswith(('.md', '.yaml')))
check('every note is the same, apart from its id', content(full) == content(again))
check('and every picture', pix(full) == pix(again) and len(pix(full)) > 5)
check('and earlier versions', len([n for n in full if '/.history/' in n]) == len([n for n in again if '/.history/' in n]) > 0)
idof = lambda z: {short(n): re.search(r'^id: [\'"]?(\w{12})', v.decode(), re.M)[1] for n, v in z.items() if n.endswith('.md') and '/.' not in n}
i1, i2 = idof(full), idof(again); back = {v: k for k, v in i2.items()}; fwd = {v: k for k, v in i1.items()}
check('no id is used twice', not set(i1.values()) & set(i2.values()) and i1.keys() == i2.keys())
kept = lambda c, names: sorted((names[r['note']], r['part'], r['to'] or '', r['at']) for r in c['reveals'] if r['to'] in (None, 'Alice') and r['note'] in names)
check('reveals are kept for those who are matched', kept(x, fwd) == kept(y, back) and len(kept(x, fwd)) > 10 and {r['to'] for r in y['reveals']} == {None, 'Alice'})
check('and comments', [c['text'] for c in x['comments'] if c['by'] in ('Alice', 'Gunnar')] == [c['text'] for c in y['comments']] and len(y['comments']) > 1)
check('and links between notes', all(re.search(r'^parent: [\'"]?(\w{12})', v.decode(), re.M)[1] in back for n, v in again.items() if n.endswith('.md') and '/.' not in n and re.search(r'^parent: ', v.decode(), re.M)))
check('and the current date', (x['today'] is None) == (y['today'] is None) and (x['today'] is None or x['today']['date'] == y['today']['date'] and fwd[x['today']['calendar']] == back[y['today']['calendar']]))
check('only those who are matched are members', {(m['name'], m['role']) for m in y['members']} == {('Alice', 'player'), ('Gunnar', 'gm')} and olav.go(C2).status == 404 and alice.go(C2).status == 200)
E2 = C2 + '/note/' + i2['world/Opponents/Exp Open.md']; H2 = C2 + '/note/' + i2['world/Locations/Exp Hidden.md']
p = re.sub(r'<[^>]+>', '', main(alice, E2)) # a token in a form can hold any four digits
check('a player reads the same there', all(t in p for t in ('OPENWORDS', 'KNOWNWORDS', 'ALICEWORDS', 'EXPCOMMENT')) and all(t not in p for t in ('DEEPWORDS', '4747', 'eeee')) and 'HIDDENWORDS' in main(alice, H2))
check('journal entries keep their readers', 'Exp Plan' in main(alice, C2 + '/journal') and 'Exp All' in main(gm, C2 + '/journal') and 'Exp Mine' not in gm.text and 'EXPMINE' not in words(again))
check('the wiki is off, and nothing else is changed', Browser().go('/wiki/' + W2[3:]).status == 404 and content(export(gm, C, libraries=['core-rules'])) == content(full) and olav.go(E2).status == 404)

evil = {**full, 'world/../../../evil.md': 'EVIL', 'world/Locations/shell.php': '<?php echo 1;', 'world/images/a.php.png': png((1, 1, 1)), 'world/images/fake.png': b'<?php echo 1;', 'world/.htaccess': 'x', 'world/campaigns/second/Locations/Evil.md': 'EVIL', 'world/Locations/.hid.md': 'EVIL', '/etc/evil.md': 'EVIL', 'world/Locations/Zipped.md': '---\ntitle: Zipped\nx: &a [1]\n' + ''.join(f'y{i}: [*a, *a, *a]\n' for i in range(20)) + '---\nBOMBWORDS', 'world/Locations/Own Id.md': f'---\nid: {expo[-12:]}\ntitle: Own Id\n---\nTWICEWORDS'}
j = json.loads(json.dumps(f0)); j['campaigns'][0]['reveals'] += [{'note': exph[-12:], 'part': '', 'at': 'x'}, {'note': exph[-12:], 'part': '', 'to': 7, 'at': 'x'}, {'note': exph[-12:], 'part': '', 'to': ['a'], 'at': 'x'}, 5]; j['campaigns'][0]['members'] += [{'name': 'Alice', 'role': 'gm'}, {'name': 'Olav', 'role': 'admin'}, 'x']; j['campaigns'][0]['name'] = '<script>alert(1)</script>'; j['campaigns'][0]['libraries'] = [{'folder': '../x'}, {'folder': 'core-rules', 'name': 'Core Rules', 'open_types': ['ability', 'nope', 4]}]; j['campaigns'] += ['x', {'folder': '../../x', 'name': 'Y'}]; j['world']['picture'] = '../../config/config.php'
evil['djevellama.json'] = json.dumps(j)
at = bring(gm, packed({'folder/' + n: v for n, v in evil.items()})); page = gm.text
check('names in the file are only text', '<script>alert' not in page and '&lt;script&gt;' in page)
confirm(gm, at, 'Evil Copy', {'Alice': 'Alice'}, {'core-rules': ''}); told = gm.text; C3, W3 = opened(gm) if len(opened(gm)) == 2 else ('/c/x', '/w/x'); reply(alice, C3)
z = export(gm, W3, campaigns=[C3[3:]]); t = words(z)
check('files that do not belong are left out', gm.status == 200 and 'EVIL' not in t and 'BOMBWORDS' not in t and not [n for n in z if n.endswith(('.php', '.php.png', 'fake.png', '.htaccess'))] and told.count('was left out') == 8 and 'TWICEWORDS' in t)
d = info(z)['campaigns'][0]; i3 = idof(z)
check('damaged reveals give nobody anything', not [r for r in d['reveals'] if r['to'] is None and r['note'] == i3['world/Locations/Exp Hidden.md']] and {(m['name'], m['role']) for m in d['members']} == {('Alice', 'player'), ('Gunnar', 'gm')} and d['libraries'] == [])
confirm(gm, bring(gm, packed(full)), 'No Copy', {'Alice': 'Alice', 'Olav': 'Olav'}); C5 = opened(gm)[0]; here = lambda: info(export(gm, C5))['campaigns'][0]; was = here()
by = lambda d, n: [x for x in d['comments'] if x['by'] == n] + [x for x in d['reveals'] if x['to'] == n]
text = reply(alice, C5, False).text; now = here()
check('saying no takes away what came in their name', 'You said no' in text and alice.go(C5).status == 404 and not asked_to(alice, C5) and by(was, 'Alice') and not by(now, 'Alice') and len(now['reveals']) > 5 and 'Exp Plan' not in main(gm, C5 + '/journal') and 'Exp Plan' in main(alice, C2 + '/journal') and asked_to(olav, C5))
w = re.findall(re.escape(C5) + r'/offers/(\d+)"', gm.go(C5 + '/settings').text); no = try_post(olav, f'{C5}/offers/{w[0]}'); gm.post(f'{C5}/offers/{w[0]}', C5 + '/settings'); check('a game master can stop asking', len(w) == 1 and no == 404 and not asked_to(olav, C5) and reply(olav, C5).status == 404)
at = bring(gm, packed(full)); gm.post(at, at, action='cancel', name=''); check('it can be cancelled', 'Nothing was imported' in gm.text and gm.go(at).status == 404)
bring(alice, packed(full)); at = alice.path; confirm(alice, at, 'Alice Copy'); A4 = opened(alice); check('a player can import a file, and is the game master of the copy', len(A4) >= 2 and alice.go(A4[0] + '/settings').status == 200 and gm.go(A4[0]).status == 404)
z = export(gm, R); at = bring(gm, packed(z)); confirm(gm, at, 'Rules Copy'); L = opened(gm); check('a library becomes a new library', len(L) == 1 and info(export(gm, L[0]))['kind'] == 'library' and content(export(gm, L[0])) == content(z))
z = export(gm, W, parts='world'); at = bring(gm, packed(z)); confirm(gm, at, 'Bare Copy'); check('a world without campaigns can be imported', len(opened(gm)) == 1 and 'OPENWORDS' in words(export(gm, opened(gm)[0])))

# Files that cannot be read or written
data_ = next(d for d in (os.path.join(os.path.dirname(MAIL), 'worlds'), os.path.join(os.path.dirname(os.path.dirname(MAIL)), 'rpg/data/worlds')) if os.path.isdir(d)); home = os.path.join(data_, W2[3:])
def put(path, text, mode=0o644):
    p = os.path.join(home.encode(), path if isinstance(path, bytes) else path.encode()); os.makedirs(os.path.dirname(p), exist_ok=True); open(p, 'wb').write(text if isinstance(text, bytes) else text.encode()); os.chmod(p, mode); return p
def rebuild(): gm.post(W2 + '/reindex', W2 + '/settings'); return gm.status == 200 and 'notes from disk' in gm.text
count = lambda: int(re.search(r'Read (\d+) notes', gm.text)[1])
ok = rebuild(); n0 = count(); shut_ = put('Locations/Shut File.md', '---\nid: aaaaaaaaaaa1\ntitle: Shut File\n---\n\nSHUTWORDS', 0)
put(b'Locations/B\xe6d.md', 'BADNAME'); put(b'images/B\xe6d.png', png((1, 2, 3))); put('/'.join(['d' * 200] * 3) + '/Deep.md', 'DEEPNAME'); put('Shut/In.md', 'x'); put('Locations/Fine File.md', 'FINEWORDS')
put('Fixed/No Id.md', 'NOIDWORDS'); put('Fixed/With Id.md', '---\nid: aaaaaaaaaaa2\n---\n\nFIXEDWORDS\n\n:::secret Lost\nFIXEDSECRET\n:::')
for d, m in (('Shut', 0), ('Fixed', 0o555)): os.chmod(os.path.join(home, d), m)
ok = ok and rebuild(); told = gm.text
check('a damaged or locked file does not stop the rebuilding', ok and count() == n0 + 2 and 'FINEWORDS' in gm.go(W2 + '/search?q=FINEWORDS').text and all(x in told for x in ('Shut File.md was skipped', 'Shut/ was skipped', 'No Id.md was skipped', 'With Id.md is used as it is', 'Deep.md was skipped')) and told.count('written in UTF-8') == 3)
check('and is left as it was', open(shut_).read().endswith('SHUTWORDS') and open(os.path.join(home, 'Fixed/No Id.md')).read() == 'NOIDWORDS')
gm.post(f'{C2}/note/aaaaaaaaaaa2/reveal', f'{C2}/note/aaaaaaaaaaa2', **{'to[]': ['0']}); t = alice.go(f'{C2}/note/aaaaaaaaaaa2').text
check('what is hidden in it stays hidden', 'FIXEDSECRET' not in t and 'FIXEDSECRET' not in alice.go(C2 + '/search?q=FIXEDSECRET').text.split('<main')[1].replace('FIXEDSECRET”', '') and 'FIXEDSECRET' in gm.go(f'{C2}/note/aaaaaaaaaaa2').text)
os.chmod(shut_, 0o644); rebuild(); os.chmod(shut_, 0); t = gm.go(f'{W2}/note/aaaaaaaaaaa1'); check('a note whose file is locked later is not shown as empty', gm.status in (200, 422, 500) and 'may not read the file' in gm.text and 'SHUTWORDS' in open(shut_).read())
for d in ('Shut', 'Fixed'): os.chmod(os.path.join(home, d), 0o755)
import shutil
for d in ('Shut', 'Fixed', 'd' * 200): shutil.rmtree(os.path.join(home, d))
for f in (b'Locations/Shut File.md', b'Locations/Fine File.md', b'Locations/B\xe6d.md', b'images/B\xe6d.png'): os.remove(os.path.join(home.encode(), f))
check('and all is well again without them', rebuild() and count() == n0 and 'was skipped' not in gm.text)

# Login with Google and Discord, played by this
codes = {}
class Provider(http.server.BaseHTTPRequestHandler):
    def log_message(self, *a): pass
    def answer(self, status, data):
        self.send_response(status); self.send_header('Content-Type', 'application/json'); self.end_headers()
        self.wfile.write(json.dumps(data).encode())
    def do_POST(self):
        f = dict(urllib.parse.parse_qsl(self.rfile.read(int(self.headers['Content-Length'])).decode()))
        who, asked = codes.pop(f.get('code'), (None, {}))
        proof = base64.urlsafe_b64encode(hashlib.sha256(f.get('code_verifier', '').encode()).digest()).decode().rstrip('=')
        if who is None or f.get('client_secret') != 'the-secret' or f.get('client_id') != asked['client_id'] or f.get('redirect_uri') != asked['redirect_uri'] or proof != asked['code_challenge']:
            return self.answer(400, {'error': 'invalid_grant'})
        codes['token ' + f['code']] = who
        self.answer(200, {'access_token': f['code'], 'token_type': 'Bearer'})
    def do_GET(self):
        self.answer(200, codes.pop('token ' + self.headers['Authorization'][7:]))
threading.Thread(target=http.server.ThreadingHTTPServer(('', PORT), Provider).serve_forever, daemon=True).start()

def google(sub, mail='', verified=True, name='Astrid Å. <Berg>'):
    return 'google', {'sub': sub, 'email': mail, 'email_verified': verified, 'name': name}
def discord(id, mail='', verified=True, name='astrid_b'):
    return 'discord', {'id': id, 'email': mail, 'verified': verified, 'username': name, 'global_name': None}
def approve(b, who, **change):
    """What happens at the provider: the visitor says yes, and is sent back."""
    asked = dict(urllib.parse.parse_qsl(urllib.parse.urlsplit(b.headers['Location']).query))
    code = os.urandom(8).hex()
    codes[code] = who[1], asked
    return b.go(asked['redirect_uri'] + '?' + urllib.parse.urlencode({'code': code, 'state': asked['state'], **change}))
def through(b, who, query=''):
    b.go(f'/login/{who[0]}{query}')
    return approve(b, who)
def connect(b, who, **kw):
    b.post(f'/account/login/{who[0]}', '/account', action='connect', **kw)
    return approve(b, who) if b.status == 303 and 'Location' in b.headers else b

gm.post('/admin/email', '/admin', **{'from': 'noreply@example.com', 'to': 'gunnar@example.com'})
gm.post('/admin/sign-up', '/admin', action='off')
check('no buttons without keys', 'Continue with' not in Browser().go('/login').text and Browser().go('/login/google').status == 404)
check('only administrators add keys', try_post(alice, '/admin/login/google', client_id='the-client', client_secret='the-secret') == 404)
gm.post('/admin/login/google', '/admin', client_id='the-client', client_secret='')
check('both keys are needed', Browser().go('/login/google').status == 404)
gm.post('/admin/login/google', '/admin', client_id='the-client', client_secret='the-secret')
check('one can be on without the other', 'Continue with Google' in Browser().go('/login').text and 'Discord' not in Browser().go('/login').text and Browser().go('/login/discord').status == 404)
gm.post('/admin/login/discord', '/admin', client_id='the-client', client_secret='the-secret')
check('the secret is not shown', 'the-client' in gm.text and 'the-secret' not in gm.text)
b = Browser().go('/login/google')
away = b.headers['Location']
check('sent to the provider, and back to this site', b.status == 303 and urllib.parse.quote(BASE + '/login/google/back', '') in away and 'state=' in away and 'S256' in away and 'the-secret' not in away)
x = Browser().go('/login/google', headers={'Host': 'evil.example'})
check('a faked address is not used', x.status == 400 and BASE in x.text and 'evil' not in x.text)
check('a stranger gets nowhere', 'No account here is connected' in through(Browser(), google('g-1', 'astrid@example.com')).text and b.go('/welcome').path == '/login')

G = google('g-gunnar', 'gunnar@example.com')
check('the same email address is not enough', 'already uses gunnar@example.com' in through(b, G).text and b.go('/account').path == '/login')
gm.post('/account/login/google', '/account', action='connect', current='wrong')
check('connecting needs the password', gm.path == '/account' and 'not right' in gm.text)
check('and a form from this site', gm.go('/account/login/google', {'action': 'connect', 'current': PW}).status == 400)
check('the account page may send people on, others may not', '/login' not in gm.go('/account').headers['Content-Security-Policy'] and re.search(r"form-action 'self' http", gm.headers['Content-Security-Policy']) and "form-action 'self';" in gm.go('/').headers['Content-Security-Policy'])
seen = mails()
connect(gm, G, current=PW)
told = new_mail(seen)
check('connected, and told by email', gm.path == '/account' and 'Connected to <strong>gunnar@example.com' in gm.text and told and 'Google account' in told[2])
check('login with Google', through(b, G).path == '/?login=done' and 'Gunnar' in b.text)
# An attacker sends the victim a link that carries the attacker's own finished login.
x, victim = Browser(), Browser()
x.go('/login/google'); asked = dict(urllib.parse.parse_qsl(urllib.parse.urlsplit(x.headers['Location']).query))
codes['abc'] = G[1], asked
victim.go(asked['redirect_uri'] + '?code=abc&state=' + asked['state'])
check('a login cannot be moved to another browser', 'started in another window' in victim.text and victim.go('/account').path == '/login')
x.go('/login/google')
check('a wrong state is refused', 'started in another window' in approve(x, G, state='0' * 48).text and x.go('/account').path == '/login')
x.go('/login/google')
check('a wrong code is refused', 'did not confirm who you are' in approve(x, G, code='nonsense').text)
x.go('/login/google')
check('saying no is fine', 'did not finish' in approve(x, G, code='', error='access_denied').text)
x.go('/login/google'); loc = x.headers['Location']; approve(x, G); x.post('/logout', '/')
x.headers = {'Location': loc}
check('an answer works once', 'started in another window' in approve(x, G).text)
connect(alice, G, current='a whole new password')
check('one Google account, one account here', 'connected to another account' in alice.text and 'Not connected' in alice.text)

# With an invite
gm.post(C + '/invites', C + '/settings', role='player')
link = re.search(r'value="http[^"]+(/invite/(\w+))"', gm.text)
new = Browser().go(link[1])
check('the invite has the buttons', f'/login/discord?invite={link[2]}"' in new.text)
D = discord('d-astrid', 'gunnar2@example.com', False)
through(new, D, '?invite=' + link[2])
check('a new person chooses a username', new.path == '/welcome' and 'Æsir Rising' in new.text and 'value="astrid_b"' in new.text)
check('not one that is taken', new.post('/welcome', username='alice').status == 422 and 'taken' in new.text)
check('and is in, without approval', new.post('/welcome', username='Astrid').path == C and not requests())
check('an unconfirmed address is not saved', 'gunnar2@' not in gm.go('/admin').text and 'gunnar2@' not in new.go('/account').text)
check('without a password there is none to guess', Browser().post('/login', username='Astrid', password='').status == 422 and 'Choose a password' in new.go('/account').text)
new.post('/account/login/discord', '/account', action='disconnect')
check('the only way in cannot be removed', 'Choose a password first' in new.text)
new.post('/account', password=PW)
check('a password can be added', Browser().post('/login', username='Astrid', password=PW).path == '/?login=done')
new.post('/account/login/discord', '/account', action='disconnect', current=PW)
check('then Discord can be disconnected', 'Disconnected' in new.text and 'No account here' in through(Browser(), D).text)
member = through(Browser(), G, '?invite=' + link[2])
check('someone known goes on to the invite', member.path == link[1] and 'Join as Gunnar' in member.text)

# With approval
gm.post('/admin/sign-up', '/admin', action='on')
A = google('g-1', 'astrid@example.com')
new = Browser()
check('an address must be confirmed at the provider', 'no confirmed email address' in through(new, google('g-2', 'x@example.com', False)).text)
through(new, A)
check('strangers can ask when sign-up is open', new.path == '/welcome' and 'value="Astrid Å. Berg"' in new.text and '&lt;Berg&gt;' not in new.text)
seen = mails()
new.post('/welcome', username='Astrid Berg', message='GOOGLETEXT')
told = new_mail(seen)
check('the administrator is told', told and told[0] == 'gunnar@example.com' and 'GOOGLETEXT' in told[2] and new.path == '/login' and new.go('/account').path == '/login')
check('they must wait', 'waiting for an administrator' in through(new, A).text and new.go('/account').path == '/login' and new.post('/login', username='Astrid Berg', password='').status == 422)
rid = requests()['Astrid Berg']
check('the administrator sees where they come from', 'through Google' in gm.text)
gm.post(f'/admin/sign-up/{rid}', '/admin', action='approve')
check('approved, and in with Google', through(new, A).path == '/?login=done' and 'astrid@example.com' in new.go('/account').text and new.go(C).status == 404)
uid = re.search(r'</span> Astrid Berg.*?/admin/users/(\d+)', gm.go('/admin').text, re.S)[1]
gm.post(f'/admin/users/{uid}', '/admin', action='toggle_active')
check('a disabled account stays closed', 'disabled' in through(Browser(), A).text and new.go('/account').path == '/login')
gm.post('/admin/login/google', '/admin', client_id='the-client', client_secret='')
check('the secret is kept when left empty', through(Browser(), G).path == '/?login=done')
gm.post('/admin/login/google', '/admin', action='off')
check('turned off again', Browser().go('/login/google').status == 404 and 'Continue with Google' not in Browser().go('/login').text and 'turned off on this site' in gm.go('/account').text)

# The randomizer
def inp(b, name): m = re.search(rf'name="{re.escape(name)}" value="([^"]*)"', b.text); return html.unescape(m[1]) if m else None
def alltags(b, name): return [html.unescape(x) for x in re.findall(rf'name="{re.escape(name)}" value="([^"]*)"', b.text)]
gm.post('/worlds/new', name='Dice World', system='drawsteel'); XW = gm.path
check('a new world asks about its random tables', 'Random tables for Dice World' in gm.text and 'value="keep"' in gm.text)
gm.post(XW + '/tables', XW, answer='change'); ok = gm.path.split('#')[0] == XW + '/tables' and 'Random tables for' not in gm.go(XW).text; check('once, and leads to the lists', ok)
gm.post('/campaigns/new', name='Dice Campaign', summary='', world_name='Fifth World', world_id='0', system='dnd5e'); XC = gm.path; ok = 'Random tables for Fifth World' in gm.text; gm.post(XC + '/tables', XC, answer='keep')
check('also one that is made with a campaign', ok and gm.path == XC and 'Random tables for' not in gm.text)
T = XC + '/tables'; NF = ['name', 'gender', 'age', 'ancestry', 'alignment', 'profession', 'challenge', 'attitude', 'interest', 'patience', 'physical', 'personality', 'background', 'romance', 'relationship', 'motivation', 'goal']
def npc(b=gm, path=None): b.go((path or T) + '/npc'); return {k: inp(b, k) for k in NF}
many = [npc() for _ in range(25)]
check('an NPC has everything', all(all(x.values()) for x in many) and len({x['name'] for x in many}) > 15 and all(3 <= int(x[k]) <= 12 for x in many for k in ('interest', 'patience')) and {x['romance'] for x in many} == {'Yes', 'No'} and {x['challenge'] for x in many} <= {'High', 'Medium', 'Low'})
check('without players nobody is named', not any('Alice' in x['relationship'] for x in many) and any('one of the characters' in x['relationship'] for x in many))
gm.post(XC + '/invites', XC + '/settings', role='player'); xi = re.search(r'value="http[^"]+?(/invite/\w+)"', gm.text)[1]; alice.go(xi); alice.post(xi, xi)
gm.post(XC + '/invites', XC + '/settings', role='observer'); xi = re.search(r'value="http[^"]+?(/invite/\w+)"', gm.text)[1]; bob.go(xi); bob.post(xi, xi)
rel = [npc()['relationship'] for _ in range(40)]; check('it can know a player of the campaign, not an observer', any('Alice' in r and r.startswith('Old') for r in rel) and any('Alice' in r and r.startswith('New') for r in rel) and 'None' in rel and not any('Bob' in r or 'Gunnar' in r for r in rel))
base = npc(); gm.post(T + '/npc', T + '/npc', **base, roll='goal'); now = {k: inp(gm, k) for k in NF}; check('one thing is rolled again, the rest stays', {k: v for k, v in now.items() if k != 'goal'} == {k: v for k, v in base.items() if k != 'goal'})
gm.post(T + '/npc', T + '/npc', **{**base, 'name': 'KEEPNAME', 'gender': 'Male', 'ancestry': 'Elf'}, roll='age'); ok = inp(gm, 'name') == 'KEEPNAME'; gm.post(T + '/npc', T + '/npc', **{**base, 'name': 'KEEPNAME'}, roll='ancestry'); check('a new ancestry gives a new name', ok and inp(gm, 'name') not in ('KEEPNAME', ''))
gm.post(T + '/npc', T + '/npc', **{**base, 'name': 'Dicey <b>Npc', 'goal': 'NPCGOAL ::: x', 'physical': 'NPCLOOK'}, action='save'); dn = gm.path; t = gm.text
check('it becomes a note, hidden and in parts', '/note/' in dn and 'Dicey &lt;b&gt;Npc' in t and 'NPCGOAL' in t and t.count('class="secret') == 4 and base['profession'] in t and alice.go(dn).status == 404 and alice.go(T).status == 404)
reveal(dn, '', '0'); check('revealed, the rest of it stays hidden', 'NPCLOOK' in alice.go(dn).text and not any(x in alice.text for x in ('NPCGOAL', 'What they want', 'Romantic')))
check('a name that is taken is explained', gm.post(T + '/npc', T + '/npc', **{**base, 'name': 'Dicey <b>Npc'}, action='save').status == 422 and 'already a note' in gm.text and inp(gm, 'goal') == base['goal'])
check('players and observers cannot use any of it', all(b.go(T + p).status == 404 for b in (alice, bob) for p in ('', '/npc', '/encounter', '/ancestries', '/new', '/edit/age', '/roll/age')) and all(try_post(b, T + p, name='x', lines='x', answer='keep') == 404 for b in (alice, bob) for p in ('', '/npc', '/encounter', '/ancestries', '/new', '/edit/age')) and 'Randomizer' not in alice.go(XC).text)
gm.post(XC + '/view-as', XC, **{'as': '0'}); ok = gm.go(T).status == 404 and 'Randomizer' not in gm.go(XC).text; gm.post(XC + '/view-as', XC, **{'as': ''}); check('nor the game master while looking as one', ok)

# The ancestries follow the system of the world
t5, td = gm.go(T + '/ancestries').text, gm.go(XW + '/tables/ancestries').text; check('ancestries follow the game system', 'Aasimar' in t5 and 'Hakaan' not in t5 and 'Hakaan' in td and 'Aasimar' not in td)
def anc(*rows, h=None): gm.go(T + '/ancestries'); return gm.post(T + '/ancestries', T + '/ancestries', hash=inp(gm, 'hash') if h is None else h, **{f'a[{i}][{k}]': v for i, r in enumerate(rows) for k, v in r.items()})
anc(dict(name='Moonfolk', weight='2', female='Luna', male='Lunar\nMoon', any='', family='of the Moon')); xs = [npc() for _ in range(6)]
check('they can be changed', all(x['ancestry'] == 'Moonfolk' and re.fullmatch('(Luna|Lunar|Moon) of the Moon', x['name']) and (x['gender'] != 'Female' or x['name'].startswith('Luna ')) for x in xs))
check('and mistakes are explained', anc(dict(name='X', weight='1')).status == 422 and anc().status == 422 and anc(dict(name='A', any='b'), h='old').status == 422 and npc()['ancestry'] == 'Moonfolk')
gm.post(T + '/ancestries', T + '/ancestries', hash=inp(gm.go(T + '/ancestries'), 'hash'), action='reset'); check('and come back', 'Aasimar' in gm.go(T + '/ancestries').text and 'Moonfolk' not in gm.text)

def lines(id, text, name='', **kw): gm.go(f'{T}/edit/{id}'); return gm.post(f'{T}/edit/{id}', f'{T}/edit/{id}', hash=kw.pop('hash', inp(gm, 'hash')), lines=text, name=name, **kw)
lines('profession', 'Lamplighter\n\n  Lamplighter  *3 '); check('a list can be changed for the whole world', npc()['profession'] == 'Lamplighter' and '2 lines, changed' in gm.go(T).text)
check('two people cannot overwrite each other here', lines('profession', 'LOST', hash='').status == 422 and 'LOST' in gm.text and npc()['profession'] == 'Lamplighter')
lines('profession', 'x', action='delete'); check('and the ready-made one comes back', 'Magewright' in gm.go(T + '/edit/profession').text)
check('a mix has to make sense', lines('mix', 'Nonsense = many dragons').status == 422 and 'many dragons' in gm.text)

gm.post(T + '/new', T + '/new', name='Weather', lines='{2-3} days of RAINWORD for {player} near [[Dicey Npc]]\n<b>never</b> {2d6}'); wt = gm.path
seen = ''.join(gm.go(wt + '?times=20').text.split('<main')[1] for _ in range(3)); check('a table of ones own', wt == T + '/roll/weather' and re.search('[23] days of RAINWORD for Alice', seen) and '&lt;b&gt;never' in seen and '<b>never' not in seen and '{' not in seen.split('class="rolled"')[1].split('</ol>')[0])
gm.post(T + '/new', T + '/new', name='Day', lines='Today: {weather}'); check('can roll on another', re.search('Today: (.*RAINWORD|&lt;b)', gm.text))
check('names are not used twice', all(gm.post(T + '/new', T + '/new', name=n, lines='x').status == 422 for n in ('weather', 'Age', 'Player', '', 'a{b}')) and gm.post(T + '/new', T + '/new', name='Empty', lines=' ').status == 422)
lines('weather', 'SUNWORD', 'Skies'); ok = 'SUNWORD' in gm.text and 'Skies' in gm.go(T).text; lines('weather', 'x', action='delete'); check('it can be changed and deleted', ok and 'Skies' not in gm.go(T).text and gm.go(wt).status == 404)
zx = export(gm, XC); check('tables are in an export', 'Today' in zx['world/.tables/day.yaml'].decode() and not any('weather' in n for n in zx))
confirm(gm, bring(gm, packed({**zx, 'world/.tables/../evil.yaml': 'x', 'world/.tables/evil.php': 'x'})), 'Dice Copy', {'Alice': '', 'Bob': ''} if 'Bob' in whos(gm) else {}); XX = (opened(gm) + ['/c/x'])[0]; check('and come with an import', 'Day' in gm.go(XX + '/tables').text and 'Today: ' in gm.go(XX + '/tables/roll/day').text and 'Random tables for' not in gm.go(XX).text)

# Encounters from the opponents that are there
def foe(title, tags='', cr='', **kw): gm.post(XC + '/new', XC + '/new?type=opponent', title=title, type='opponent', body='FOETEXT', scope='world', parent='', aliases='', tags=tags, properties='', **(stat('dnd5e', Challenge_Rating=cr, Hit_Points='33') if cr else {}), **kw); return gm.path
gm.go(T + '/encounter'); check('without opponents there are places to fill', set(alltags(gm, 'foe[]')) == {''} and 'Write your first opponent' in gm.text and '>Dicey' not in gm.text.split('<main')[1])
for a in (('Dragon Solo', 'solo', '10'), ('Orc Elite', 'elite, orcs', '4'), ('Orc Plain', 'orcs', '1'), ('Wolf Plain', 'beast', '1/4'), ('Rat Mook', 'mook', '0')): foe(*a)
foe('Innkeeper'); foe('Mayor', 'npc', '1')
def enc(mix, roll='foes', b=gm, **kw): gm.post(T + '/encounter', T + '/encounter', **{'players': '5', 'mix': mix, 'encounter-goal': 'Hold the Line', 'blockers': '4', 'elevation': '2', 'terrain': '75%', 'tag': '', 'from': '', 'to': '', 'title': '', 'roll': roll, **kw}); return list(zip(alltags(gm, 'kind[]'), alltags(gm, 'foe_count[]'), alltags(gm, 'foe[]')))
check('monsters suit the mix and the number of players', enc('1 solo, 1 elite, players*4 minions') == [('solo', '1', 'Dragon Solo'), ('elite', '1', 'Orc Elite'), ('minion', '20', 'Rat Mook')])
check('their statistics are shown', gm.text.count('<dd>33</dd>') == 3 and '<dd>10</dd>' in gm.text)
check('two of a kind differ when they can, and people are left out', all({x[2] for x in enc('2 standard, 2 standard')} == {'Orc Plain', 'Wolf Plain'} for _ in range(5)))
check('a tag and a level narrow it down', enc('1 standard', tag='Orcs')[0][2] == 'Orc Plain' and enc('1 standard', to='1/2')[0][2] == 'Wolf Plain' and enc('1 solo', **{'from': '11'})[0][2] == '' and enc('1 standard', **{'from': '1/2', 'to': '2'})[0][2] == 'Orc Plain')
check('a mix that cannot be read is explained', enc('a few rats') == [] and 'a few rats' in html.unescape(gm.text.split('role="alert">')[1][:200]))
gm.go(T + '/encounter'); check('everything is rolled', 1 <= int(inp(gm, 'blockers')) <= 10 and 1 <= int(inp(gm, 'elevation')) <= 4 and inp(gm, 'terrain') in ('25%', '50%', '75%', '100%') and inp(gm, 'encounter-goal') and inp(gm, 'mix') and alltags(gm, 'foe[]') and inp(gm, 'players') == '1')
sv = {'kind[]': ['elite', 'solo'], 'foe_count[]': ['2', '1'], 'foe[]': ['Orc Elite', ''], 'action': 'save', 'roll': ''}
enc('Pair = 2 elite, 1 solo', **sv); en = gm.path; t = gm.text; check('it becomes an encounter', '/note/' in en and '<h1' in t and 'Hold the Line' in t and 'Orc Elite</a>' in t and '>66<' in t and 'Still to choose: 1 solo' in t and 'Walkable terrain: 75%' in t and alice.go(en).status == 404)
enc('1 elite', **sv); check('a second one gets a title of its own', 'Hold the Line 2' in gm.text and gm.path != en)
reveal(en, '', '0'); check('players never see its opponents', 'Hold the Line' in alice.go(en).text and 'Orc Elite' not in alice.text)
gm.go(XW + '/tables/encounter'); ok = gm.status == 200 and not any(x in gm.text for x in ('Dragon Solo', 'Orc Plain')); gm.go(W + '/tables/npc'); check('a world has its own, and chooses among the campaigns one runs', ok and 'value="aesir-rising"' in gm.text and any('Alice' in (gm.go(W + '/tables/npc?with=aesir-rising'), inp(gm, 'relationship'))[1] for _ in range(40)) and not any('Alice' in npc(path=W + '/tables')['relationship'] for _ in range(15)))
check('a library has none', gm.go(R + '/tables').status == 404 and 'Randomizer' not in gm.go(R).text)

# Themes
def look(b, p): m = re.search(r'assets/themes/([a-z-]+)\.css', b.go(p).text.split('</head>')[0]); return m[1] if m else ''
def pick(b, where, id, page=None): return b.post(where + '/theme', page or where + '/settings', theme=id)
check('the plain look is the default', look(gm, '/') == look(gm, C) == look(anon := Browser(), '/login') == '')
pick(gm, XW5 := '/w/fifth-world', 'old-manuscript'); ok = look(gm, XW5) == look(gm, XC) == look(alice, XC) == 'old-manuscript'; check('a world has a theme, and its campaigns follow', ok and look(gm, XW) == look(gm, '/') == '')
pick(gm, XC, 'starship'); check('a campaign can have its own', look(alice, XC) == 'starship' and look(gm, XW5) == 'old-manuscript' and 'checked' in gm.go(XC + '/settings').text.split('value="starship"')[1][:120])
check('only the game master and the owner choose', try_post(alice, XC + '/theme', theme='') == 404 and try_post(alice, XW5 + '/theme', theme='') == 404 and try_post(bob, XC + '/theme', theme='') == 404 and try_post(gm, R + '/theme', theme='') == 404)
check('only themes that exist', try_post(gm, XC + '/theme', theme='../evil') == 422 and look(gm, XC) == 'starship')
t = bob.go(XW5).text; check('"Page not found" does not tell that there is one', bob.status == 404 and t == bob.go('/w/no-such-world').text and 'themes/' not in t)
pick(alice, '/account', 'high-contrast', '/account'); ok = look(alice, XC) == look(alice, '/') == look(alice, C) == 'high-contrast'; check('people can keep to one of their own', ok and look(gm, XC) == 'starship')
pick(alice, '/account', '', '/account'); check('and follow the others again', look(alice, XC) == 'starship' and look(alice, '/') == '')
ok = try_post(alice, '/admin/theme', theme='starship') != 200; pick(gm, '/admin', 'old-school-blue', '/admin'); check('administrators choose for the site', ok and look(anon, '/login') == look(gm, '/') == look(gm, XW) == 'old-school-blue' and look(gm, XC) == 'starship')
pick(gm, '/admin', 'djevellama', '/admin'); pick(gm, W, 'old-manuscript'); ok = look(anon, '/wiki/midgard') == 'old-manuscript'; check('the public wiki looks like its world', anon.status == 200 and ok)
pick(gm, W, ''); check('until it follows the site', look(anon, '/wiki/midgard') == '')
confirm(gm, bring(gm, packed(export(gm, XC))), 'Theme Copy', {}); check('themes are in an export', look(gm, (opened(gm) + ['/c/x'])[0]) == 'starship' and 'old-manuscript' == look(gm, '/w/theme-copy'))
check('the style sheets are there', all(anon.go(f'/assets/themes/{t}.css').status == 200 for t in ('old-school-blue', 'old-manuscript', 'starship', 'high-contrast')))

# Themes made for a world
def sheet(b, p): m = re.search(r'<link rel="stylesheet" href="([^"]+)" data-theme>', b.go(p).text); return html.unescape(m[1])[len(urllib.parse.urlparse(BASE).path):] if m else ''
TC = {f'{m}[{k}]': v for m, cs in {'light': ('#fdf6e3', '#223344', '#552200', '#114477', '#123321', '#884400', '#ffcc00'), 'dark': ('#101418', '#eeeeee', '#ffddaa', '#99ccff', '#000000', '#335577', '#ffcc00')}.items() for k, v in zip(('page', 'ink', 'heading', 'link', 'rail', 'accent', 'mark'), cs)}
def make(b, where, page=None, file=b'', **kw):
    b.go(page or where + '/theme/new'); d = {**TC, 'hash': b.field('hash') if 'name="hash"' in b.text else '', 'mode': 'both', 'size': 'normal', 'headings': 'fraunces', 'notes': 'garamond', 'rest': 'barlow', 'shown': 'cover', 'clear': '10', '_csrf': b.field('_csrf'), **kw}
    body = b''.join(f'--XX\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode() for k, v in d.items()) + b'--XX\r\nContent-Disposition: form-data; name="image"; filename="' + (b'x.png' if file else b'') + b'"\r\nContent-Type: application/octet-stream\r\n\r\n' + file + b'\r\n--XX--\r\n'
    r = b.o.open(urllib.request.Request(BASE + (page or where + '/theme/new'), body, {'Content-Type': 'multipart/form-data; boundary=XX'}))
    b.status, b.text, b.path = r.status, r.read().decode(), r.url[len(BASE):]; return b.path
def raw(b, p):
    try: r = b.o.open(BASE + p); return r.status, r.read(), r.headers
    except urllib.error.HTTPError as e: return e.code, e.read(), e.headers
PNG2 = base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==')
t1 = make(gm, XC, name='Salt & Iron', use='1', file=PNG2); check('a game master makes a theme', t1 == XC + '/theme/edit/salt-iron' and 'Theme saved, and in use' in gm.text and 'Hard to read' not in gm.text.split('data-warnings')[1][:60])
sh = sheet(alice, XC); css = raw(alice, sh); pic = re.search(r'url\("([^"]+/picture/[^"]+)"\)', css[1].decode()); pic = pic[1][len(urllib.parse.urlparse(BASE).path):] if pic else ''
check('players see it', sh.startswith(XC + '/theme/css/salt-iron?v=') and css[0] == 200 and css[2]['Content-Type'].startswith('text/css') and '--page: light-dark(#fdf6e3, #101418);' in css[1].decode() and 'immutable' in css[2]['Cache-Control'] and raw(alice, pic)[0] == 200 and raw(alice, pic)[2]['Content-Type'] == 'image/png')
check('others cannot fetch it', raw(Browser(), sh)[1][:5] != css[1][:5] and raw(carl, sh)[0] == raw(carl, pic)[0] == 404)
t2 = make(gm, XC, name='Spoiler'); ok = raw(gm, XC + '/theme/css/spoiler')[0] == 200; check('players cannot fetch one that is not in use', ok and raw(alice, XC + '/theme/css/spoiler')[0] == 404 and raw(alice, XC + '/theme/css/nothing')[0] == 404)
check('players cannot make or change one', all(alice.go(XC + p).status == 404 for p in ('/theme/new', '/theme/edit/spoiler')) and all(try_post(alice, XC + p, name='x') == 404 for p in ('/theme/new', '/theme/edit/spoiler', '/theme/preview')) and 'Make a theme' not in alice.go(XC).text and gm.go(R + '/theme/new').status == 404)
gm.post(XC + '/theme/preview', XC + '/theme/new', **{**TC, 'light[ink]': '#eeeeee', 'mode': 'light', 'has_picture': '1'}); pv = json.loads(gm.text); check('a preview has all colours, and says what is hard to read', pv['values']['page'] == 'light-dark(#fdf6e3, #101418)' and 'PICTURE' in pv['values']['page-image'] and len(pv['warnings']) == 1 and 'text is hard' in pv['warnings'][0])
pick(gm, XW5, 'own:spoiler'); ok = sheet(gm, XW5).startswith(XW5 + '/theme/css/spoiler'); gm.post(XC + '/theme', XC + '/settings', theme=''); check('a world can use one, and its campaigns follow', ok and sheet(alice, XC).startswith(XC + '/theme/css/spoiler') and raw(alice, sheet(alice, XC))[0] == 200 and 'Now Spoiler' in gm.go(XC + '/settings').text)
check('it belongs to its world', try_post(gm, W + '/theme', theme='own:spoiler') == 422 and try_post(gm, '/account/theme', theme='own:spoiler') == 422 and try_post(gm, '/admin/theme', theme='own:spoiler') == 422)
gm.go(XC + '/theme/edit/spoiler'); hs = gm.field('hash'); gm.post(XC + '/theme/edit/spoiler', XC + '/theme/edit/spoiler', name='Renamed', hash=hs, **{'light[page]': '#ffffff'}); ok = 'Renamed' in gm.text
check('two people cannot overwrite each other, or use a name twice', ok and gm.post(XC + '/theme/edit/spoiler', XC + '/theme/edit/spoiler', name='Lost', hash=hs).status == 422 and 'Someone else' in gm.text and gm.post(XC + '/theme/new', XC + '/theme/new', name='salt & iron').status == 422 and gm.post(XC + '/theme/new', XC + '/theme/new', name=' ').status == 422)
pick(gm, XC, 'own:salt-iron'); zt = export(gm, XC); check('made themes are in an export, with their picture', 'world/.themes/salt-iron.yaml' in zt and any(n.startswith('world/.themes/salt-iron-') for n in zt))
confirm(gm, bring(gm, packed({**zt, 'world/.themes/evil.php': 'x', 'world/.themes/x.png.yaml': 'x'})), 'Made Copy', {}); mc = (opened(gm) + ['/c/x'])[0]; ms = sheet(gm, mc); mcss = raw(gm, ms)[1].decode(); mp = re.search(r'url\("([^"]+/picture/[^"]+)"\)', mcss)
check('and come with an import', ms.startswith(mc + '/theme/css/salt-iron') and mp and raw(gm, mp[1][len(urllib.parse.urlparse(BASE).path):])[0] == 200 and sheet(gm, '/w/made-copy').startswith('/w/made-copy/theme/css/spoiler'))
make(gm, W, name='Wiki look', use='1'); ws = sheet(anon, '/wiki/midgard'); check('the public wiki can have one', ws.startswith('/wiki/midgard/theme/css/wiki-look') and raw(anon, ws)[0] == 200 and raw(anon, '/wiki/midgard/theme/css/other')[0] == 404 and raw(anon, '/wiki/fifth-world/theme/css/spoiler')[0] == 404)
def drop(where, id): gm.go(f'{where}/theme/edit/{id}'); return gm.post(f'{where}/theme/edit/{id}', f'{where}/theme/edit/{id}', hash=gm.field('hash'), action='delete')
drop(W, 'wiki-look'); drop(XC, 'salt-iron'); check('a deleted one is no longer used', sheet(anon, '/wiki/midgard') == '' and sheet(alice, XC).startswith(XC + '/theme/css/spoiler') and raw(alice, pic)[0] == 404 and gm.go(XC + '/theme/edit/salt-iron').status == 404)
drop(XC, 'spoiler'); check('and the plain look comes back', sheet(alice, XC) == '' and alice.status == 200)

# Theme packages
TP = '/admin/themes'
def install(b, files, name='x.zip', **kw):
    b.go(TP); d = {'_csrf': b.field('_csrf'), **kw}; data = files if isinstance(files, bytes) else packed(files)
    body = b''.join(f'--XX\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode() for k, v in d.items()) + f'--XX\r\nContent-Disposition: form-data; name="file"; filename="{name}"\r\nContent-Type: application/zip\r\n\r\n'.encode() + data + b'\r\n--XX--\r\n'
    try: r = b.o.open(urllib.request.Request(BASE + TP, body, {'Content-Type': 'multipart/form-data; boundary=XX'}))
    except urllib.error.HTTPError as e: r = e
    b.status, b.text = r.status, r.read().decode(); m = re.search(r'role="alert">([^<]+)', b.text); return html.unescape(m[1]) if m else ''
FONT = b'wOF2' + bytes(40)
frost = {'theme.yaml': 'name: Frost <b>\nabout: Silver & blue\nauthor: Ann', 'theme.css': ':root { --page: #eef4f8; --ink: #dddddd; --page-image: url(pictures/snow.png) }\n@font-face { font-family: F; src: url("fonts/f.woff2") }', 'pictures/snow.png': PNG2, 'fonts/f.woff2': FONT, 'fonts/OFL.txt': 'LICENCETEXT', 'run.php': '<?php', 'unused.png': PNG2}
check('theme packages are for administrators', alice.go(TP).status == 404 and alice.go(TP + '/example/starship').status == 404 and try_post(alice, TP, replace='1') == 404 and try_post(alice, TP + '/frost-b/remove') == 404 and Browser().go(TP).path == '/login')
why = {k: install(gm, v) for k, v in {'zip': b'hello', 'theme.css': {'a.txt': 'x'}, 'another site': {'theme.css': 'a{b:url(https://x/)}'}, 'not in the package': {'theme.css': 'a{b:url(x.png)}'}, 'what its name says': {'theme.css': 'a{b:url(x.png)}', 'x.png': '<?php'}, 'WOFF2': {'theme.css': 'a{b:url(x.svg)}', 'x.svg': '<svg/>'}, '@import': {'theme.css': '@import "x.css";', 'x.css': ''}}.items()}
check('other packages are refused, and say why', all(k.lower() in v.lower() for k, v in why.items()) and gm.status == 422 and 'No packages are installed' in gm.text)
check('a package is installed', install(gm, {**{'Frost/' + k: v for k, v in frost.items()}, '__MACOSX/Frost/._theme.css': 'x'}) == '' and 'Frost &lt;b&gt;' in gm.text and 'Silver &amp; blue' in gm.text and 'Made by Ann' in gm.text and 'text is hard to read' in gm.text and 'Not in use' in gm.text)
names = os.listdir(next(d for d in (MAIL + '/../themes', MAIL + '/../../rpg/data/themes') if os.path.exists(d)) + '/frost-b'); check('only what it uses is kept, and its licence', sorted(n.split('.')[-1] for n in names) == ['css', 'png', 'txt', 'woff2', 'yaml'])
gm.post('/admin/theme', '/admin', theme='pack:frost-b'); fs = sheet(Browser(), '/login'); css = raw(Browser(), fs); files = re.findall(r'url\("([0-9a-f]{16})"\)', css[1].decode())
check('the whole site can have it', fs.startswith('/theme/frost-b/css?v=') and css[0] == 200 and len(files) == 2 and [raw(Browser(), '/theme/frost-b/' + f)[2]['Content-Type'] for f in files] == ['image/png', 'font/woff2'] and 'Used by the site' in gm.go(TP).text)
check('nothing else in it can be fetched', all(raw(Browser(), '/theme/frost-b/' + x)[0] == 404 for x in ('0123456789abcdef', 'about', 'theme')) and raw(Browser(), '/theme/nothing/css')[0] == 404)
check('there is always a way around it', sheet(gm, TP) == '' and sheet(Browser(), '/login?theme=none') == sheet(gm, '/admin?theme=none') == '' and sheet(gm, '/admin') == fs)
pick(gm, '/admin', 'djevellama'); pick(gm, XC, 'pack:frost-b'); pick(alice, '/account', 'pack:frost-b'); check('a campaign and a person can have it', sheet(gm, XC) == fs and sheet(alice, '/') == fs and 'You see Frost' not in gm.go(XC + '/settings').text and '1 campaign, 1 person' in gm.go(TP).text)
check('it is not replaced without asking', 'already installed' in install(gm, {**frost, 'theme.css': 'a{}'}) and install(gm, {**frost, 'theme.css': ':root{--page:#fff}'}, replace='1') == '' and sheet(gm, XC) not in ('', fs) and raw(gm, sheet(gm, XC))[1] == b':root{--page:#fff}')
ex = zipfile.ZipFile(io.BytesIO(raw(gm, TP + '/example/starship')[1])); check('a ready-made theme can be downloaded and installed', {'theme.yaml', 'theme.css', 'fonts/LICENSE-OFL.txt'} <= set(ex.namelist()) and install(gm, {n: ex.read(n) for n in ex.namelist()}, 'ex.zip') == '' and 'My Starship' in gm.text and raw(gm, TP + '/example/nothing')[0] == 404)
check('a package without a name is called after its file', install(gm, {'style.css': 'a{}'}, 'Dusk_light.zip') == '' and 'Remove Dusk light' in gm.text)
gm.post(TP + '/frost-b/remove', TP); check('removed, and no longer used', 'Removed' in gm.text and sheet(gm, XC) == sheet(alice, '/') == '' and raw(gm, fs)[0] == 404)
pack_css = raw(gm, '/theme/my-starship/css')[1]; check('others are left alone', pack_css and 'My Starship' in gm.go('/account').text)

# Content packs
def give(b, where, files, as_='packs/upload'):
    b.go(where + '/packs'); tok = re.search(r'name="_csrf" value="(\w+)"', b.text)[1]; data = files if isinstance(files, bytes) else packed(files)
    body = f'--XX\r\nContent-Disposition: form-data; name="_csrf"\r\n\r\n{tok}\r\n--XX\r\nContent-Disposition: form-data; name="file"; filename="p.zip"\r\n\r\n'.encode() + data + b'\r\n--XX--\r\n'
    try: r = b.o.open(urllib.request.Request(BASE + where + '/' + as_, body, {'Content-Type': 'multipart/form-data; boundary=XX'}))
    except urllib.error.HTTPError as e: r = e
    b.status, b.text, b.path = r.status, r.read().decode(), r.url[len(BASE):]; return b.path
def asked(b): return {html.unescape(n): (i, re.findall(r'<option value="(\w+)"', o), re.search(r'value="(\w+)" selected', o)[1]) for i, n, o in re.findall(r'name="do\[(\d+)\]" aria-label="What to do with ([^"]*)">(.*?)</select>', b.text)}
def add_(b, at, state=None, **how):
    b.go(at); q = asked(b); return b.post(at, at, state=state or b.field('state'), **{f'do[{i}]': how.get(n, how.get('_', d)) for n, (i, _, d) in q.items()})
def oops(b): m = re.search(r'role="alert">([^<]+)', b.text); return html.unescape(m[1]) if m else ''
about = json.dumps({'format': 1, 'name': 'Salt <Pack>', 'about': 'For sea & salt', 'author': 'Ann'})
pack = {'djevellama-pack.json': about, 'fields/own-12ab34cd.yaml': 'name: Salt Rules\ntotals: [Brine]\ntypes:\n  opponent:\n    - {name: Seen, open: true, fields: [Brine]}\n    - {name: Kept, open: false, fields: [PACKSECRET]}',
    'fields/dnd5e.yaml': 'types:\n  item:\n    - {name: Salted, open: true, fields: [Saltiness]}', 'tables/rumour.yaml': 'name: Salt rumours\nentries: [RUMOURONE, "{Gender} sailor"]', 'tables/terrain.yaml': 'entries: [SALTFLAT]',
    'ancestries.yaml': 'ancestries:\n  - {name: Saltling, weight: 2, any: [Brino, Salta]}', 'templates/Locations.md': '---\ntags: [salty]\n---\nPACKTEMPLATE <b>', 'themes/salt.yaml': "name: Salt\nmode: light\nlight: {page: '#eeffee'}\npicture: salt.png", 'themes/salt.png': PNG2, 'evil.php': 'x', '../up.yaml': 'x'}
gm.post('/worlds/new', name='Pack One', system='dnd5e'); P1 = gm.path; gm.post('/worlds/new', name='Pack Two', system='dnd5e'); P2 = gm.path
check('packs are for those who run a game', alice.go(C + '/packs').status == 404 and try_post(alice, C + '/packs', name='x') == 404 and try_post(alice, C + '/packs/upload') == 404 and alice.go(P1 + '/packs').status == 404 and 'There is nothing to put in a pack yet' in gm.go(P1 + '/packs').text and '/packs"' in gm.go(C + '/settings').text)
why = {k: (give(gm, P1, v), oops(gm), gm.status) for k, v in {'not a zip': b'hello', 'not a content pack': {'a.txt': 'x'}, 'exported world': {'djevellama.json': '{}'}, 'newer': {'djevellama-pack.json': '{"format":9}'}, 'damaged': {'djevellama-pack.json': '[]'}, 'is empty': {'djevellama-pack.json': about}}.items()}
check('other files are refused, and say why here too', all((k in v[1] or k == 'not a zip' and 'not a ZIP' in v[1]) and v[2] == 422 for k, v in why.items()))
at = give(gm, P1, pack); q = asked(gm); check('first it shows what is in a pack', 'Salt &lt;Pack&gt;' in gm.text and 'Made by Ann' in gm.text and 'PACKSECRET' in gm.text and '(hidden)' in gm.text and 'PACKTEMPLATE &lt;b&gt;' in gm.text and set(q) == {'Salt Rules', 'Changes to D&D 5e', 'Salt rumours', 'Changes to Walkable terrain', 'Ancestries and their names', 'Locations', 'Salt'} and all(x[2] == 'add' for x in q.values()))
check('and nothing is added yet', 'There is nothing to put in a pack yet' in gm.go(P1 + '/packs').text and 'PACKTEMPLATE' not in gm.go(P1 + '/templates/location').text)
check('a pack that waits is only for the one who sent it', alice.post('/worlds/new', name='Alice Packs') and alice.go(alice.path + at[len(P1):]).status == 404 and gm.go(P2 + at[len(P1):]).status == 404 and alice.go(C + at[len(P1):]).status == 404)
add_(gm, at); ok = 'Added 7 things from Salt &lt;Pack&gt;' in gm.text
def has(w): return ['Salt Rules' in gm.go(w + '/fields').text, 'Saltiness' in gm.go(w + '/fields/dnd5e/item').text, 'Salt rumours' in gm.go(w + '/tables').text, 'SALTFLAT' in gm.go(w + '/tables/edit/terrain').text, 'Saltling' in gm.go(w + '/tables/ancestries').text, 'PACKTEMPLATE' in gm.go(w + '/templates/location').text, 'Salt</strong> Made for' in gm.go(w + '/settings').text]
check('everything is added', ok and all(has(P1)) and gm.go(at).status == 404 and not any(has(P2)) and raw(gm, P1 + '/theme/picture/salt')[0] == 200)
keys = re.findall(r'name="take\[\]" value="([^"]+)" checked', gm.go(P1 + '/packs').text)
def made(b, where, keys, **kw):
    b.go(where + '/packs'); r = b.o.open(BASE + where + '/packs', urllib.parse.urlencode({'_csrf': re.search(r'name="_csrf" value="(\w+)"', b.text)[1], 'name': 'Round', **kw, 'take[]': keys}, True).encode()); data = r.read(); return data if data[:2] == b'PK' else b''
again = made(gm, P1, keys, about='x', author='Ben'); z = zipfile.ZipFile(io.BytesIO(again)); text = b'\n'.join(z.read(n) for n in z.namelist())
check('a pack can be made of it, with nothing about people', len(keys) == 7 and z.testzip() is None and len(z.namelist()) == 9 and b'PACKSECRET' in text and b'Gunnar' not in text and b'Pack One' not in text)
at = give(gm, P2, again); add_(gm, at); ok = 'Added 7' in gm.text and all(has(P2)); give(gm, P2, again); check('which gives the same in another world', ok and asked(gm) == {} and gm.text.count('Already here') == 7 and 'There is nothing to add' in gm.text)
only = zipfile.ZipFile(io.BytesIO(made(gm, P1, ['tables/salt-rumours']))).namelist(); check('one can choose what to put in it', only == ['djevellama-pack.json', 'tables/salt-rumours.yaml'] and gm.post(P1 + '/packs', P1 + '/packs', name='x', **{'take[]': 'tables/../x'}).status == 422 and 'Choose at least one' in gm.text)
other = {'djevellama-pack.json': about, 'fields/own-99999999.yaml': 'name: salt rules\ntypes:\n  opponent:\n    - {name: Seen, open: true, fields: [Brine, packsecret]}', 'tables/x.yaml': 'name: SALT RUMOURS\nentries: [RUMOURTWO]', 'tables/terrain.yaml': 'entries: [OTHERFLAT]',
    'ancestries.yaml': 'ancestries:\n  - {name: Saltling, any: [Newname]}\n  - {name: Foamling, any: [Foamo]}', 'templates/Locations.md': 'OTHERTEMPLATE', 'themes/y.yaml': "name: salt\nlight: {page: '#ffeeee'}"}
at = give(gm, P2, other); q = asked(gm); check('what differs is kept unless one says otherwise', gm.text.count('Differs from what is here') == 6 and all(x[2] == 'skip' for x in q.values()) and add_(gm, at).status == 422 and 'Nothing is chosen' in oops(gm) and all(has(P2)))
check('a pack warns before players see hidden fields', 'Players will see these fields, which are hidden now: packsecret' in gm.go(at).text)
old = gm.field('state'); gm.go(P2 + '/tables/edit/terrain'); gm.post(P2 + '/tables/edit/terrain', P2 + '/tables/edit/terrain', lines='MINEFLAT', entries='MINEFLAT', hash=gm.field('hash')); check('nothing is added if something changed meanwhile', 'MINEFLAT' in gm.go(P2 + '/tables/edit/terrain').text and add_(gm, at, state=old, _='replace').status == 422 and 'was changed after you opened' in oops(gm) and 'MINEFLAT' in gm.go(P2 + '/tables/edit/terrain').text)
add_(gm, at, **{'_': 'copy', 'Changes to Walkable terrain': 'replace', 'Ancestries and their names': 'merge', 'Locations': 'skip'}); ok = 'Added 5 things' in gm.text
f, t, a = gm.go(P2 + '/fields').text, gm.go(P2 + '/tables').text, gm.go(P2 + '/tables/ancestries').text
check('things can be added beside what is there', ok and 'Salt Rules' in f and 'salt rules (2)' in f and 'Salt rumours' in t and 'SALT RUMOURS (2)' in t and 'Brino' in a and 'Foamling' in a and 'Newname' not in a and 'salt (2)' in gm.go(P2 + '/settings').text and 'OTHERFLAT' in gm.go(P2 + '/tables/edit/terrain').text and 'PACKTEMPLATE' in gm.go(P2 + '/templates/location').text)
add_(gm, give(gm, P1, other), _='replace'); ok = 'Added 6' in gm.text; check('a template without tags starts a note with its own text only', re.search(r'<textarea[^>]*name="body"[^>]*>\s*OTHERTEMPLATE\s*</textarea>', gm.go(P1 + '/new?type=location').text)); check('or replace it', ok and 'OTHERTEMPLATE' in gm.go(P1 + '/templates/location').text and 'Brino' not in gm.go(P1 + '/tables/ancestries').text and 'RUMOURTWO' in gm.go(P1 + '/tables/edit/salt-rumours').text and 'Salt Rules' not in gm.go(P1 + '/fields').text and raw(gm, P1 + '/theme/picture/salt')[0] == 404)
give(gm, P1, {'djevellama-pack.json': about, 'fields/dnd5e.yaml': 'types:\n  opponent:\n    - {name: All, open: true, fields: [Hit Points, New]}'})
check('a change that shows hidden fields is never chosen in advance', 'which are hidden now: Hit Points.' in gm.text and [x[1:] for x in asked(gm).values()] == [(['skip', 'add'], 'skip')])
bad = {'djevellama-pack.json': about, 'fields/own-11111111.yaml': '[', 'tables/a.yaml': 'name: "a{b}"\nentries: [x]', 'tables/b.yaml': 'name: B\nentries: []', 'tables/unknown.yaml': 'entries: [x]', 'tables/mix.yaml': 'entries: ["Solo = nonsense"]', 'ancestries.yaml': 'x', 'templates/Nothing.md': 'x', 'themes/a.yaml': 'name: A\npicture: ../../config.php', 'themes/b.yaml': 'name: B\npicture: b.png', 'themes/b.png': '<?php', 'tables/ok.yaml': 'name: Fine\nentries: [x]'}
at = give(gm, P1, bad); n = gm.text.count('This cannot be added'); add_(gm, at); check('damaged things are left out', n == 9 and 'Added 1 thing ' in gm.text and 'Fine' in gm.go(P1 + '/tables').text)
at = give(gm, P1, other); gm.post(at, at, action='cancel'); check('a pack can be cancelled', 'Nothing was added' in gm.text and gm.go(at).status == 404)
at = give(gm, R, pack); ok = set(asked(gm)) == {'Salt Rules', 'Changes to D&D 5e', 'Locations'} and '4 things in the pack are' in gm.text; gm.post(at, at, action='cancel'); check('a rules library takes only fields and templates', ok)
bring(gm, packed(pack)); check('the import page knows a pack', gm.status == 422 and 'This is a content pack' in gm.text)

# Archived campaigns
def sql(q): return subprocess.run(['docker', 'exec', sys.argv[2], 'mariadb', '-N', '-udjevellama', '-pdjevellama', 'djevellama', '-e', q], capture_output=True, text=True).stdout.strip()
front = lambda b: main(b, '/'); put_away = lambda b: (front(b).split('Archived campaigns') + [''])[1].split('</details>')[0]
ok = C + '"' in front(gm) and C + '"' not in put_away(gm); gm.post(C + '/archive', C + '/settings', archive='1')
check('an archived campaign is kept apart for everyone in it', ok and all(C + '"' in put_away(b) and C + '"' not in front(b).split('Archived campaigns')[0] for b in (gm, bea)) and 'Archived campaigns' not in front(Browser()))
check('and still works', gm.go(C).status == 200 and bea.go(C).status == 200 and 'is archived' in gm.go(C + '/settings').text)
check('only its game master decides', try_post(bea, C + '/archive', archive='0') in (403, 404) and C + '"' in put_away(gm))
gm.post(C + '/archive', C + '/settings', archive='0'); check('it can be brought back', C + '"' not in put_away(bea) and C + '"' in front(bea))

# Boxes
boxed = note('Boxed', '> [!read-aloud] The gate\n> BOXWORDS [[Olga]]\n\n> [!rules]- Climbing\n> FOLDWORDS\n\n:::secret Trap\n> [!warning] Careful\n> TRAPWORDS\n:::'); reveal(boxed, '', '0')
t = main(bea, boxed); check('boxes are shown, and never what is hidden', '<div class="box is-read">' in t and '<details class="box is-rules">' in t and 'BOXWORDS' in t and 'TRAPWORDS' not in t and 'is-warning' not in t and '<div class="box is-warning">' in main(gm, boxed))
check('the search does not show their codes', 'Boxed' in main(gm, C + '/search?q=BOXWORDS') and '[!' not in gm.text)

# Copying a note to a library
gm.upload(C + '/images', 'gift.png', png((7, 9, 20)), C + '/images')
gift = note('Gift Sword', 'GIFTTEXT [[Olga]] ![[gift.png]]\n\n:::secret Curse\nGIFTSECRET\n:::', 'item', scope='campaign', tags='sword'); own = re.search(r'name="library">(.*?)</select>', gm.go(gift).text, re.S)[1]; lid = re.search(r'value="(\d+)">Core Rules<', own)[1]
check('players cannot copy to a library', 'Copy it to a library' not in bea.go(boxed).text and try_post(bea, boxed + '/library', library=lid) == 404)
bea.post('/libraries/new', name='Bea Rules', system=''); RB = bea.path; bid = re.search(r'name="library".*?value="(\d+)"', bea.go(rule('Bea Entry', 'x', page=RB, b=bea)).text, re.S); all_ = [int(x) for x in sql("SELECT id FROM dl_worlds WHERE slug='" + RB[3:] + "'").split()]
check('nor anyone to a library they do not edit', len(all_) == 1 and f'value="{all_[0]}"' not in own and try_post(gm, gift + '/library', library=str(all_[0])) == 404)
gm.post(gift + '/library', gift, library=lid); there = gm.path; t = main(gm, there)
check('a note is copied with its picture', there.startswith(R + '/note/') and there[-12:] != gift[-12:] and 'GIFTTEXT' in t and 'GIFTSECRET' in t and '#sword' in t and gm.go(re.search(re.escape(R) + r'/image/\w{12}', t)[0]).status == 200)
check('and the original stays', 'GIFTTEXT' in main(gm, gift) and bea.go(f'{C}/rules/{R[3:]}{there[len(R):]}').status == 404 and 'GIFTTEXT' not in main(bea, C + '/search?q=GIFTTEXT').replace('GIFTTEXT”', ''))
gm.post(gift + '/library', gift, library=lid); check('but not twice', gm.path == gift and 'already a note called' in gm.text)
day_ = note('Gift Day', 'x', 'session', scope='campaign'); check('sessions are not for libraries', 'Copy it to a library' not in gm.go(day_).text and try_post(gm, day_ + '/library', library=lid) == 404 and 'Copy it to a library' not in gm.go(there).text)

# HTTPS
class Stay(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a): return None
def leads(path, data=None, host=None):
    try: return urllib.request.build_opener(urllib.request.ProxyHandler({}), Stay).open(urllib.request.Request(BASE + path, data, {'Host': host} if host else {})).headers.get('Location')
    except urllib.error.HTTPError as e: return e.headers.get('Location')
base = urllib.parse.urlparse(BASE).path; before_ = sql("SELECT value FROM dl_settings WHERE name='https_hosts'")
ok = not (leads('/wiki?a=1', host='game.example') or '').startswith('https'); sql("REPLACE INTO dl_settings (name, value) VALUES ('https_hosts', 'game.example')")
check('people are sent on to the secure address, if it is known to work', ok and leads('/wiki?a=1', host='game.example') == f'https://game.example{base}/wiki?a=1' and leads('/login', host='www.Game.example') == f'https://game.example{base}/login')
check('but not to any other, nor when a form is sent', not (leads('/wiki', host='other.example') or '').startswith('https') and not (leads('/login', b'username=x&password=y', 'game.example') or '').startswith('https') and gm.go('/').status == 200)
sql("REPLACE INTO dl_settings (name, value) VALUES ('https_hosts', 'www.game.example game.example')"); check('with and without www lead to the same address', leads('/login', host='game.example') == leads('/login', host='www.game.example') == f'https://www.game.example{base}/login')
sql("DELETE FROM dl_settings WHERE name='https_hosts'")

# To-do lists
def todo(b, page='/'): m = re.search(r'<details class="todo".*?</div>\n</details>', b.go(page).text, re.S); return html.unescape(m[0]) if m else ''
def do(b, where='', list='mine', **kw): b.go('/'); return b.post('/todo', None, _csrf=b.field('_csrf'), list=list, where=where, **kw)
def items(t, done='done'): return dict(reversed(x) for x in re.findall(rf'name="{done}" value="(\d+)"[^>]*><span>(.*?)</span>', t))
CP = C[1:]; do(gm, text='TODOMINE  <b>'); do(gm, CP, 'shared', text='TODOSHARED')
check('a private list follows its owner everywhere', all('TODOMINE <b>' in items(todo(gm, p)) for p in ('/', '/account', C, W, R)) and '<b>' not in gm.text.split('class="todo')[1])
check('a shared one is in its campaign only', 'TODOSHARED' in items(todo(gm, C)) and not any('TODOSHARED' in todo(gm, p) for p in ('/', W, R)))
check('players see neither', all('TODO' not in alice.go(p).text for p in ('/', C)) and 'list" value="mine' in alice.text and 'value="shared"' not in alice.text)
its = items(todo(gm, C)); do(alice, text='ALICETODO')
check('nobody reads the list of someone else', all('ALICETODO' not in gm.go(p).text for p in ('/', C, '/admin')))
check('nor changes one', [do(alice, CP, 'shared', **k).status for k in (dict(text='x'), dict(done=its['TODOSHARED']), dict(clear='1'))] == [404] * 3 and do(alice, done=its['TODOMINE <b>']) is not None and do(alice, done=its['TODOSHARED']) is not None and items(todo(gm, C)) == its)
check('a list needs a login, and a campaign that is there', 'class="todo"' not in Browser().go('/login').text and do(gm, 'c/nothing', 'shared', text='x').status == 404 and do(gm, W[1:], 'shared', text='x').status == 404)
gm.post(C + '/view-as', C, **{'as': '0'}); seen = todo(gm, C); tried = do(gm, CP, 'shared', text='x').status; gm.post(C + '/view-as', C, **{'as': ''})
check('it is away while looking as a player', 'TODOSHARED' not in seen and tried == 404)
do(gm, CP, 'shared', done=its['TODOSHARED']); t = todo(gm, C); ok = 'TODOSHARED' in items(t, 'undone') and 'TODOSHARED' not in items(t)
do(gm, CP, 'shared', undone=its['TODOSHARED']); check('things are ticked and unticked', ok and 'TODOSHARED' in items(todo(gm, C)))
do(gm, done=its['TODOMINE <b>']); do(gm, clear='1'); check('what is done can be removed', 'TODOMINE' not in todo(gm) and 'TODOSHARED' in todo(gm, C))
do(gm, text=' '); empty = 'Write what to do' in gm.text; do(gm, text='x' * 301); check('empty and far too long ones are refused', empty and 'Write what to do' in gm.text and 'xxx' not in todo(gm))
for t in ('ORDERA', 'ORDERB', 'ORDERC'): do(gm, text=t)
its = items(todo(gm)); order = lambda: [k for k in items(todo(gm)) if 'ORDER' in k or k == 'NEWTEXT']
do(gm, up=its['ORDERC']); a = order(); do(gm, down=its['ORDERA']); b = order(); do(gm, move=its['ORDERB'], before=its['ORDERC']); c_ = order(); do(gm, move=its['ORDERB'], before='last'); check('things can be moved', (a, b, c_, order()) == (['ORDERA', 'ORDERC', 'ORDERB'], ['ORDERC', 'ORDERA', 'ORDERB'], ['ORDERB', 'ORDERC', 'ORDERA'], ['ORDERC', 'ORDERA', 'ORDERB']))
do(gm, up=its['ORDERC']); do(gm, down=its['ORDERB']); do(gm, move=its['ORDERA'], before='x'); check('not past the ends, or to a place that is not there', order() == ['ORDERC', 'ORDERA', 'ORDERB'])
i = its['ORDERA']; do(gm, save=i, **{f'body[{i}]': ' NEWTEXT '}); ok = order() == ['ORDERC', 'NEWTEXT', 'ORDERB']; do(gm, save=i, **{f'body[{i}]': ' '}); check('the text can be changed, but not emptied', ok and 'Write what to do' in gm.text and order() == ['ORDERC', 'NEWTEXT', 'ORDERB'])
for k in ('save', 'up', 'move', 'remove'): do(alice, **{k: i, f'body[{i}]': 'STOLEN', 'before': 'last'})
check('nobody changes the list of someone else', order() == ['ORDERC', 'NEWTEXT', 'ORDERB'] and do(alice, CP, 'shared', save=i, **{f'body[{i}]': 'x'}).status == 404)
for k in its: do(gm, remove=its[k]) if 'ORDER' in k else None
check('one thing can be removed', order() == [])
do(gm, CP, 'shared', text='PANELONLY', panel='1'); check('scripts get the list alone', '<html' not in gm.text and 'PANELONLY' in gm.text and 'TODOSHARED' in gm.text)
do(gm, open='1'); ok = 'class="todo" open' in gm.go('/').text; do(gm, open='0'); check('whether it is open is remembered', ok and 'class="todo" open' not in gm.go('/').text)
def after(b, referer): b.go('/'); return b.go('/todo', {'_csrf': b.field('_csrf'), 'list': 'mine', 'open': '0'}, {'Referer': referer}).path
host = re.match(r'https?://[^/]+', BASE)[0]; check('one comes back to the same page, never to another site', after(gm, f'{BASE}{C}/type/item?sort=name') == C + '/type/item?sort=name' and after(gm, host + '//evil.example/') == '/' and after(gm, 'https://evil.example/c/x//y') in ('/', '/c/x//y'))
e = info(export(gm, C, parts='todo')); check('the shared list can be exported, never a private one', [x['text'] for x in e['campaigns'][0]['todo']] == ['TODOSHARED', 'PANELONLY'] and 'todo' not in info(export(gm, C, parts='comments'))['campaigns'][0])

# Deleting a world
gm.post('/worlds/new', name='Doomed World'); DW = gm.path; dnote = (gm.post(DW + '/new', DW + '/new?type=location', title='Doomed Note', type='location', body='DOOMEDWORDS', scope='world'), gm.path)[1]
wid = re.search(r'name="world_id" value="(\d+)"> Doomed World', gm.go('/campaigns/new').text)[1]
gm.post('/campaigns/new', world_id=wid, name='Doomed Campaign', world_name=''); DC = gm.path; cnote = (gm.post(DC + '/new', DC + '/new?type=location', title='Campaign Note', type='location', body='ALSODOOMED', scope='campaign'), gm.path)[1]
gm.post(DC + '/invites', DC + '/settings', role='player'); inv = re.search(r'value="http[^"]+?(/invite/\w+)"', gm.text)[1]; alice.go(inv); alice.post(inv, inv)
gm.post(DC + '/invites', DC + '/settings', role='player'); inv = re.search(r'value="http[^"]+?(/invite/\w+)"', gm.text)[1]
do(gm, DC[1:], 'shared', text='DOOMEDTODO'); gm.upload(DW + '/picture', 'l.png', png((7, 7, 7)), DW + '/settings'); dl = logo(gm, '/') and re.findall(r'/logo/\w{24}', gm.go(DW).text)[0]
gm.post(DW + '/wiki', DW + '/settings', on='1'); DP = '/wiki' + DW[2:]
pages = [DW, DC, dnote, cnote, DP, DW + '/settings', DW + '/delete', DC + '/messages', DC + '/export', dl]
check('the world to delete is there', all(gm.go(p).status == 200 for p in pages) and alice.go(DC).status == 200 and Browser().go(DP).status == 200)
check('only the owner can delete a world', alice.go(DW + '/delete').status == 404 and try_post(alice, DW + '/delete', name='Doomed World') == 404 and gm.go(DW).status == 200)
t = gm.go(DW + '/delete').text; check('the owner sees what goes with it', all(x in t for x in ('2 notes', 'Doomed Campaign', '2 people', 'public wiki', DW + '/export')))
check('its name has to be written', gm.post(DW + '/delete', DW + '/delete', name='Doomed').status == 422 and gm.go(DW).status == 200)
gm.post(DW + '/delete', DW + '/delete', name=' doomed  WORLD ')
check('then it waits among the deleted', gm.path == '/worlds/deleted' and 'Doomed World' in gm.text and 'one campaign' in gm.text and 'Deleted worlds' in gm.go('/').text)
check('nobody can open any of it', [p for p in pages for b in (gm, alice, Browser()) if b.go(p).status != 404 and b.path != '/login'] == [] and Browser().go(inv).status == 404)
lists = ('/', '/campaigns/new', '/admin', '/wiki', '/libraries/new', '/import'); check('nor see that it was there', not [p for p in lists for b in (gm, alice) if 'Doomed' in b.go(p).text] and 'Deleted worlds' not in alice.go('/').text)
did = re.search(r'/worlds/deleted/\d+', gm.go('/worlds/deleted').text)[0]
check('nobody else can restore or remove it', 'Doomed' not in alice.go('/worlds/deleted').text and [try_post(alice, did, action=a) for a in ('restore', 'remove')] == [404] * 2)
gm.post(did, '/worlds/deleted', action='restore'); check('restored, all is as before', gm.path == DW and all(gm.go(p).status == 200 for p in pages) and alice.go(DC).status == 200 and 'DOOMEDTODO' in todo(gm, DC) and try_post(gm, did, action='remove') == 404)
gm.post('/libraries/new', name='Doomed Rules'); DL = gm.path; gm.post(DL + '/new', DL + '/new?type=knowledge', title='Doomed Rule', type='knowledge', body='RULEWORDS', scope='world')
gm.post(DC + '/rules', action='add', library=re.findall(r'name="library" value="(\d+)"', gm.go(DC + '/rules').text.split('<strong>Doomed Rules')[1])[0]); DR = f'{DC}/rules/{DL[3:]}'; ok = gm.go(DR).status == 200
gm.post(DL + '/delete', DL + '/delete', name='Doomed Rules'); check('a library can be deleted too, also where it is used', ok and [gm.go(p).status for p in (DL, DR, DC)] == [404, 404, 200] and 'Doomed Rules' not in gm.text + gm.go(DC + '/rules').text + gm.go(DC + '/search?q=RULEWORDS').text and 'Doomed Rules' in gm.go('/worlds/deleted').text)
ld = re.search(r'/worlds/deleted/\d+', gm.text)[0]; gm.post(ld, '/worlds/deleted', action='restore'); check('and comes back there', gm.go(DR).status == 200)
gm.post(DL + '/delete', DL + '/delete', name='Doomed Rules'); gm.post(ld, '/worlds/deleted', action='remove'); copy = packed(export(gm, DC, parts='world todo'))
gm.post(DW + '/delete', DW + '/delete', name='Doomed World'); wdir = next(d for d in (MAIL + '/..', MAIL + '/../../rpg/data') if os.path.isdir(d + '/worlds')); had = os.path.isdir(f'{wdir}/worlds{DW[2:]}')
gm.post(did, '/worlds/deleted', action='remove'); check('removed for good, its files are gone', had and not os.path.exists(f'{wdir}/worlds{DW[2:]}') and not os.path.exists(f'{wdir}/pictures/{dl[6:]}') and not glob.glob(wdir + '/worlds/doomed*') and 'There are none' in gm.go('/worlds/deleted').text)
confirm(gm, bring(gm, copy), 'Doomed Copy', {'Alice': ''} if 'Alice' in gm.text else {}); DC2, DW2 = (opened(gm) + ['/c/x', '/w/x'])[:2]; check('an imported campaign keeps its shared list', 'DOOMEDTODO' in todo(gm, DC2) and 'DOOMEDTODO' not in todo(gm))
gm.post(DW2 + '/delete', DW2 + '/delete', name='Doomed Copy'); gm.post(re.search(r'/worlds/deleted/\d+', gm.text)[0], '/worlds/deleted', action='remove')
check('and the other worlds are untouched', gm.go(C).status == 200 and alice.go(C).status == 200 and 'TODOSHARED' in todo(gm, C))

# Backup of the whole site, and restoring it in an empty installation
import shutil
K = '/admin/backups'
def listed_backups(): return re.findall(r'/admin/backups/(\d{8}-\d{6}-[a-f0-9]{8}(?:-auto)?)"', gm.go(K).text)[::2]
check('backups are for administrators', alice.go(K).status == 404 and try_post(alice, K, action='make') == 404 and Browser().go(K).path == '/login' and '/admin/backups"' in gm.go('/admin').text)
check('people are told that a backup holds private text', 'backup of the whole site' in alice.go(C + '/journal/new').text and 'backup of the whole site' in alice.go(C + '/messages').text)
gm.upload(C + '/picture', 'logo.png', png((9, 9, 9)), C + '/settings'); gm.post(K, K, action='make'); made = listed_backups()
check('one can be made', gm.status == 200 and len(made) == 1 and 'made by hand' in gm.text)
check('and downloaded by administrators with their password', try_post(alice, f'{K}/{made[0]}', action='download', password='x') == 404 and gm.post(f'{K}/{made[0]}', K, action='download', password='wrong').status == 422 and 'PK' not in gm.text[:2])
gm.post(f'{K}/{made[0]}', K, action='download', password=PW); whole = gm.raw
bz = zipfile.ZipFile(io.BytesIO(whole)); names = bz.namelist(); about = json.loads(bz.read('djevellama-backup.json')); alltext = b'\n'.join(bz.read(n) for n in names if not n.endswith('.png')).decode(errors='replace')
check('also theme packages', 'themes/my-starship/theme.css' in names)
check('it holds everything', bz.testzip() is None and all(x in alltext for x in ('EXPMINE', 'ALICETODO', 'TODOSHARED', 'EXPGMMINE', 'MSGONE', 'DEEPWORDS', 'EXPCOMMENT')) and any('/.history/' in n for n in names) and any(n.startswith('pictures/') for n in names) and not [n for n in names if 'session' in n.lower().split('/')[0] or n.startswith(('config', 'logs', 'mail', 'imports', 'backups'))])
site = next(d for d in (MAIL + '/../..', MAIL + '/../../rpg') if os.path.exists(d + '/config/config.php')); dd = site + '/data'
gm.post(K, K, action='schedule', every='1', keep='2')
for _ in range(20):
    time.sleep(.5)
    if any(x.endswith('-auto') for x in listed_backups()): break
autos = [x for x in listed_backups() if x.endswith('-auto')]
check('the schedule makes one by itself, once', len(autos) == 1 and 'scheduled</small>' in gm.text and [gm.go('/') for _ in range(3)] and len([x for x in listed_backups() if x.endswith('-auto')]) == 1)
a = zipfile.ZipFile(f'{dd}/backups/{autos[0]}.zip'); check('which is whole too', a.testzip() is None and json.loads(a.read('djevellama-backup.json'))['schema'] == about['schema'])
gm.post(f'{K}/{autos[0]}', K, action='delete'); check('one can be deleted', listed_backups() == made)
before = {k: export(b, p, parts='world pictures sessions reveals journal comments history') for k, b, p in (('c', gm, C), ('w', gm, W), ('r', gm, R))}; hers = take(alice, ALLOWN); shown = Browser().go('/wiki/midgard').text; her = main(alice, expo)

dbuser = dict(db_host=DB, db_name='djevellama', db_user='djevellama', db_password='djevellama')
os.rename(site + '/config/config.php', site + '/config/old.php'); os.rename(dd + '/worlds', dd + '/worlds.old'); os.rename(dd + '/pictures', dd + '/pictures.old'); time.sleep(3)
def put(b, prefix='re_', user='Gunnar', pw=PW, backup='', data=None):
    b.go('/install'); f = {'_csrf': b.field('_csrf'), 'start': 'backup', 'db_prefix': prefix, 'username': user, 'password': pw, 'backup': backup, **dbuser}
    body = b''.join(f'--XX\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode() for k, v in f.items())
    if data is not None: body += b'--XX\r\nContent-Disposition: form-data; name="file"; filename="b.zip"\r\n\r\n' + data + b'\r\n'
    try: r = b.o.open(urllib.request.Request(BASE + '/install', body + b'--XX--\r\n', {'Content-Type': 'multipart/form-data; boundary=XX', 'Origin': re.match(r'https?://[^/]+', BASE)[0]}))
    except urllib.error.HTTPError as e: r = e
    b.status, b.text, b.path = r.status, r.read().decode(), r.url[len(BASE):]
    return html.unescape((re.findall(r'role="alert">([^<]+)', b.text) or [''])[0])
n = Browser(); n.go('/'); check('without its settings the site asks to be installed', n.path == '/install' and made[0] in n.text)
inside = {x: bz.read(x) for x in names}
check('only an administrator in the backup can restore it', all('no administrator' in put(n, user=u, pw=p, backup=made[0] + '.zip') for u, p in (('Gunnar', 'wrong password'), ('Nobody', PW), ('Beate', PW))))
check('other files are refused', 'not a backup' in put(n, data=packed(full)) and 'newer' in put(n, data=packed({**inside, 'djevellama-backup.json': json.dumps({**about, 'schema': '999_x.sql'})})) and 'Choose' in put(n) and 'Choose' in put(n, backup='../../config/old.php'))
check('a damaged one leaves nothing behind', 'damaged' in put(n, data=packed({k: v for k, v in inside.items() if k != 'database/comments.1.jsonl'})) and not glob.glob(dd + '/worlds/*') and not os.path.exists(site + '/config/config.php'))
check('a site that is there is never overwritten', 'already a DjevelLama' in put(n, prefix='dl_', backup=made[0] + '.zip'))
os.makedirs(dd + '/worlds/mine', exist_ok=True); check('nor its files', 'already worlds' in put(n, backup=made[0] + '.zip')); shutil.rmtree(dd + '/worlds')
bad = put(n, data=packed({**inside, 'worlds/../../evil.txt': 'x', 'worlds/midgard/a.php': 'x', 'evil.txt': 'x', 'config/x.php': 'x'})); time.sleep(3)
check('the backup is restored', bad == '' and n.path == '/' and 'The backup is restored' in n.text and 'Midgård Copy' in n.text)
for b in (gm, alice): b.post('/login', username='Gunnar' if b is gm else 'Alice', password=PW) if b.go('/').path == '/login' else None
after = {k: export(b, p, parts='world pictures sessions reveals journal comments history') for k, b, p in (('c', gm, C), ('w', gm, W), ('r', gm, R))}
same = lambda a, b: {k: v for k, v in a.items() if k != 'djevellama.json'} == {k: v for k, v in b.items() if k != 'djevellama.json'} and {**info(a), 'made': 0} == {**info(b), 'made': 0}
check('theme packages come along', raw(gm, '/theme/my-starship/css')[1] == pack_css)
check('files that do not belong are left out', not [f for f in ('evil.txt', 'data/evil.txt', 'data/worlds/midgard/a.php', 'config/x.php') if os.path.exists(f'{site}/{f}')])
check('with every note, picture, reveal and comment', all(same({re.sub('^covers/.*', 'c', k): v for k, v in before[k2].items()}, {re.sub('^covers/.*', 'c', k): v for k, v in after[k2].items()}) for k2 in before))
check('private text, and what each person sees', hers == take(alice, ALLOWN) and len(hers) > 20 and Browser().go('/wiki/midgard').text == shown and re.sub(r'value="\w{48}"', '', her) == re.sub(r'value="\w{48}"', '', main(alice, expo)))
check('and it works as before', note('After Restore', 'AFTERWORDS').startswith(C + '/note/') and 'AFTERWORDS' in gm.text and gm.go(K).status == 200)
os.remove(site + '/config/config.php'); shutil.rmtree(dd + '/worlds', True); shutil.rmtree(dd + '/pictures', True)
os.rename(site + '/config/old.php', site + '/config/config.php'); os.rename(dd + '/worlds.old', dd + '/worlds'); os.rename(dd + '/pictures.old', dd + '/pictures'); time.sleep(3)
check('the old site is untouched', same(before['c'], export(gm, C)) and 'AFTERWORDS' not in words(export(gm, C)))

x = Browser()
for _ in range(11):
    x.post('/login', username='Alice', password='wrong')
check('repeated login failures are blocked', x.status == 429)

print(f'{failures} failed' if failures else 'All passed')
sys.exit(bool(failures))
