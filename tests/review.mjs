// Local review only. Serves the compiled source with an isolated fixture database.
import { spawn, spawnSync } from 'node:child_process'
import { existsSync, mkdirSync, writeFileSync } from 'node:fs'
const php=process.env.PHP_BINARY||(existsSync('C:/xampp/php/php.exe')?'C:/xampp/php/php.exe':'php')
if(!existsSync('dist/index.html'))throw new Error('Ejecute npm run build antes de iniciar la revisión.')
let database=process.env.IE22627_REVIEW_DB
if(!database){const fixture=spawnSync(php,['tests/browser-fixture.php'],{encoding:'utf8',windowsHide:true});if(fixture.status!==0)throw new Error(fixture.stderr||fixture.stdout);database=JSON.parse(fixture.stdout).database}
if(!/^ie22627_ui_[a-zA-Z0-9_]+$/.test(database))throw new Error('La revisión solo admite bases aisladas ie22627_ui_.')
const port=Number(process.env.IE22627_REVIEW_PORT||8088)
if(!Number.isInteger(port)||port<1024||port>65535)throw new Error('Puerto de revisión no válido.')
const url=`http://127.0.0.1:${port}/ie-22627/`
mkdirSync('output',{recursive:true});writeFileSync('output/review.json',JSON.stringify({database,url},null,2))
console.log(`Revisión local: ${url}\nBase aislada: ${database}\nCtrl+C detiene el servidor. La instalación de XAMPP se conserva.`)
const server=spawn(php,['-S',`127.0.0.1:${port}`,'tests/router.php'],{env:{...process.env,IE22627_ENV:'test',IE22627_DB_NAME:database},stdio:'inherit',windowsHide:true})
server.on('exit',code=>process.exit(code??0));process.on('SIGINT',()=>server.kill());process.on('SIGTERM',()=>server.kill())
