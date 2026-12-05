<?php
// Real HTTP checks; uses only the integration suite's fictitious database.
foreach(['students','enrollments','continuity','attendance','summary','catalogs','capacity','institutions','transfers','section-changes','payrolls','rooms','shifts','section-catalogs','special-dates','schedule-catalogs','schedule','payroll-inbox'] as $resource){
    http($resource,[],null,'GET',401);
}
check(true,'Todos los recursos escolares rechazan lecturas sin sesión, antes de validar parámetros');
foreach(['students','enrollments','continuity','transfers','section-changes','payrolls','attendance','attendance-close','academic-status','non-teaching-days','rooms','shifts','special-dates','section-catalogs','schedule','payroll-send'] as $resource){
    http($resource,[],[],'POST',401);
}
http('students',['id'=>'x'],[],'PATCH',401);
check(true,'Todas las escrituras escolares rechazan peticiones sin sesión');
endpointHttp($base.'data.php',null,'GET',401);endpointHttp($base.'data.php',[],'PUT',401);endpointHttp($base.'data.php',['action'=>'reset'],'POST',401);
check(true,'Administración rechaza leer, guardar o restaurar datos sin sesión');
$anon=http('session');check($anon['user']===null,'Solo el estado anónimo de sesión permanece público');
login();$authenticated=http('catalogs');$admin=endpointHttp($base.'data.php');check(count($authenticated['years'])>0&&count($admin['schoolYears'])>0,'Una sesión válida permite cargar módulos y Administración');
$savedToken=$csrf;$csrf='';http('rooms',[],[],'POST',403);endpointHttp($base.'data.php',[],'PUT',403);$csrf=$savedToken;check(true,'CSRF requerido también para escrituras fuera de nóminas');
$oldCookie=$cookie;$oldCsrf=$csrf;http('session',[],['action'=>'logout']);$cookie=$oldCookie;$csrf=$oldCsrf;
http('students',[],null,'GET',401);endpointHttp($base.'data.php',null,'GET',401);check(true,'Cerrar sesión invalida la cookie anterior en ambas API');
login();run($db,"UPDATE local_users SET active=0 WHERE username='admin.test'");http('catalogs',[],null,'GET',401);endpointHttp($base.'data.php',null,'GET',401);run($db,"UPDATE local_users SET active=1 WHERE username='admin.test'");check(true,'Una cuenta desactivada pierde acceso aunque conserve la cookie');
login();preg_match('/IE22627SESSION=([^;]+)/',$cookie,$sessionMatch);
$sessionProcess=proc_open([PHP_BINARY,__DIR__.'/expire-session.php',$sessionMatch[1]],[0=>['pipe','r'],1=>['pipe','w'],2=>['file',$log,'a']],$sessionPipes);
$expired=stream_get_contents($sessionPipes[1]);fclose($sessionPipes[0]);fclose($sessionPipes[1]);$exit=proc_close($sessionProcess);
if($exit!==0||trim($expired)!=='OK')throw new RuntimeException('No se pudo preparar la sesión vencida de prueba.');
http('catalogs',[],null,'GET',401);endpointHttp($base.'data.php',null,'GET',401);check(http('session')['user']===null,'Inactividad superior a 30 minutos expira la sesión y bloquea ambas API');
// Leave this block anonymous; the existing suite checks its original login flow.
$cookie='';$csrf='';
