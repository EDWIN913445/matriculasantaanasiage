<?php
declare(strict_types=1);
require_once __DIR__.'/domain.php';

const SESSION_IDLE_SECONDS = 1800;
function publicSchoolIdentity(PDO $db): array {return one($db,'SELECT name,district FROM institutions ORDER BY id LIMIT 1');}

function startLocalSession(): void {
    $https=!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off';
    if(getenv('IE22627_ENV')==='production'&&!$https)jsonResponse(['error'=>'Se requiere una conexión HTTPS.'],403);
    ini_set('session.use_strict_mode','1');
    ini_set('session.use_only_cookies','1');
    session_name('IE22627SESSION');
    session_set_cookie_params(['httponly'=>true,'samesite'=>'Strict','secure'=>!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off','path'=>'/']);
    session_start();
    if(isset($_SESSION['last_activity'])&&time()-(int)$_SESSION['last_activity']>SESSION_IDLE_SECONDS){
        $_SESSION=[];
        session_regenerate_id(true);
    }
    if(!empty($_SESSION['user_id']))$_SESSION['last_activity']=time();
}
function currentActor(PDO $db): array {
    if(empty($_SESSION['user_id']))return [];
    if(isset($_SESSION['last_activity'])&&time()-(int)$_SESSION['last_activity']>SESSION_IDLE_SECONDS)return [];
    $u=one($db,'SELECT id,username,display_name,role,auth_version FROM local_users WHERE id=? AND active=1',[$_SESSION['user_id']]);
    return $u&&(int)$u['auth_version']===(int)($_SESSION['auth_version']??0)?$u:[];
}
function requireRole(PDO $db,array $roles,bool $write=false): array {
    $actor=currentActor($db);if(!$actor)fail('Inicie sesión para acceder al sistema.',401);
    if(!in_array($actor['role'],$roles,true))fail('Su cuenta no tiene permiso para esta acción.',403);
    $token=$_SESSION['csrf']??'';$provided=$_SERVER['HTTP_X_CSRF_TOKEN']??'';
    if($write&&(!$token||!$provided||!hash_equals($token,$provided)))fail('Sesión de formulario no válida. Recargue la página.',403);
    return $actor;
}
function sessionAction(PDO $db,array $v): array {
    if(($v['action']??'')==='logout'){
        $u=requireRole($db,array_keys(ROLE_PERMISSIONS),true);auditEvent($db,'session.logout','',$u['id']);
        $_SESSION=[];
        $params=session_get_cookie_params();
        setcookie(session_name(),'', ['expires'=>time()-3600,'path'=>$params['path'],'secure'=>$params['secure'],'httponly'=>true,'samesite'=>'Strict']);
        session_destroy();
        return ['user'=>null,'csrf'=>'','institution'=>publicSchoolIdentity($db)];
    }
    $username=required($v,'username',80);$password=required($v,'password',200);
    $buckets=[hash('sha256','user:'.mb_strtolower($username)),hash('sha256','ip:'.($_SERVER['REMOTE_ADDR']??'local'))];
    sort($buckets); // Orden fijo de bloqueo entre ingresos simultáneos.
    // Fase 8 (prueba de carga): varios ingresos simultáneos desde la misma IP (red de la institución)
    // provocaban interbloqueos con INSERT IGNORE (bloqueo compartido que luego se eleva). Ahora el
    // registro se bloquea en exclusiva desde el inicio y un interbloqueo residual se reintenta.
    for($try=1;;$try++){ try { $valid=loginAttempt($db,$buckets,$username,$password,$u); break; }
        catch(PDOException $e){ if($try>=3||!in_array($e->errorInfo[1]??0,[1213,1205],true))throw $e; usleep(random_int(20000,80000)*$try); } }
    if(!$valid)fail('Usuario o contraseña incorrectos.',401);
    session_regenerate_id(true);
    $_SESSION=['user_id'=>$u['id'],'auth_version'=>$u['auth_version'],'csrf'=>bin2hex(random_bytes(32)),'last_activity'=>time()];
    return ['user'=>safeUser($db,currentActor($db)),'csrf'=>$_SESSION['csrf'],'institution'=>publicSchoolIdentity($db)];
}
function loginAttempt(PDO $db,array $buckets,string $username,string $password,?array &$u): bool {
    return transaction($db,function()use($db,$buckets,$username,$password,&$u){
        foreach($buckets as $bucket){
            run($db,'INSERT INTO login_attempts(bucket,window_start) VALUES(?,?) ON DUPLICATE KEY UPDATE bucket=bucket',[$bucket,time()]);
            $a=one($db,'SELECT * FROM login_attempts WHERE bucket=? FOR UPDATE',[$bucket]);
            if(time()-(int)$a['window_start']>=900)run($db,'UPDATE login_attempts SET attempts=0,window_start=? WHERE bucket=?',[time(),$bucket]);
            elseif((int)$a['attempts']>=10)fail('Demasiados intentos. Espere 15 minutos e intente de nuevo.',429);
        }
        $u=one($db,'SELECT * FROM local_users WHERE username=? AND active=1',[$username]);
        $valid=password_verify($password,$u['password_hash']??'$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.')&&!!$u;
        foreach($buckets as $bucket)run($db,'UPDATE login_attempts SET attempts=attempts+1 WHERE bucket=?',[$bucket]);
        if($valid)foreach($buckets as $bucket)run($db,'DELETE FROM login_attempts WHERE bucket=?',[$bucket]);
        auditEvent($db,$valid?'session.login':'session.failed','',$valid?$u['id']:'');
        return $valid;
    });
}
function validatePassword(string $password): void {
    if(mb_strlen($password)<14||strlen($password)>72)fail('Use una contraseña de al menos 14 caracteres y como máximo 72 bytes.');
}
