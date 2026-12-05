<?php
// CLI only. Read a JSON object from stdin; never pass passwords on command lines.
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../api/security.php';
try {
 $v=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);if(!is_array($v))throw new RuntimeException('JSON no válido.');
 $username=required($v,'username',80);$name=required($v,'display_name',100);$password=required($v,'password',200);validatePassword($password);
 transaction(db(),function()use($username,$name,$password){
  rows(db(),'SELECT id FROM local_users ORDER BY id FOR UPDATE');
  if(one(db(),"SELECT id FROM local_users WHERE role='administrador' AND active=1"))throw new RuntimeException('Ya existe un administrador activo. Use Seguridad para administrar las cuentas.');
  $id=uid('admin');run(db(),"INSERT INTO local_users(id,username,display_name,password_hash,role) VALUES(?,?,?,?,'administrador')",[$id,$username,$name,password_hash($password,PASSWORD_DEFAULT)]);
  auditEvent(db(),'account.bootstrap',$id,$id);
 });
 echo "Administrador creado. Inicie sesión y configure la institución, años y ámbitos.\n";
}catch(Throwable $e){fwrite(STDERR,"No se creó el administrador. Revise los campos, el esquema y las credenciales de instalación.\n");exit(1);}
