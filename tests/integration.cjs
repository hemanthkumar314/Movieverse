// Runs against an isolated MariaDB data directory; never uses an existing server.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { spawn } = require('node:child_process');
const { randomBytes } = require('node:crypto');
const root = path.resolve(__dirname, '..');
const php = process.env.PHP_BIN || 'C:/xampp/php/php.exe';
const mysqlBase = process.env.MYSQL_BASE || 'C:/xampp/mysql';
const local = path.join(root, '.local');
const data = path.join(local, 'mysql');
const port = Number(process.env.TEST_DB_PORT || 3307);
const httpPort = Number(process.env.TEST_HTTP_PORT || 8088);
const env = { ...process.env, DB_HOST: '127.0.0.1', DB_PORT: String(port), DB_USER: 'root', DB_PASSWORD: '',
  DB_NAME: 'movieverse_test_' + randomBytes(6).toString('hex'), APP_URL: 'http://127.0.0.1:' + httpPort, RESET_MAIL_FROM: '' };
const base = 'http://127.0.0.1:' + httpPort;
let mysqlServer, phpServer, serverLog = '', initialized = false;
const createdUploads = [];
function run(binary, args, input = '') {
  return new Promise((resolve, reject) => {
    const child = spawn(binary, args, { cwd: root, env, windowsHide: true, stdio: ['pipe', 'pipe', 'pipe'] });
    let stdout = '', stderr = '';
    const timeout = setTimeout(() => { child.kill(); reject(new Error('Command timed out: ' + args[0])); }, 20000);
    child.stdout.on('data', x => stdout += x);
    child.stderr.on('data', x => stderr += x);
    child.on('error', error => { clearTimeout(timeout); reject(error); });
    child.on('close', code => { clearTimeout(timeout); code === 0 ? resolve(stdout) : reject(new Error(stderr + stdout)); });
    child.stdin.end(input);
  });
}
function start(binary, args, ready) {
  const child = spawn(binary, args, { cwd: root, env, windowsHide: true, stdio: ['ignore', 'pipe', 'pipe'] });
  const started = new Promise((resolve, reject) => {
    let log = '';
    const timeout = setTimeout(() => reject(new Error('Server startup timed out: ' + log)), 15000);
    const output = x => {
      log += x;
      if (binary === php) serverLog += x;
      if (log.includes(ready)) { clearTimeout(timeout); resolve(); }
    };
    child.stdout.on('data', output); child.stderr.on('data', output);
    child.on('error', error => { clearTimeout(timeout); reject(error); });
    child.on('exit', code => { clearTimeout(timeout); reject(new Error('Server exited ' + code + ': ' + log)); });
  });
  return { child, started };
}
function client() {
  let cookie = '', csrf = '';
  return {
    async request(url, fields = null) {
      let body;
      const headers = cookie ? { Cookie: cookie } : {};
      if (fields instanceof FormData) {
        fields.set('csrf', csrf); body = fields;
      } else if (fields !== null) {
        body = new URLSearchParams({ csrf, ...fields });
      }
      const response = await fetch(base + url, { method: body ? 'POST' : 'GET', headers, body,
        redirect: 'manual', signal: AbortSignal.timeout(6000) });
      const cookies = response.headers.getSetCookie();
      if (cookies.length) cookie = cookies[cookies.length - 1].split(';')[0];
      const text = await response.text();
      const token = text.match(/name="csrf" value="([a-f0-9]+)"/);
      if (token) csrf = token[1];
      assert(!/Fatal error:|Warning:|Parse error:/.test(text), 'No PHP diagnostics in response');
      return { status: response.status, text, headers: response.headers };
    },
  };
}
let passed = 0;
function pass(name) { passed++; process.stdout.write('PASS: ' + name + '\n'); }
async function main() {
  fs.mkdirSync(path.join(local, 'sessions'), { recursive: true });
  fs.writeFileSync(path.join(local, '.htaccess'), 'Require all denied\n');
  if (!fs.existsSync(path.join(data, 'mysql'))) {
    await run(path.join(mysqlBase, 'bin/mysql_install_db.exe'), ['--datadir=' + data, '--port=' + port, '--skip-networking']);
  }
  mysqlServer = start(path.join(mysqlBase, 'bin/mysqld.exe'), ['--no-defaults', '--basedir=' + mysqlBase,
    '--datadir=' + data, '--tmpdir=' + local, '--port=' + port, '--bind-address=127.0.0.1', '--console'], 'ready for connections');
  await mysqlServer.started;
  initialized = true;
  process.stdout.write(await run(php, ['scripts/setup.php']));
  process.stdout.write(await run(php, ['tests/services.php']));
  const fixture = JSON.parse(await run(php, ['tests/fixture.php', 'seed']));
  process.stdout.write(await run(php, ['tests/movie_sync.php']));
  const id = String(fixture.mov_id);
  process.stdout.write(await run(php, ['scripts/migrate.php']));
  process.stdout.write(await run(php, ['tests/fixture.php', 'legacy']) + '\n');
  phpServer = start(php, ['-d', 'session.save_path=' + path.join(local, 'sessions').replaceAll('\\', '/'),
    '-d', 'upload_max_filesize=8M', '-d', 'post_max_size=12M', '-S', '127.0.0.1:' + httpPort, '-t', root, 'scripts/server.php'], 'Development Server');
  await phpServer.started;
  const guest = client();
  let result = await guest.request('/index.php'); assert.equal(result.status, 200);
  assert(result.headers.get('set-cookie').includes('HttpOnly')); pass('Login page and protected session cookie');
  for (const page of ['/welcome.php', '/account.php', '/display.php', '/genre.php', '/update.php']) {
    assert.equal((await guest.request(page)).status, 303);
  }
  pass('Protected pages reject guests');
  assert.equal((await guest.request('/edit.php', { csrf: '', 'mov-value': id, action: 'delete' })).status, 403);
  pass('Writes without a CSRF token rejected');
  for (const url of ['/DataBase/admin_details.sql', '/.env.local', '/.git/config', '/includes/app.php', '/tests/fixture.php', '/scripts/setup.php', '/DEVELOPMENT_REVIEW.txt', '/.local/mysql/ibdata1']) {
    assert.equal((await guest.request(url)).status, 404);
  }
  pass('Private application files blocked by development router');
  const user = client(); await user.request('/index.php');
  const password = 'HTTP-test-password-123';
  result = await user.request('/index.php', { form_type: 'signup', logname: 'HTTP User', logemail: 'http@example.test', logpass: password, logpass1: password, logphone: '0000000000' });
  assert(result.text.includes('Your account is ready')); pass('Registration works through HTTP');
  result = await user.request('/index.php', { form_type: 'login', loguser: "' OR 1=1 --", logpass: password, logtype: 'User' });
  assert.equal(result.status, 200); assert(result.text.includes('Invalid credentials'));
  result = await user.request('/index.php', { form_type: 'login', loguser: 'http@example.test', logpass: password, logtype: 'User' });
  assert.equal(result.status, 303); assert(result.headers.get('set-cookie')); pass('Email login verifies hash and rotates session');
  result = await user.request('/welcome.php'); assert.equal(result.status, 200);
  result = await user.request('/display.php'); assert.equal(result.status, 200);
  assert(result.text.includes('&lt;script&gt;alert(1)&lt;/script&gt;')); assert(!result.text.includes('<script>alert(1)</script>'));
  pass('Movie output escaped');
  result = await user.request('/account.php'); assert(result.text.includes('HTTP User') && result.text.includes('http@example.test'));
  pass('Account page uses authenticated ID after email login');
  for (const page of ['/edit.php', '/mov_update.php']) {
    assert.equal((await user.request(page, { 'mov-value': id, 'mov-id': id, action: 'delete' })).status, 403);
  }
  pass('User cannot update or delete movies');
  const search = await user.request('/welcome.php', { search: '<script>alert(9)</script>' });
  assert.equal(search.status, 303);
  result = await user.request('/' + search.headers.get('location')); assert.equal(result.status, 200);
  assert(result.text.includes('&lt;script&gt;alert(9)&lt;/script&gt;')); pass('Search is parameterized and escaped');
  result = await user.request('/display.php?language=Telugu&genre=Drama&min_score=8');
  assert.equal(result.status, 200);
  assert(result.text.includes('Remove Language filter Telugu'));
  assert(result.text.includes('Remove Genre filter Drama'));
  assert(result.text.includes('Remove IMDb filter 8+'));
  pass('Language and genre filters load');
  await user.request('/rate.php', { 'mov-value': id, rate_id: '1' });
  assert.equal((await user.request('/rate.php', { 'mov-id': id, submit: '1', rate: '11' })).status, 422);
  assert.equal((await user.request('/rate.php', { 'mov-id': id, submit: '1', rate: '8' })).status, 303);
  await user.request('/welcome.php');
  await user.request('/rate.php', { 'mov-id': id, submit: '1', rate: '10' });
  let snapshot = JSON.parse(await run(php, ['tests/fixture.php', 'snapshot', id]));
  assert.equal(Number(snapshot.rating.votes), 2); assert.equal(Number(snapshot.rating.score), 8);
  assert.equal(snapshot.movie.rating, fixture.rating); assert.equal(snapshot.movie.imdb, fixture.imdb);
  pass('HTTP ratings preserve metadata and aggregate one vote per user');
  const movieUrl = '/rate.php?id=' + id;
  assert.equal((await user.request(movieUrl)).status, 200);
  assert.equal((await user.request(movieUrl, { review_action: 'save', review: '   ' })).status, 422);
  assert.equal((await user.request(movieUrl, { review_action: 'save', review: 'Loved the pacing & cast.' })).status, 303);
  result = await user.request(movieUrl);
  assert(result.text.includes('Loved the pacing &amp; cast.'));
  assert.equal((await user.request(movieUrl, { review_action: 'save', review: 'Great pacing on second viewing.' })).status, 303);
  result = await user.request(movieUrl);
  assert(result.text.includes('Great pacing on second viewing.') && !result.text.includes('Loved the pacing'));
  assert.equal((await user.request(movieUrl, { review_action: 'delete' })).status, 303);
  assert((await user.request(movieUrl)).text.includes('No written reviews yet.'));
  pass('Members can publish, edit, and remove one written review per movie');
  const admin = client(); await admin.request('/index.php');
  assert.equal((await admin.request('/index.php', { form_type: 'login', loguser: 'admin@example.test', logpass: 'Admin-test-password-123', logtype: 'Admin' })).status, 303);
  await admin.request('/welcome.php');
  assert.equal((await admin.request(movieUrl)).status, 200);
  assert.equal((await admin.request(movieUrl, { review_action: 'save', review: 'Admin review' })).status, 403);
  result = await admin.request('/mov_update.php', { 'mov-id': id });
  assert.equal(result.status, 200); assert(result.text.includes('name="description"')); pass('Admin edit form loads');
  const fields = { ...fixture, 'mov-id': id, submit: '1', mov_name: 'Updated movie', description: 'A "quoted" description with an apostrophe: it\'s safe.' };
  delete fields.image;
  result = await admin.request('/mov_update.php', fields); assert.equal(result.status, 303);
  snapshot = JSON.parse(await run(php, ['tests/fixture.php', 'snapshot', id]));
  assert.equal(snapshot.movie.description, fields.description); assert.equal(snapshot.movie.image, fixture.image);
  pass('Prepared movie updates retain the existing image');
  await admin.request('/welcome.php');
  let upload = new FormData(); Object.entries(fields).forEach(([key,value]) => upload.set(key, value));
  upload.set('image', new Blob(['<?php echo "unsafe"; ?>'], { type: 'application/x-php' }), 'poster.php');
  assert.equal((await admin.request('/mov_update.php', upload)).status, 422); pass('Executable upload content rejected');
  const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aD1sAAAAASUVORK5CYII=', 'base64');
  upload = new FormData(); Object.entries(fields).forEach(([key,value]) => upload.set(key, value));
  upload.set('image', new Blob([png], { type: 'image/png' }), '../../payload.php');
  assert.equal((await admin.request('/mov_update.php', upload)).status, 303);
  snapshot = JSON.parse(await run(php, ['tests/fixture.php', 'snapshot', id]));
  assert.match(snapshot.movie.image, /^uploads\/[a-f0-9]{48}\.png$/);
  if (env.APP_POSTER_STORE !== 'database') createdUploads.push(snapshot.movie.image);
  assert.equal((await guest.request('/' + snapshot.movie.image)).status, 200); pass('Valid image renamed safely and served as a static image');
  await admin.request('/welcome.php');
  const oversized = new FormData(); Object.entries(fields).forEach(([key,value]) => oversized.set(key, value));
  oversized.set('image', new Blob([Buffer.concat([png, Buffer.alloc(5 * 1024 * 1024)])], { type: 'image/png' }), 'huge.png');
  assert.equal((await admin.request('/mov_update.php', oversized)).status, 422); pass('Oversized upload rejected');
  const recovery = client(); await recovery.request('/index.php');
  assert((await recovery.request('/forget.php')).text.includes('Email recovery is unavailable'));
  result = await recovery.request('/forget.php', { loguser: 'http@example.test' });
  assert.equal(result.status, 200); assert(!result.headers.get('location')); pass('Knowing a username no longer authorizes password reset');
  const token = await run(php, ['tests/fixture.php', 'token']);
  await recovery.request('/update.php?token=' + token); result = await recovery.request('/update.php');
  assert(!result.text.includes(token)); assert(!result.text.includes('name="current_password"'));
  result = await recovery.request('/update.php', { logpass: 'New-HTTP-password-456', logpass1: 'New-HTTP-password-456' });
  assert.equal(result.status, 303);
  assert.equal((await user.request('/welcome.php')).status, 303); pass('Token reset invalidates existing sessions');
  await recovery.request('/index.php');
  assert.equal((await recovery.request('/index.php', { form_type: 'login', loguser: 'http@example.test', logpass: 'New-HTTP-password-456', logtype: 'User' })).status, 303);
  await recovery.request('/update.php');
  result = await recovery.request('/update.php', { current_password: 'wrong', logpass: 'Changed-HTTP-password-789', logpass1: 'Changed-HTTP-password-789' });
  assert.equal(result.status, 200); assert(result.text.includes('current password is incorrect'));
  result = await recovery.request('/update.php', { current_password: 'New-HTTP-password-456', logpass: 'Changed-HTTP-password-789', logpass1: 'Changed-HTTP-password-789' });
  assert.equal(result.status, 303); pass('Signed-in password change requires current password');
  await admin.request('/welcome.php');
  result = await admin.request('/edit.php', { 'mov-value': id, action: 'delete' }); assert.equal(result.status, 303);
  await admin.request('/welcome.php');
  assert.equal((await admin.request('/mov_update.php', { 'mov-id': id })).status, 404); pass('Admin deletion succeeds and missing movies return 404');
  assert.equal((await admin.request('/logout.php')).status, 405);
  assert.equal((await admin.request('/logout.php', { logout: '1' })).status, 303);
  assert.equal((await admin.request('/welcome.php')).status, 303); pass('Logout requires POST and clears authentication');
  assert(!/PHP (?:Warning|Fatal|Parse)|Uncaught|syntax error/.test(serverLog), 'No PHP runtime errors in server log: ' + serverLog);
  fs.writeFileSync(path.join(local, 'regression-results.txt'), 'Service tests and ' + passed + ' HTTP regression groups passed.\n' + new Date().toISOString() + '\n');
  process.stdout.write('\nAll service tests and ' + passed + ' HTTP regression groups passed.\n');
}
(async () => {
  try { await main(); }
  catch (error) { process.exitCode = 1; console.error(error); if (serverLog) console.error(serverLog); }
  finally {
    if (phpServer) phpServer.child.kill();
    for (const file of createdUploads) fs.unlinkSync(path.join(root, file));
    if (initialized) { try { await run(php, ['tests/fixture.php', 'cleanup']); } catch (error) { console.error(error.message); process.exitCode = 1; } }
    if (mysqlServer) {
      try { await run(path.join(mysqlBase, 'bin/mysqladmin.exe'), ['--no-defaults', '--host=127.0.0.1', '--port=' + port, '--user=root', 'shutdown']); }
      catch { mysqlServer.child.kill(); }
    }
  }
})();
