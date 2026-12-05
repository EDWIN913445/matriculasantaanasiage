// Fase 8 — Prueba de carga: N usuarios simultáneos (20 por defecto) contra Apache + mod_php de XAMPP
// y una base MariaDB AISLADA con volumen ficticio (tests/load-fixture.php). No toca bases existentes.
// Uso: node tests/load.mjs [segundos=180] [usuarios=20] [estudiantes=600]
// Requiere IE22627_DB_HOST/IE22627_DB_PORT del servidor de pruebas. Resultado: output/carga/resultado.json
import { spawn, spawnSync } from 'node:child_process'
import { mkdirSync, writeFileSync, existsSync } from 'node:fs'
import { resolve, dirname } from 'node:path'
import { fileURLToPath } from 'node:url'
import os from 'node:os'
import net from 'node:net'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..')
const php = process.env.PHP_BINARY || (existsSync('C:/xampp/php/php.exe') ? 'C:/xampp/php/php.exe' : 'php')
const httpd = process.env.HTTPD_BINARY || 'C:/xampp/apache/bin/httpd.exe'
const seconds = Number(process.argv[2] || 180), users = Number(process.argv[3] || 20), volume = Number(process.argv[4] || 600)
const out = resolve(root, 'output/carga'); mkdirSync(out, { recursive: true })
const fwd = p => p.replace(/\\/g, '/')

// 1. Base aislada con volumen ficticio
const fx = spawnSync(php, ['tests/load-fixture.php', String(volume), String(users)], { cwd: root, encoding: 'utf8', env: { ...process.env, IE22627_ENV: 'test' }, maxBuffer: 1 << 26 })
if (fx.status !== 0) { console.error(fx.stdout, fx.stderr); process.exit(1) }
const fixture = JSON.parse(fx.stdout.trim().split('\n').pop())
console.log(`Base aislada: ${fixture.database} · volumen ${JSON.stringify(fixture.volume)} · preparada en ${fixture.seconds} s`)

// 2. Apache de XAMPP en un puerto libre, solo 127.0.0.1, con la API y el build
const port = await new Promise(r => { const s = net.createServer().listen(0, '127.0.0.1', () => { const p = s.address().port; s.close(() => r(p)) }) })
const conf = resolve(out, 'httpd-carga.conf')
writeFileSync(conf, `ServerRoot "C:/xampp/apache"
Listen 127.0.0.1:${port}
ServerName 127.0.0.1:${port}
LoadModule alias_module modules/mod_alias.so
LoadModule authz_core_module modules/mod_authz_core.so
LoadModule dir_module modules/mod_dir.so
LoadModule env_module modules/mod_env.so
LoadModule headers_module modules/mod_headers.so
LoadModule log_config_module modules/mod_log_config.so
LoadModule mime_module modules/mod_mime.so
LoadModule rewrite_module modules/mod_rewrite.so
LoadFile "C:/xampp/php/php8ts.dll"
LoadFile "C:/xampp/php/libpq.dll"
LoadFile "C:/xampp/php/libsqlite3.dll"
LoadModule php_module "C:/xampp/php/php8apache2_4.dll"
PHPINIDir "C:/xampp/php"
ThreadsPerChild 64
MaxConnectionsPerChild 0
PidFile "${fwd(out)}/httpd.pid"
ErrorLog "${fwd(out)}/apache-error.log"
LogFormat "%h %t \\"%r\\" %>s %b %D" carga
CustomLog "${fwd(out)}/apache-access.log" carga
TypesConfig conf/mime.types
DocumentRoot "${fwd(root)}/dist"
<Directory />
    Require all denied
</Directory>
SetEnv IE22627_ENV test
SetEnv IE22627_DB_HOST ${process.env.IE22627_DB_HOST || '127.0.0.1'}
SetEnv IE22627_DB_PORT ${process.env.IE22627_DB_PORT || '3306'}
SetEnv IE22627_DB_NAME ${fixture.database}
Alias /ie-22627/api/ "${fwd(root)}/api/"
<Directory "${fwd(root)}/api/">
    Require all granted
    <FilesMatch "\\.php$">
        SetHandler application/x-httpd-php
    </FilesMatch>
</Directory>
Alias /ie-22627/ "${fwd(root)}/dist/"
<Directory "${fwd(root)}/dist/">
    Require all granted
    DirectoryIndex index.html
</Directory>
`)
const t = spawnSync(httpd, ['-t', '-f', conf], { encoding: 'utf8' })
if (t.status !== 0) { console.error(t.stdout, t.stderr); process.exit(1) }
const server = spawn(httpd, ['-f', conf], { stdio: 'ignore', windowsHide: true })
const base = `http://127.0.0.1:${port}/ie-22627/api/`
for (let i = 0; ; i++) { try { await fetch(base + 'school.php?resource=session'); break } catch { if (i > 100) throw new Error('Apache no respondió'); await new Promise(r => setTimeout(r, 200)) } }
const stopServer = () => { if (process.platform === 'win32') spawnSync('taskkill', ['/PID', String(server.pid), '/T', '/F'], { stdio: 'ignore' }); else server.kill() }

