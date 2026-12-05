import { chromium, expect } from '@playwright/test'
import { spawn, spawnSync } from 'node:child_process'
import { existsSync, mkdirSync, writeFileSync, readdirSync, statSync } from 'node:fs'
import { createServer } from 'node:net'
import { once } from 'node:events'
import { completionUi } from './browser-completion.mjs'

const sourceFiles = directory => readdirSync(directory, { withFileTypes: true }).flatMap(entry => entry.isDirectory() ? sourceFiles(`${directory}/${entry.name}`) : [`${directory}/${entry.name}`])
if (!existsSync('dist/index.html') || ['index.html','vite.config.ts','package.json',...sourceFiles('src'),...sourceFiles('public')].some(file => statSync(file).mtimeMs > statSync('dist/index.html').mtimeMs)) throw new Error('La compilación está ausente o desactualizada. Ejecute npm run build correctamente antes de test:ui.')

const php = process.env.PHP_BINARY || (existsSync('C:/xampp/php/php.exe') ? 'C:/xampp/php/php.exe' : 'php')
const fixture = spawnSync(php, ['tests/browser-fixture.php'], { encoding: 'utf8' })
if (fixture.status !== 0) throw new Error(fixture.stderr || fixture.stdout)
const setup = JSON.parse(fixture.stdout)
const socket = createServer().listen(0, '127.0.0.1'); await once(socket, 'listening')
const port = socket.address().port; await new Promise(resolve => socket.close(resolve))
const base = `http://127.0.0.1:${port}/ie-22627/`
mkdirSync('output/qa', { recursive: true }); mkdirSync('output/pdf', { recursive: true })
const setYear = (year, status) => { const r = spawnSync(php, ['tests/set-year-status.php', year, status], { env: { ...process.env, IE22627_ENV: 'test', IE22627_DB_NAME: setup.database }, encoding: 'utf8' }); if (r.status !== 0) throw new Error('No se pudo cambiar el estado del año de prueba: ' + (r.stderr || r.status)) }
// La interfaz solo edita el año activo más reciente: la prueba activa 2027 únicamente cuando lo modifica.
const editYear = async year => { setYear('qa-2027', year === 'qa-2027' ? 'Activo' : 'Inactivo'); await page.evaluate(v => localStorage.setItem('ie22627-selected-school-year', v), year) }
const server = spawn(php, ['-S', `127.0.0.1:${port}`, 'tests/router.php'], { env: { ...process.env, IE22627_ENV:'test', IE22627_DB_NAME: setup.database }, stdio: 'ignore', windowsHide: true })
const browser = await chromium.launch({ executablePath: process.env.CHROME_BINARY || 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true })
const context = await browser.newContext({ viewport: { width: 1440, height: 1000 }, acceptDownloads: true })
const page = await context.newPage(); const errors = []; const results = []
page.on('pageerror', error => errors.push(error.message))
page.on('dialog', dialog => dialog.accept())
const ok = label => { results.push(label); console.log(`UI OK ${results.length} · ${label}`) }
const go = async path => { await page.goto(base + path); await expect(page.locator('.state-screen')).toHaveCount(0); await expect(page.getByRole('heading', { level: 1 })).toBeVisible() }
const reload = async () => { await page.reload(); await expect(page.locator('.state-screen')).toHaveCount(0) }
const dialog = () => page.getByRole('dialog')
const closeDialog = async () => { await dialog().getByRole('button', { name: 'Cerrar', exact: true }).first().click(); await expect(dialog()).toHaveCount(0) }
const saveDialog = async () => dialog().getByRole('button', { name: 'Guardar', exact: true }).click()
async function academic(year = 'y-2026', grade = 'g-1', section = 's-1b') {
  await page.getByLabel('Año escolar', { exact: true }).selectOption(year)
  await page.getByLabel('Grado', { exact: true }).selectOption(grade)
  await page.getByLabel('Sección', { exact: true }).selectOption(section)
}
async function login(username, password) {
  await go('acceso')
  const logout = page.getByRole('button', { name: 'Cerrar sesión', exact: true })
  if (await logout.count()) await logout.click()
  await page.getByLabel('Usuario o correo institucional', { exact: true }).fill(username)
  await page.getByLabel('Contraseña', { exact: true }).fill(password)
  await page.getByRole('button', { name: 'Ingresar', exact: true }).click()
  await expect(page.locator('.app-shell')).toBeVisible()
  await expect(page).not.toHaveURL(/\/acceso$/)
}
async function enroll(code, date, section = 's-1a') {
  await go('matricula/individual')
  await page.getByLabel('Buscar estudiante por nombres, apellidos, documento o código').fill(code)
  await page.getByRole('row').filter({ hasText: code }).getByRole('button', { name: 'Seleccionar', exact: true }).click()
  await academic('y-2026', 'g-1', section)
  await page.getByLabel('Fase', { exact: false }).selectOption('ph-1')
  await page.getByLabel('Fecha de matrícula', { exact: false }).fill(date)
  await page.getByRole('button', { name: 'Continuar', exact: true }).click()
  await page.getByRole('button', { name: 'Continuar', exact: true }).click()
  await page.getByRole('button', { name: 'Confirmar matrícula', exact: true }).click()
  await expect(page.getByRole('status').filter({ hasText: 'registrada.' })).toBeVisible()
}
async function printReport(name) {
  await expect(page.locator('.print-document')).toBeVisible()
  await page.pdf({ path: `output/pdf/${name}.pdf`, preferCSSPageSize: true, printBackground: true })
  await closeDialog()
}
async function screen(path, name, mobile) {
  await go(path)
  if (name === 'asignaciones') await page.getByRole('button', { name: 'Horario', exact: true }).click()
  if (['turnos', 'fechas', 'grados', 'asignaciones'].includes(name)) await page.getByLabel('Año escolar', { exact: true }).selectOption('y-2026')
  if (name === 'asistencia') { await academic(); await page.getByLabel('Mes', { exact: true }).selectOption('3') }
  if (name === 'asignaciones') await expect(page.locator('.schedule-block')).toBeVisible()
  else await expect(page.locator('tbody tr').first()).toBeVisible()
  await expect(page.locator('.state-screen')).toHaveCount(0)
  await page.screenshot({ path: `output/qa/${name}-${mobile ? 'movil' : 'desktop'}.png`, fullPage: true, animations: 'disabled' })
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth)
  if (overflow > 2) throw new Error(`Desborde en ${path}: ${overflow}px`)
}
async function report(section, grade, suffix) {
  await go('matricula/reportes/estudiantes-seccion'); await academic('y-2026', grade, section)
  const download = page.waitForEvent('download'); await page.getByRole('button', { name: 'Exportar CSV', exact: true }).click(); await (await download).saveAs(`output/qa/estudiantes-${suffix}.csv`)
  await page.getByRole('button', { name: 'Vista imprimible / PDF', exact: true }).click(); await printReport(`estudiantes-${suffix}`)
}
async function payroll(section, grade, suffix) {
  await go('matricula/nomina'); await academic('y-2026', grade, section)
  await page.getByLabel('Responsable de aprobación', { exact: true }).fill('Emisor ficticio QA')
  await page.getByLabel('Resolución institucional', { exact: true }).fill('QA-APROBACION')
  await page.getByLabel('Fecha de aprobación', { exact: true }).fill('2026-03-11')
  await page.getByRole('button', { name: 'Generar nómina', exact: true }).click()
  await expect(dialog()).toBeVisible()
  if (suffix) await printReport(`nomina-${suffix}`)
}
try {
  for (let i = 0; i < 50; i++) { try { const r = await fetch(base); if (r.ok) break } catch {} await new Promise(r => setTimeout(r, 100)) }
  const anonymousRequests = []
  const trackAnonymous = request => { if(request.url().includes('/api/') && !request.url().includes('resource=session')) anonymousRequests.push(request.url()) }
  page.on('request', trackAnonymous)
  for(const path of ['', 'estudiantes', 'administracion/ambientes', 'administracion/grados', 'administracion/anios', 'administracion/asignaciones', 'matricula/individual', 'matricula/continuidad', 'matricula/traslados', 'matricula/reportes/estudiantes-seccion', 'matricula/nomina', 'matricula/nominas-recibidas', 'asistencia', 'ruta-desconocida']) {
    await go(path); await expect(page).toHaveURL(base + 'acceso'); await expect(page.locator('.app-shell,.sidebar,.topbar')).toHaveCount(0); await expect(page.getByLabel('Contraseña', { exact: true })).toBeVisible()
  }
  if(anonymousRequests.length) throw new Error(`Se solicitaron datos antes del ingreso: ${anonymousRequests.join(', ')}`)
  page.off('request', trackAnonymous)
  await expect(page.locator('body')).not.toContainText('EmisorSantaAna!'); await expect(page.locator('body')).not.toContainText('ReceptorSantaAna!')
  await page.screenshot({ path: 'output/qa/ingreso-desktop.png', fullPage: true, animations: 'disabled' }); ok('Sin sesión: todas las rutas llevan solo al ingreso, sin menú ni solicitudes de datos')
  await page.getByLabel('Usuario o correo institucional', { exact: true }).fill('emisor.demo'); await page.getByLabel('Contraseña', { exact: true }).fill('incorrecta'); await page.getByRole('button', { name: 'Ingresar', exact: true }).click(); await expect(page.getByRole('alert')).toContainText('incorrectos'); await expect(page.locator('.app-shell')).toHaveCount(0); ok('Contraseña incorrecta mantiene oculto todo el sistema')
  await page.setViewportSize({ width: 390, height: 844 }); await go('estudiantes'); await page.screenshot({ path: 'output/qa/ingreso-movil.png', fullPage: true, animations: 'disabled' }); await page.setViewportSize({ width: 1440, height: 1000 })
  await login('admin.test', 'AdminPruebasSantaAna!'); ok('Ingreso válido habilita el sistema y respeta la ruta solicitada')
  await go(''); await expect(page.getByRole('button', { name: /Ambientes Aulas/ })).toBeVisible()
  await go('administracion/ambientes'); await page.getByRole('button', { name: 'Registrar ambiente', exact: true }).click()
  await dialog().getByLabel('Código', { exact: false }).fill('UI-AULA')
  await dialog().getByLabel('Nombre', { exact: false }).fill('Aula de prueba UI')
  await dialog().getByLabel('Capacidad', { exact: false }).fill('40')
  await saveDialog(); await expect(dialog()).toHaveCount(0); await reload(); await expect(page.getByRole('row').filter({ hasText: 'UI-AULA' })).toContainText('Aula de prueba UI')
  await page.getByRole('row').filter({ hasText: 'UI-AULA' }).getByRole('button', { name: 'Editar', exact: true }).click()
  await dialog().getByLabel('Nombre', { exact: false }).fill('Aula persistida UI'); await saveDialog(); await expect(dialog()).toHaveCount(0)
  ok('Ambiente creado y editado por interfaz; persiste tras recarga')
  await go('administracion/turnos'); await page.getByLabel('Año escolar', { exact: true }).selectOption('y-2026'); await page.getByRole('button', { name: 'Registrar turno', exact: true }).click()
  await dialog().getByLabel('Nombre', { exact: false }).fill('Turno UI')
  await dialog().getByLabel('Hora de inicio', { exact: false }).fill('14:00'); await saveDialog(); await expect(dialog().getByRole('alert')).toContainText('posterior')
  await dialog().getByLabel('Hora de inicio', { exact: false }).fill('08:00'); await saveDialog(); await expect(dialog()).toHaveCount(0); await reload(); await page.getByLabel('Año escolar', { exact: true }).selectOption('y-2026'); await expect(page.getByRole('row').filter({ hasText: 'Turno UI' })).toContainText('08:00')
  ok('Turno persistido y rechazo visible del horario invertido')
  await go('administracion/grados'); await page.getByLabel('Año escolar', { exact: true }).selectOption('y-2026')
  await page.locator('tr.section-row').filter({ hasText: 'Sección B' }).getByTitle('Ver', { exact: true }).click()
  await dialog().getByLabel('Ambiente asignado', { exact: true }).selectOption(await dialog().getByLabel('Ambiente asignado', { exact: true }).locator('option').filter({ hasText: 'UI-AULA' }).getAttribute('value'))
  await dialog().getByLabel('Turno del año', { exact: true }).selectOption(await dialog().getByLabel('Turno del año', { exact: true }).locator('option').filter({ hasText: 'Turno UI' }).getAttribute('value'))
  await dialog().getByRole('button', { name: 'Guardar aula y turno', exact: true }).click()
  await expect(dialog().getByRole('status')).toContainText('vinculados'); await closeDialog(); await reload(); await page.getByLabel('Año escolar', { exact: true }).selectOption('y-2026')
  await expect(page.locator('tr.section-row').filter({ hasText: 'Sección B' })).toContainText('Aula persistida UI')
  await expect(page.locator('tr.section-row').filter({ hasText: 'Sección B' })).toContainText('Turno UI')
  await go('administracion/ambientes'); await expect(page.getByRole('row').filter({ hasText: 'UI-AULA' })).toContainText('1 secciones')
  ok('Aula y turno vinculados a sección; ambas pantallas muestran relación tras recarga')
  await go('administracion/fechas-especiales'); await page.getByLabel('Año escolar', { exact: true }).selectOption('y-2026'); await page.getByRole('button', { name: 'Registrar fecha', exact: true }).click()
  await dialog().getByLabel('Fecha', { exact: false }).fill('2026-03-10'); await dialog().getByLabel('Descripción', { exact: false }).fill('Jornada ficticia UI'); await saveDialog(); await expect(dialog()).toHaveCount(0); await reload(); await page.getByLabel('Año escolar', { exact: true }).selectOption('y-2026'); await expect(page.getByRole('row').filter({ hasText: 'Jornada ficticia UI' })).toContainText('No lectiva')
  ok('Fecha no lectiva registrada desde Administración y conservada al recargar')
  await go('administracion/asignaciones'); await page.getByRole('button', { name: 'Horario', exact: true }).click(); await page.getByLabel('Año escolar', { exact: true }).selectOption('y-2026'); await page.getByRole('button', { name: 'Crear bloque', exact: true }).click()
  await dialog().getByLabel('Docente', { exact: true }).selectOption('st-2'); await dialog().getByLabel('Sección', { exact: true }).selectOption('s-1b'); await dialog().getByLabel('Área', { exact: true }).selectOption('Matemática'); await saveDialog(); await expect(dialog()).toHaveCount(0)
  await page.getByRole('button', { name: 'Crear bloque', exact: true }).click(); await dialog().getByLabel('Docente', { exact: true }).selectOption('st-2'); await dialog().getByLabel('Sección', { exact: true }).selectOption('s-1b'); await dialog().getByLabel('Área', { exact: true }).selectOption('Matemática'); await saveDialog(); await expect(dialog().getByRole('alert')).toContainText('Cruce'); await closeDialog()
  await reload(); await page.getByRole('button', { name: 'Horario', exact: true }).click(); await page.getByLabel('Año escolar', { exact: true }).selectOption('y-2026'); await expect(page.locator('.schedule-block')).toContainText('Matemática')
  await page.getByRole('button', { name: 'Editar bloque', exact: true }).click(); await dialog().getByLabel('Hora de inicio', { exact: true }).fill('09:00'); await dialog().getByLabel('Hora de fin', { exact: true }).fill('09:45'); await saveDialog(); await expect(dialog()).toHaveCount(0)
  await page.screenshot({ path: 'output/qa/horario-desktop.png', fullPage: true }); ok('Horario real creado, persistido, editado y cruce rechazado desde UI')
  await enroll('UI-001', '2026-03-09'); await reload(); ok('Matrícula individual completa desde interfaz')
  setYear('qa-2027', 'Activo'); await page.evaluate(() => localStorage.setItem('ie22627-selected-school-year', 'qa-2027'))
  await go('matricula/continuidad'); await page.getByLabel('Año de origen', { exact: true }).selectOption('y-2026'); await academic('qa-2027', 'g-2', 's-2a'); await page.getByLabel('Fase', { exact: false }).selectOption('qa-phase'); await page.getByLabel('Fecha de matrícula', { exact: false }).fill('2027-03-01')
  await page.getByLabel('Seleccionar Prueba 001 Persona ficticia', { exact: true }).check(); await page.getByRole('button', { name: 'Confirmar continuidad', exact: true }).click(); await expect(page.getByRole('heading', { name: 'Resultado por estudiante', exact: true })).toBeVisible(); await expect(page.locator('.text-success')).toContainText('Registrado'); ok('Continuidad 2026–2027 conserva matrícula futura')
  setYear('qa-2027', 'Inactivo'); await page.evaluate(() => localStorage.setItem('ie22627-selected-school-year', 'y-2026'))
  await go('matricula/cambio-seccion'); await page.getByRole('button', { name: 'Agregar cambio', exact: true }).click(); await dialog().getByLabel('Buscar matrícula activa por nombre, documento o código').fill('UI-001'); await dialog().getByRole('row').filter({ hasText: '2026' }).getByRole('button', { name: 'Seleccionar matrícula', exact: true }).click()
  await dialog().getByLabel('Sección de destino', { exact: true }).selectOption('s-1b'); await dialog().getByLabel('Fecha del cambio', { exact: true }).fill('2026-03-09'); await dialog().getByLabel('Resolución', { exact: true }).fill('QA-CAMBIO'); await dialog().getByRole('button', { name: 'Confirmar cambio', exact: true }).click(); await expect(dialog()).toHaveCount(0); await reload(); await expect(page.getByRole('row').filter({ hasText: 'Prueba 001' })).toContainText('A → B'); ok('Cambio de sección persistido e historial visible')
  await report('s-1b', 'g-1', 'corto'); ok('CSV y PDF de estudiantes con pocos registros generados')
  await login('emisor.demo', 'EmisorSantaAna!'); await payroll('s-1b', 'g-1')
  const secondContext = await browser.newContext(); const second = await secondContext.newPage(); second.on('dialog', d => d.accept())
  await second.goto(base + 'acceso'); await second.getByLabel('Usuario o correo institucional', { exact: true }).fill('emisor.demo'); await second.getByLabel('Contraseña', { exact: true }).fill('EmisorSantaAna!'); await second.getByRole('button', { name: 'Ingresar', exact: true }).click(); await expect(second.locator('.app-shell')).toBeVisible()
  await second.goto(base + 'matricula/nomina'); await second.getByRole('button', { name: 'Ver / imprimir', exact: true }).click(); await expect(second.locator('.print-document')).toContainText('Versión 1')
  await Promise.all([dialog().getByRole('button', { name: 'Enviar nómina', exact: true }).click(), second.getByRole('dialog').getByRole('button', { name: 'Enviar nómina', exact: true }).click()])
  await expect(dialog().getByText('Enviada por', { exact: false })).toContainText('Emisor ficticio'); await expect(second.getByRole('button', { name: 'Versión enviada', exact: true })).toBeDisabled(); await secondContext.close(); ok('Dos sesiones de navegador envían la misma versión y conservan una sola recepción')
  await printReport('nomina-corta'); await payroll('s-1b', 'g-1'); await expect(dialog().locator('.print-document')).toContainText('Versión 2'); await closeDialog()
  await login('receptor.demo', 'ReceptorSantaAna!'); await go('matricula/nominas-recibidas'); await page.getByRole('button', { name: 'Consultar versión recibida', exact: true }).click(); await expect(dialog().locator('.print-document')).toContainText('Versión 1'); await expect(dialog().locator('tbody tr')).toHaveCount(1); await closeDialog(); ok('Envío de versión 1 y consulta en bandeja tras generar versión 2'); await login('admin.test','AdminPruebasSantaAna!')
  await go('matricula/traslados'); await page.getByRole('button', { name: 'Agregar traslado', exact: true }).click(); await dialog().getByLabel('Buscar matrícula activa por nombre, documento o código').fill('UI-001'); await dialog().getByRole('row').filter({ hasText: '2026' }).getByRole('button', { name: 'Seleccionar matrícula', exact: true }).click(); await dialog().getByLabel('Código modular o nombre', { exact: true }).fill('QA-IE'); await dialog().getByRole('button', { name: 'Seleccionar institución', exact: true }).click(); await dialog().getByLabel('Fecha', { exact: true }).fill('2026-03-13'); await dialog().getByLabel('Resolución', { exact: true }).fill('QA-SALIDA'); await dialog().getByLabel('DNI', { exact: true }).check(); await dialog().getByRole('button', { name: 'Guardar traslado', exact: true }).click(); await expect(dialog()).toHaveCount(0); await reload(); await expect(page.getByRole('row').filter({ hasText: 'Prueba 001' })).toContainText('Aplicado'); ok('Traslado de salida selecciona únicamente matrícula de 2026')
  setYear('qa-2027', 'Activo'); await page.evaluate(() => localStorage.setItem('ie22627-selected-school-year', 'qa-2027'))
  await go('estudiantes'); await academic('qa-2027', 'g-2', 's-2a'); await page.getByLabel('Buscar', { exact: true }).fill('UI-001'); await expect(page.getByRole('row').filter({ hasText: 'UI-001' })).toContainText('Activo'); await page.getByRole('row').filter({ hasText: 'UI-001' }).getByRole('button', { name: 'Consultar', exact: true }).click(); await expect(dialog().getByLabel('Estado de matrícula del año consultado', { exact: true })).toHaveValue('Activo'); await closeDialog(); ok('Ficha y filtros de 2027 muestran Activo después del traslado 2026')
  setYear('qa-2027', 'Inactivo'); await page.evaluate(() => localStorage.setItem('ie22627-selected-school-year', 'y-2026'))
  await enroll('UI-001', '2026-03-17', 's-1b')
  await go('estudiantes'); await academic(); await page.getByLabel('Buscar', { exact: true }).fill('UI-001'); await page.getByRole('row').filter({ hasText: 'UI-001' }).getByRole('button', { name: 'Editar', exact: true }).click(); await dialog().getByLabel('Estado de matrícula del año consultado', { exact: true }).selectOption('Retirado'); await dialog().getByLabel('Fecha efectiva del cambio de estado', { exact: true }).fill('2026-03-23'); await dialog().getByLabel('Motivo del cambio de estado', { exact: true }).fill('QA retiro después de reingreso'); await dialog().getByRole('button', { name: 'Guardar ficha completa', exact: true }).click(); await expect(dialog()).toHaveCount(0)
  await go('asistencia'); await academic(); await page.getByLabel('Mes', { exact: true }).selectOption('3'); await expect(page.getByLabel('Prueba 001 Persona ficticia, 2026-03-09', { exact: true })).toBeEnabled(); await expect(page.getByLabel('Prueba 001 Persona ficticia, 2026-03-13', { exact: true })).toHaveValue('TR'); await expect(page.getByLabel('Prueba 001 Persona ficticia, 2026-03-17', { exact: true })).toBeEnabled(); await expect(page.getByLabel('Prueba 001 Persona ficticia, 2026-03-23', { exact: true })).toHaveValue('RE'); await expect(page.getByTitle('Jornada ficticia UI', { exact: true })).toBeVisible(); await expect(page.getByLabel('Prueba 001 Persona ficticia, 2026-03-10', { exact: true })).toBeDisabled(); ok('Reingreso y retiro por fechas exactas; día especial bloqueado con motivo')
  await page.getByRole('button', { name: 'Completar asistencias hasta el día', exact: true }).click(); await page.getByRole('button', { name: 'Guardar cambios', exact: true }).click(); await expect(page.getByRole('status').filter({ hasText: 'Cambios de asistencia guardados' })).toBeVisible(); await reload(); await academic(); await page.getByLabel('Mes', { exact: true }).selectOption('3'); await expect(page.getByLabel('Prueba 001 Persona ficticia, 2026-03-17', { exact: true })).toHaveValue('A'); await page.getByRole('button', { name: 'Cerrar mes', exact: true }).click(); await expect(page.getByRole('status').filter({ hasText: 'Mes cerrado' })).toBeVisible(); await page.getByRole('button', { name: 'Reporte / PDF', exact: true }).click(); await printReport('asistencia-corta'); ok('Asistencia guarda, recarga y cierra el mes; PDF corto generado')
  await go('administracion/fechas-especiales'); await page.getByLabel('Año escolar', { exact: true }).selectOption('y-2026'); await page.getByRole('row').filter({ hasText: 'Jornada ficticia UI' }).getByRole('button', { name: 'Editar', exact: true }).click(); await dialog().getByLabel('Condición', { exact: true }).selectOption('1'); await saveDialog(); await expect(dialog().getByRole('alert')).toContainText('mes cerrado'); await closeDialog(); ok('Pantalla administrativa rechaza afectar un mes cerrado')
  await login('admin.test', 'AdminPruebasSantaAna!'); await report('s-4a', 'g-4', 'largo'); await payroll('s-4a', 'g-4', 'larga'); await go('asistencia'); await academic('y-2026', 'g-4', 's-4a'); await page.getByLabel('Mes', { exact: true }).selectOption('3'); await page.getByRole('button', { name: 'Reporte / PDF', exact: true }).click(); await expect(dialog().locator('tbody tr')).toHaveCount(101); await printReport('asistencia-larga'); ok('Tres PDF con 101 registros generados para revisar paginación')
  // Revisit loaded screens on desktop and narrow viewport; exercise a mobile edit.
  const routes = [['administracion/ambientes', 'ambientes'], ['administracion/turnos', 'turnos'], ['administracion/fechas-especiales', 'fechas'], ['administracion/grados', 'grados'], ['administracion/asignaciones', 'asignaciones'], ['matricula/nomina', 'nomina'], ['asistencia', 'asistencia']]
  for (const [path, name] of routes) await screen(path, name, false)
  await page.setViewportSize({ width: 390, height: 844 })
  for (const [path, name] of routes) await screen(path, name, true)
  await go('administracion/ambientes'); await page.getByRole('row').filter({ hasText: 'UI-AULA' }).getByRole('button', { name: 'Editar', exact: true }).click(); await dialog().getByLabel('Nombre', { exact: false }).fill('Aula móvil UI'); await page.screenshot({ path: 'output/qa/formulario-movil.png', fullPage: true, animations: 'disabled' }); await saveDialog(); await expect(dialog()).toHaveCount(0); await reload(); await expect(page.getByRole('row').filter({ hasText: 'UI-AULA' })).toContainText('Aula móvil UI'); ok('Pantallas nuevas revisadas a 1440px y 390px; edición móvil persistida')
  await page.setViewportSize({ width: 1440, height: 1000 })
  await page.getByLabel('Buscar', { exact: true }).fill('UI-AULA'); await expect(page.locator('tbody tr')).toHaveCount(1); await page.getByRole('button', { name: 'Consultar', exact: true }).click(); await expect(dialog().getByLabel('Código', { exact: false })).toBeDisabled(); await closeDialog(); await page.getByRole('button', { name: 'Desactivar', exact: true }).click(); await reload(); await expect(page.getByRole('row').filter({ hasText: 'UI-AULA' })).toContainText('Inactivo')
  await go('administracion/turnos'); await page.getByLabel('Año escolar', { exact: true }).selectOption('y-2026'); await page.getByRole('row').filter({ hasText: 'Turno UI' }).getByRole('button', { name: 'Editar', exact: true }).click(); await dialog().getByLabel('Hora de fin', { exact: false }).fill('14:00'); await saveDialog(); await expect(dialog()).toHaveCount(0); await page.getByRole('row').filter({ hasText: 'Turno UI' }).getByRole('button', { name: 'Desactivar', exact: true }).click()
  await go('administracion/grados'); await page.getByLabel('Año escolar', { exact: true }).selectOption('y-2026'); await expect(page.locator('tr.section-row').filter({ hasText: 'Sección B' })).toContainText('Inactivo'); await page.locator('tr.section-row').filter({ hasText: 'Sección B' }).getByTitle('Ver', { exact: true }).click(); await expect(dialog().getByLabel('Ambiente asignado', { exact: true }).locator('option:checked')).toContainText('Inactivo'); await expect(dialog().getByLabel('Turno del año', { exact: true }).locator('option:checked')).toContainText('Inactivo'); await closeDialog(); ok('Consulta, búsqueda y desactivación conservan aula y turno asignados')
  await go('administracion/fechas-especiales'); await page.getByLabel('Año escolar', { exact: true }).selectOption('y-2026'); await page.getByRole('button', { name: 'Registrar fecha', exact: true }).click(); await dialog().getByLabel('Fecha', { exact: false }).fill('2026-04-15'); await dialog().getByLabel('Descripción', { exact: false }).fill('Fecha lectiva UI para retirar'); await dialog().getByLabel('Condición', { exact: true }).selectOption('1'); await saveDialog(); await expect(dialog()).toHaveCount(0)
  await page.getByRole('row').filter({ hasText: 'Fecha lectiva UI para retirar' }).getByRole('button', { name: 'Editar', exact: true }).click(); await dialog().getByLabel('Fecha', { exact: false }).fill('2026-04-16'); await saveDialog(); await expect(dialog()).toHaveCount(0); await page.getByRole('row').filter({ hasText: 'Fecha lectiva UI para retirar' }).getByRole('button', { name: 'Retirar', exact: true }).click(); await reload(); await page.getByLabel('Año escolar', { exact: true }).selectOption('y-2026'); await expect(page.getByRole('row').filter({ hasText: 'Fecha lectiva UI para retirar' })).toContainText('Retirado'); ok('Edición y retirada de fechas persisten desde interfaz')
  await go('administracion/asignaciones'); await page.getByRole('button', { name: 'Horario', exact: true }).click(); await page.getByLabel('Año escolar', { exact: true }).selectOption('y-2026'); await page.getByLabel('Consultar por docente', { exact: true }).selectOption('st-2'); await page.getByLabel('Consultar por sección', { exact: true }).selectOption('s-1b'); await expect(page.locator('.schedule-block')).toHaveCount(1); await page.getByRole('button', { name: 'Crear bloque', exact: true }).click(); await dialog().getByLabel('Área', { exact: true }).selectOption('Matemática'); await dialog().getByLabel('Día', { exact: true }).selectOption('2'); await saveDialog(); await expect(dialog()).toHaveCount(0); await expect(page.locator('.schedule-block')).toHaveCount(2); await page.locator('.schedule-days > section').filter({ has: page.getByRole('heading', { name: 'Martes', exact: true }) }).getByRole('button', { name: 'Eliminar bloque', exact: true }).click(); await expect(page.locator('.schedule-block')).toHaveCount(1); ok('Consulta por docente/sección y eliminación de bloque verificadas en UI')
  await go('asistencia'); await academic('y-2026', 'g-4', 's-4a'); await page.getByLabel('Mes', { exact: true }).selectOption('3'); const cell = page.getByLabel('Prueba 003 Persona ficticia, 2026-03-09', { exact: true }); await cell.selectOption('A'); await page.getByRole('button', { name: 'Cancelar', exact: true }).click(); await expect(cell).toHaveValue(''); await cell.selectOption('A'); await page.getByRole('button', { name: 'Guardar cambios', exact: true }).click(); await expect(page.getByRole('status').filter({ hasText: 'guardados' })).toBeVisible(); await page.getByRole('button', { name: 'Limpiar mes', exact: true }).click(); await page.getByRole('button', { name: 'Guardar cambios', exact: true }).click(); await expect(cell).toHaveValue(''); ok('Cancelar y limpiar asistencia mantienen el guardado por cambios')
  await login('consulta.demo', 'ConsultaSantaAna!'); await go('matricula/nomina'); await expect(page.getByRole('heading',{name:'Acceso restringido'})).toBeVisible(); await go('matricula/nominas-recibidas'); await expect(page.getByRole('heading',{name:'Acceso restringido'})).toBeVisible(); ok('Interfaz rechaza acceso a nóminas y bandeja para cuenta sin permisos')
  await login('receptor.demo', 'ReceptorSantaAna!'); await page.setViewportSize({ width: 390, height: 844 }); await go('matricula/nominas-recibidas'); await expect(page.locator('tbody tr')).toHaveCount(1); await page.screenshot({ path: 'output/qa/bandeja-movil.png', fullPage: true, animations: 'disabled' }); await page.getByRole('button', { name: 'Consultar versión recibida', exact: true }).click(); await expect(dialog().locator('.print-document')).toContainText('Versión 1'); await closeDialog(); ok('Bandeja y versión recibida consultadas también en móvil')
  await page.setViewportSize({ width: 1440, height: 1000 })
  const sibling = await context.newPage(); await sibling.goto(base + 'estudiantes'); await expect(sibling.locator('.app-shell')).toBeVisible()
  await page.locator('.account').click(); await page.getByRole('button', { name: 'Cerrar sesión', exact: true }).click(); await expect(page).toHaveURL(base + 'acceso'); await expect(page.locator('.app-shell')).toHaveCount(0); await expect(sibling).toHaveURL(base + 'acceso'); await expect(sibling.locator('.app-shell')).toHaveCount(0); await sibling.close(); ok('Cerrar sesión oculta el sistema y cierra el acceso de las demás pestañas')
  await page.goBack(); await expect(page.getByLabel('Contraseña', { exact: true })).toBeVisible(); await expect(page.locator('.app-shell')).toHaveCount(0); await reload(); await expect(page.locator('.app-shell')).toHaveCount(0); await go('administracion/ambientes'); await expect(page).toHaveURL(base + 'acceso'); ok('Atrás, recarga y enlace directo no recuperan el sistema después de salir')
  await login('admin.test', 'AdminPruebasSantaAna!'); await go('estudiantes'); await expect(page.getByLabel('Buscar', { exact: true })).toBeVisible(); const sessionCookie = (await context.cookies()).find(c => c.name === 'IE22627SESSION'); const expiry = spawnSync(php, ['tests/expire-session.php', sessionCookie.value], { encoding: 'utf8', windowsHide: true }); if(expiry.status !== 0) throw new Error(expiry.stderr || 'No se pudo vencer la sesión de prueba'); await page.getByLabel('Buscar', { exact: true }).fill('UI-001'); await expect(page).toHaveURL(base + 'acceso'); await expect(page.locator('.app-shell')).toHaveCount(0); ok('Una respuesta 401 por sesión vencida retira los datos y devuelve al ingreso')
  await completionUi({ page, context, browser, base, go, reload, login, dialog, closeDialog, saveDialog, academic, ok, editYear })
  if (errors.length) throw new Error(errors.join('\n'))
  ok('Sin errores JavaScript del navegador')
} catch (error) {
  await page.screenshot({ path: 'output/qa/fallo.png', fullPage: true })
  writeFileSync('output/qa/fallo.html', await page.content())
  throw error
} finally {
  writeFileSync('output/qa/resultado.json', JSON.stringify({ database: setup.database, base, results, errors, date: new Date().toISOString() }, null, 2))
  console.log(`Base UI aislada conservada: ${setup.database}`)
  await browser.close(); server.kill()
}
