import { spawnSync } from 'node:child_process'
import { existsSync } from 'node:fs'
const php=process.env.PHP_BINARY||(existsSync('C:/laragon/bin/php/php-8.3.36-Win32-vs16-x64/php.exe')?'C:/laragon/bin/php/php-8.3.36-Win32-vs16-x64/php.exe':existsSync('C:/xampp/php/php.exe')?'C:/xampp/php/php.exe':'php')
for (const script of ['tests/unit/crear-matricula.php','tests/unit/modulos-fase2.php','tests/unit/fases3a6.php','tests/integration.php','tests/installation.php','tests/audit-regressions.php','tests/audit-upgrade.php']) {
 const result=spawnSync(php,[script],{stdio:'inherit',windowsHide:true})
 if(result.error)console.error(result.error.message)
 if(result.status!==0)process.exit(result.status??1)
}