// 3. Usuarios virtuales
const samples = [], failures = []
const pick = a => a[Math.floor(Math.random() * a.length)]
const sleep = ms => new Promise(r => setTimeout(r, ms))
const deadline = Date.now() + seconds * 1000
let seq = 0

class VirtualUser {
  constructor(account, n) { this.a = account; this.n = n; this.cookie = ''; this.csrf = '' }
  async req(name, path, { method = 'GET', body, expect = [200, 201] } = {}) {
    const headers = { Cookie: this.cookie }
    if (body !== undefined) Object.assign(headers, { 'Content-Type': 'application/json', 'X-CSRF-Token': this.csrf })
    const start = performance.now(); let status = 0, data = null
    try {
      const r = await fetch(base + path, { method, headers, body: body === undefined ? undefined : JSON.stringify(body) })
      // session_regenerate_id envía varias cabeceras Set-Cookie: vale la última.
      for (const c of r.headers.getSetCookie?.() || []) { const m = c.match(/^IE22627SESSION=[^;]+/); if (m) this.cookie = m[0] }
      status = r.status; const type = r.headers.get('content-type') || ''
      data = type.includes('json') ? await r.json() : await r.arrayBuffer()
    } catch (e) { data = { error: String(e) } }
    const ms = performance.now() - start
    samples.push({ name, ms, status, role: this.a.role })
    if (!expect.includes(status)) failures.push({ name, status, ms: Math.round(ms), user: this.a.username, error: data && data.error })
    return data
  }
  async login() { const s = await this.req('session.login', 'school.php?resource=session', { method: 'POST', body: { username: this.a.username, password: fixture.secret } }); this.csrf = s.csrf }
  async dashboard() { await this.req('session', 'school.php?resource=session'); await this.req('catalogs', 'school.php?resource=catalogs'); await this.req('summary', 'school.php?resource=summary&year_id=y-2026') }
  async action() {
    const r = this.a.role
    if (r === 'secretaria') return pick([
      () => this.dashboard(),
      () => this.req('students.list', `school.php?resource=students&page=${1 + Math.floor(Math.random() * 10)}`),
      () => this.req('students.search', `school.php?resource=students&search=${encodeURIComponent('Carga 0' + Math.floor(Math.random() * 60))}`),
      () => this.req('enrollments.list', `school.php?resource=enrollments&year_id=y-2026&page=${1 + Math.floor(Math.random() * 8)}`),
      () => this.req('payments.list', 'school.php?resource=payments&year_id=y-2026'),
      () => this.req('data.get', 'data.php'),
      () => this.register(), () => this.register(),
      () => this.req('export.pdf', `school.php?resource=exports&kind=enrollments&format=pdf&year_id=y-2026&section_id=${pick(['s-1a', 's-1b', 's-2a', 's-3a', 's-4a'])}`),
    ])()
    if (r === 'docente') return pick([
      () => this.dashboard(),
      () => this.req('attendance.sheet', `school.php?resource=attendance&year_id=y-2026&section_id=${this.a.section}&month=4`),
      () => this.saveAttendance(), () => this.saveAttendance(),
      () => this.req('schedule-catalogs', 'school.php?resource=schedule-catalogs'),
    ])()
    return pick([
      () => this.dashboard(),
      () => this.req('accounts.list', 'school.php?resource=accounts'),
      () => this.req('audit.list', 'school.php?resource=audit'),
      () => this.req('data.get', 'data.php'),
      () => this.req('schedule-links', 'school.php?resource=schedule-links&year_id=y-2026'),
      () => this.req('vacancies', 'school.php?resource=vacancies&year_id=y-2026'),
    ])()
  }
  async register() {
    const code = `LOAD-${this.n}-${++seq}`
    const s = await this.req('students.create', 'school.php?resource=students', { method: 'POST', body: { code, document_type: 'Otro', document_number: 'FICTICIO-' + code, first_name: 'Persona ficticia', last_name: 'Carga ' + code, birth_date: '2012-02-10', sex: 'No especificado', status: 'Activo', guardians: [{ name: 'Tutor ficticio ' + code, relationship: 'Tutor', phone: '900000000', is_primary: true }] } })
    if (!s || !s.id) return
    const [section, grade] = pick([['s-1a', 'g-1'], ['s-1b', 'g-1'], ['s-2a', 'g-2'], ['s-3a', 'g-3'], ['s-4a', 'g-4']])
    await this.req('enrollments.create', 'school.php?resource=enrollments', { method: 'POST', body: { year_id: 'y-2026', grade_id: grade, section_id: section, phase_id: 'ph-1', student_id: s.id, enrollment_date: '2026-11-30', enrollment_type: 'Ingreso' } })
  }
  async saveAttendance() {
    const sheet = await this.req('attendance.sheet', `school.php?resource=attendance&year_id=y-2026&section_id=${this.a.section}&month=4`)
    if (!sheet || !sheet.students) return
    const st = pick(sheet.students), days = sheet.days.filter(d => !d.weekend && !d.reason && !(st.locked || {})[d.date]).slice(0, 10)
    await this.req('attendance.save', 'school.php?resource=attendance', { method: 'POST', body: { year_id: 'y-2026', section_id: this.a.section, month: 4, version: Number(sheet.month?.version || 0), changes: days.map(d => ({ student_id: st.id, date: d.date, state: pick(['A', 'T', 'F', 'FJ']) })) } })
  }
  async run() {
    await sleep(Math.random() * 2000) // llegada escalonada en 2 s
    await this.login()
    while (Date.now() < deadline) { await this.action(); await sleep(1000 + Math.random() * 2000) } // tiempo de lectura humano 1–3 s
  }
}

const started = new Date(), t0 = performance.now()
try { await Promise.all(fixture.accounts.map((a, i) => new VirtualUser(a, i + 1).run())) }
finally { stopServer() }
const duration = (performance.now() - t0) / 1000

// 4. Resultados
const q = (arr, p) => { if (!arr.length) return 0; const s = [...arr].sort((a, b) => a - b); return s[Math.min(s.length - 1, Math.ceil(p * s.length) - 1)] }
const stats = arr => ({ n: arr.length, p50: Math.round(q(arr, .5)), p95: Math.round(q(arr, .95)), p99: Math.round(q(arr, .99)), max: Math.round(Math.max(0, ...arr)), under3s: arr.length ? +(100 * arr.filter(x => x < 3000).length / arr.length).toFixed(2) : 0 })
const byName = {}; for (const s of samples) (byName[s.name] ||= []).push(s.ms)
const all = samples.map(s => s.ms)
const after = spawnSync(php, ['-r', `$p=new PDO("mysql:host=${process.env.IE22627_DB_HOST || '127.0.0.1'};port=${process.env.IE22627_DB_PORT || '3306'};dbname=${fixture.database}","root","");foreach(["students","enrollments","attendance_records","payments"] as $t)$r[$t]=(int)$p->query("SELECT COUNT(*) FROM $t")->fetchColumn();echo json_encode($r);`], { encoding: 'utf8' })
const result = {
  started: started.toISOString(), duration_s: +duration.toFixed(1), virtual_users: users, think_time_s: '1–3', database: fixture.database,
  hardware: { cpu: os.cpus()[0].model, logical_cpus: os.cpus().length, ram_gb: +(os.totalmem() / 2 ** 30).toFixed(1), os: `${os.type()} ${os.release()}`, node: process.version,
    server: spawnSync(httpd, ['-v'], { encoding: 'utf8' }).stdout.split('\n')[0].trim(), php: spawnSync(php, ['-r', 'echo PHP_VERSION," opcache=",(int)ini_get("opcache.enable");'], { encoding: 'utf8' }).stdout,
    mariadb: 'MariaDB del servidor de pruebas aislado (mismo equipo)' },
  volume_before: fixture.volume, volume_after: JSON.parse(after.stdout || '{}'),
  total: stats(all), requests_per_s: +(samples.length / duration).toFixed(1), errors: failures.length, error_rate: +(100 * failures.length / Math.max(1, samples.length)).toFixed(2),
  endpoints: Object.fromEntries(Object.entries(byName).sort().map(([k, v]) => [k, stats(v)])), failures: failures.slice(0, 50),
}
result.passed = result.total.under3s >= 95 && failures.length === 0
writeFileSync(resolve(out, 'resultado.json'), JSON.stringify(result, null, 2))
console.log(`Duración ${result.duration_s} s · ${users} usuarios · ${samples.length} solicitudes (${result.requests_per_s}/s) · errores ${failures.length}`)
console.log(`Global: p50 ${result.total.p50} ms · p95 ${result.total.p95} ms · p99 ${result.total.p99} ms · máx ${result.total.max} ms · <3 s: ${result.total.under3s}%`)
for (const [k, v] of Object.entries(result.endpoints)) console.log(`  ${k.padEnd(20)} n=${String(v.n).padStart(5)} p50=${String(v.p50).padStart(5)} p95=${String(v.p95).padStart(5)} máx=${String(v.max).padStart(5)} ms`)
for (const f of failures.slice(0, 10)) console.log('  FALLO', JSON.stringify(f))
console.log(result.passed ? 'CARGA OK: 95 % o más bajo 3 s y sin errores' : 'CARGA NO CUMPLE')
process.exit(result.passed ? 0 : 1)
