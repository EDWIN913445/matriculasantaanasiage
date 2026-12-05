<?php
declare(strict_types=1);
require_once __DIR__.'/session.php';

const ROLE_PERMISSIONS = [
 'administrador'=>['admin','accounts','audit','students.read','students.write','enrollments.read','enrollments.write','attendance.read','attendance.write','attendance.close','payroll.read','payroll.write','inbox.read','schedule.read','payments.read','payments.confirm'],
 'secretaria'=>['students.read','students.write','enrollments.read','enrollments.write','payments.read'],
 'docente'=>['attendance.read','attendance.write','schedule.read'],
 'emisor'=>['payroll.read','payroll.write'],
 'receptor'=>['inbox.read'],
 'consulta'=>['students.read','enrollments.read','attendance.read','schedule.read'],
 // Fase 4: el estudiante solo accede a su portal; la pertenencia se verifica en el servidor.
 'estudiante'=>['portal'],
];
function actorPermissions(PDO $db,array $u): array {
 $p=ROLE_PERMISSIONS[$u['role']]??[];
 // Closing is a separately assignable permission, never implied by teaching.
 if(one($db,"SELECT user_id FROM user_permissions WHERE user_id=? AND permission='attendance.close'",[$u['id']]))$p=[...$p,'attendance.read','attendance.write','attendance.close'];
 // Confirmar pagos también es un permiso asignable por separado (Fase 3).
 if($u['role']==='secretaria'&&one($db,"SELECT user_id FROM user_permissions WHERE user_id=? AND permission='payments.confirm'",[$u['id']]))$p=[...$p,'payments.read','payments.confirm'];
 return array_values(array_unique($p));
}
function requirePermission(PDO $db,string $permission,bool $write=false): array {
 $u=requireRole($db,array_keys(ROLE_PERMISSIONS),$write);
 if(!in_array($permission,actorPermissions($db,$u),true))fail('Su cuenta no tiene permiso para esta acción.',403);
 return $u;
}
function scopeSql(PDO $db,string $year,string $section): string {
 $u=currentActor($db);if(($u['role']??'')==='administrador')return '1=1';
 return 'EXISTS(SELECT 1 FROM user_scopes access_scope WHERE access_scope.user_id='.$db->quote($u['id']??'').' AND access_scope.year_id='.$year.' AND access_scope.section_id='.$section.')';
}
function studentScopeSql(PDO $db,string $student): string {
 if((currentActor($db)['role']??'')==='administrador')return '1=1';
 $uid=$db->quote(currentActor($db)['id']??'');
 return '(EXISTS(SELECT 1 FROM enrollments scoped_enrollment WHERE scoped_enrollment.student_id='.$student.' AND '.scopeSql($db,'scoped_enrollment.year_id','scoped_enrollment.section_id').') OR (NOT EXISTS(SELECT 1 FROM enrollments any_enrollment WHERE any_enrollment.student_id='.$student.') AND EXISTS(SELECT 1 FROM student_owners so WHERE so.student_id='.$student.' AND so.user_id='.$uid.')))';
}
function assertScope(PDO $db,string $year,string $section): void {
 if(!one($db,'SELECT id FROM sections WHERE id=? AND '.scopeSql($db,$db->quote($year),'sections.id'),[$section]))fail('Registro fuera de su ámbito autorizado.',403);
}
function assertStudentScope(PDO $db,string $id): void {
 if((currentActor($db)['role']??'')==='administrador')return;
 if(!one($db,'SELECT id FROM students WHERE id=? AND '.studentScopeSql($db,'students.id'),[$id]))fail('Estudiante fuera de su ámbito autorizado.',403);
}
function enrollmentSectionAtSql(string $alias,string $date): string {
 return "COALESCE((SELECT sc.new_section_id FROM section_changes sc WHERE sc.enrollment_id={$alias}.id AND sc.date<={$date} ORDER BY sc.date DESC,sc.id DESC LIMIT 1),(SELECT first_sc.previous_section_id FROM section_changes first_sc WHERE first_sc.enrollment_id={$alias}.id ORDER BY first_sc.date,first_sc.id LIMIT 1),{$alias}.section_id)";
}
function auditEvent(PDO $db,string $action,string $target='',?string $actor=null): void {
 run($db,'INSERT INTO security_audit(actor_id,action,target_id) VALUES(?,?,?)',[$actor??(currentActor($db)['id']??null),$action,substr($target,0,80)]);
}
function safeUser(PDO $db,array $u): array {
 unset($u['password_hash']);$u['permissions']=actorPermissions($db,$u);
 $u['scopes']=rows($db,'SELECT year_id,section_id FROM user_scopes WHERE user_id=?',[$u['id']]);
 if($u['role']==='estudiante')$u['student_id']=one($db,'SELECT student_id FROM student_accounts WHERE user_id=?',[$u['id']])['student_id']??null;
 return $u;
}
function saveAccount(PDO $db,array $v,string $id=''): array {
 $actor=requirePermission($db,'accounts',true);
 return transaction($db,function()use($db,$v,$id,$actor){
  // Serialize account administration and protect the last active administrator.
  rows($db,'SELECT id FROM local_users ORDER BY id FOR UPDATE');
  $old=$id?one($db,'SELECT * FROM local_users WHERE id=?',[$id]):[];
  if($id&&!$old)fail('Cuenta no encontrada.',404);
  if($old&&required($v,'username',80)!==$old['username'])fail('El identificador de una cuenta existente se conserva.');
  if(!in_array($v['active']??null,[true,false,0,1,'0','1'],true))fail('Seleccione el estado de la cuenta.');
  $role=choice(required($v,'role'),array_keys(ROLE_PERMISSIONS));$active=!empty($v['active'])?1:0;
  if($old&&$old['role']==='administrador'&&($role!=='administrador'||!$active)&&!one($db,"SELECT id FROM local_users WHERE role='administrador' AND active=1 AND id<>?",[$id]))fail('Debe conservar un administrador activo.',409);
  if($old&&$id===$actor['id']&&($role!=='administrador'||!$active))fail('Use otro administrador para cambiar su propio acceso.',409);
  $password=optional($v,'password',200);if(!$old||$password!=='')validatePassword($password);
  $hash=$password!==''?password_hash($password,PASSWORD_DEFAULT):$old['password_hash'];
  $id=$id?:uid('user');
  if(one($db,'SELECT id FROM local_users WHERE username=? AND id<>?',[required($v,'username',80),$id]))fail('El usuario ya existe.',409);
  run($db,'INSERT INTO local_users(id,username,display_name,password_hash,role,active) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE display_name=VALUES(display_name),password_hash=VALUES(password_hash),role=VALUES(role),active=VALUES(active),auth_version=auth_version+1',[$id,required($v,'username',80),required($v,'display_name',100),$hash,$role,$active]);
  // A username collision must not update a different account through the unique key.
  if(!one($db,'SELECT id FROM local_users WHERE id=?',[$id]))fail('El usuario ya existe.',409);
  run($db,'DELETE FROM user_scopes WHERE user_id=?',[$id]);
  // Fase 4: una cuenta de estudiante por estudiante, sin ámbitos de personal.
  run($db,'DELETE FROM student_accounts WHERE user_id=?',[$id]);
  if($role==='estudiante'){
   $studentId=required($v,'student_id',64);if(!one($db,'SELECT id FROM students WHERE id=?',[$studentId]))fail('Estudiante no encontrado.',404);
   if(one($db,'SELECT user_id FROM student_accounts WHERE student_id=? AND user_id<>?',[$studentId,$id]))fail('El estudiante ya tiene una cuenta.',409);
   run($db,'INSERT INTO student_accounts(user_id,student_id) VALUES(?,?)',[$id,$studentId]);$v['scopes']=[];
  }
  $scopes=$v['scopes']??[];if(!is_array($scopes)||count($scopes)>500)fail('Ámbitos no válidos.');
  foreach($scopes as $s)run($db,'INSERT INTO user_scopes(user_id,year_id,section_id) VALUES(?,?,?)',[$id,required($s,'year_id',64),required($s,'section_id',64)]);
  run($db,'DELETE FROM user_permissions WHERE user_id=?',[$id]);
  if(!empty($v['close_attendance'])&&in_array($role,['docente','secretaria'],true))run($db,"INSERT INTO user_permissions(user_id,permission) VALUES(?,'attendance.close')",[$id]);
  if(!empty($v['confirm_payments'])&&$role==='secretaria')run($db,"INSERT INTO user_permissions(user_id,permission) VALUES(?,'payments.confirm')",[$id]);
  auditEvent($db,$old?'account.updated':'account.created',$id,$actor['id']);
  return safeUser($db,one($db,'SELECT id,username,display_name,role,active,auth_version FROM local_users WHERE id=?',[$id]));
 });
}
function authorizeSchoolRequest(PDO $db,string $resource,string $method,string $id,array $q): void {
 $write=$method!=='GET';
 $permissions=[
 'students'=>$write?'students.write':'students.read','enrollments'=>$write?'enrollments.write':'enrollments.read',
 'continuity'=>'enrollments.write','transfers'=>'enrollments.write','section-changes'=>'enrollments.write','institutions'=>'enrollments.write','capacity'=>'enrollments.write',
 'attendance'=>$write?'attendance.write':'attendance.read','attendance-summary'=>'attendance.read','attendance-close'=>'attendance.close',
 'payrolls'=>$write?'payroll.write':'payroll.read','payroll-send'=>'payroll.write','payroll-inbox'=>'inbox.read',
 'schedule'=>'schedule.read','schedule-catalogs'=>'schedule.read','catalogs'=>'session','summary'=>'session',
 'rooms'=>'admin','shifts'=>'admin','section-catalogs'=>'admin','special-dates'=>'admin','academic-status'=>'admin','non-teaching-days'=>'admin',
 'year-plan'=>$write?'admin':'schedule.read','vacancies'=>'admin','accounts'=>'accounts','audit'=>'audit',
 // Fases 3 a 6.
 'payments'=>$write?'enrollments.write':'payments.read','payment-confirm'=>'payments.confirm','payment-settings'=>$write?'admin':'payments.read',
 'enrollment-online'=>'enrollments.write','enrollment-shift'=>'enrollments.write','course-registrations'=>'enrollments.write','schedule-links'=>'admin',
 ];
 // Portal del estudiante: sin ámbitos de personal; la matrícula se resuelve desde su cuenta.
 if(in_array($resource,['portal','portal-payment','portal-shift','portal-courses'],true)){requirePermission($db,'portal',$write);return;}
 if(!isset($permissions[$resource]))fail('Recurso no encontrado.',404);
 $p=$permissions[$resource];
 if($resource==='schedule'&&$write)$p='admin';
 if($p==='session')requireRole($db,array_keys(ROLE_PERMISSIONS),$write);else requirePermission($db,$p,$write);
 if((currentActor($db)['role']??'')!=='administrador')foreach(['year','year_id','source','target'] as $key)if(!empty($q[$key])&&!one($db,'SELECT user_id FROM user_scopes WHERE user_id=? AND year_id=?',[currentActor($db)['id'],$q[$key]]))fail('Año fuera de su ámbito autorizado.',403);
 if($resource==='year-plan'&&!$write&&(currentActor($db)['role']??'')!=='administrador'&&!one($db,'SELECT user_id FROM user_scopes WHERE user_id=? AND year_id=?',[currentActor($db)['id'],$q['year_id']??'']))fail('Año fuera de su ámbito.',403);
 $scopeYear=(string)($q['year_id']??$q['year']??'');
 if($resource==='section-changes'&&$write){
  $origin=one($db,'SELECT year_id,section_id FROM enrollments WHERE id=?',[required($q,'enrollment_id',64)]);
  if(!$origin)fail('Matrícula no encontrada.',404);
  $scopeYear=$origin['year_id'];assertScope($db,$scopeYear,$origin['section_id']);
 }
 foreach(['section_id','section'] as $key)if(!empty($q[$key]))assertScope($db,$scopeYear,(string)$q[$key]);
 if($resource==='students'&&$id)assertStudentScope($db,$id);
 if(!empty($q['student_id']))assertStudentScope($db,required($q,'student_id',64));
 foreach($q['student_ids']??[] as $sid)assertStudentScope($db,(string)$sid);
 if($resource==='students'&&$write&&$id&&(currentActor($db)['role']??'')!=='administrador'){
  // Global identity/state edits can affect every enrollment; deny shared out-of-scope records.
  if(one($db,'SELECT id FROM enrollments e WHERE student_id=? AND NOT '.scopeSql($db,'e.year_id','e.section_id'),[$id]))fail('Esta ficha compartida requiere intervención de Administración.',403);
 }
 if(!empty($q['enrollment_id'])){
  $e=one($db,'SELECT * FROM enrollments WHERE id=?',[required($q,'enrollment_id',64)]);
  if(!$e)fail('Matrícula no encontrada.',404);assertScope($db,$e['year_id'],$e['section_id']);
 }
 if(in_array($resource,['payrolls','payroll-inbox','payroll-send'],true)&&($id||!empty($q['payroll_id']))){
  $r=one($db,'SELECT * FROM payrolls WHERE id=?',[$id?:$q['payroll_id']]);if(!$r)fail('Nómina no encontrada.',404);assertScope($db,$r['year_id'],$r['section_id']);
 }
 if($resource==='transfers'&&$id){$t=one($db,'SELECT student_id,enrollment_id FROM transfers WHERE id=?',[$id]);if(!$t)fail('Traslado no encontrado.',404);assertStudentScope($db,$t['student_id']);if($t['enrollment_id']){$e=one($db,'SELECT year_id,section_id FROM enrollments WHERE id=?',[$t['enrollment_id']]);assertScope($db,$e['year_id'],$e['section_id']);}}
}
function assertSchoolYearWritable(PDO $db,string $method,string $resource,string $id,array $v): void {
 if(!in_array($method,['POST','PUT','PATCH','DELETE'],true))return;
 $yearIds=[];
 foreach([$v['year_id']??null,$v['year']??null,$_GET['year_id']??null,$_GET['year']??null] as $yearId)
  if(is_string($yearId)&&$yearId!=='')$yearIds[]=$yearId;
 $recordId=$id?:((string)($v['payroll_id']??''));
 if($recordId!==''&&in_array($resource,['payrolls','payroll-send','schedule'],true)){
  $table=$resource==='schedule'?'schedule_blocks':'payrolls';
  $record=one($db,"SELECT year_id FROM {$table} WHERE id=?",[$recordId]);
  if(!empty($record['year_id']))$yearIds[]=(string)$record['year_id'];
 }elseif($resource==='section-changes'&&!empty($v['enrollment_id'])){
  $record=one($db,'SELECT year_id FROM enrollments WHERE id=?',[$v['enrollment_id']]);
  if(!empty($record['year_id']))$yearIds[]=(string)$record['year_id'];
 }
 foreach(array_unique($yearIds) as $yearId)
  if(one($db,"SELECT id FROM school_years WHERE id=? AND status_name='Cerrado'",[$yearId]))
   fail('El año escolar seleccionado está cerrado y es de solo lectura',403);
}
function restrictedData(PDO $db,array $data): array {
 if((currentActor($db)['role']??'')==='administrador')return $data;
 $scope=rows($db,'SELECT year_id,section_id FROM user_scopes WHERE user_id=?',[currentActor($db)['id']]);
 $sections=array_column($scope,'section_id');$years=array_column($scope,'year_id');
 $data['schoolYears']=array_values(array_filter($data['schoolYears'],fn($y)=>in_array($y['id'],$years,true)));
 $data['grades']=array_values(array_filter(array_map(function($g)use($sections){$g['sections']=array_values(array_filter($g['sections'],fn($s)=>in_array($s['id'],$sections,true)));foreach($g['sections'] as &$s){$s['leader']='';}return $g;},$data['grades']),fn($g)=>count($g['sections'])>0));
 $data['staff']=[];$data['assignments']=[];$data['vacancies']=[];
 return $data;
}
function schoolCatalogs(PDO $db): array {
 $all=(currentActor($db)['role']??'')==='administrador';
 $sections=rows($db,"SELECT s.id,s.grade_id,s.section_name,s.capacity,COALESCE(ss.status_name,'Activo') status_name FROM sections s LEFT JOIN section_settings ss ON ss.section_id=s.id WHERE ".($all?'1=1':'EXISTS(SELECT 1 FROM user_scopes us WHERE us.user_id='.$db->quote(currentActor($db)['id']).' AND us.section_id=s.id)').' ORDER BY s.sort_order,s.section_name');
 $ids=array_column($sections,'grade_id');
 $grades=rows($db,"SELECT g.id,g.grade_name,COALESCE(gs.status_name,'Activo') status_name FROM grades g LEFT JOIN grade_settings gs ON gs.grade_id=g.id ORDER BY g.sort_order");
 $years=rows($db,'SELECT id,year_number,start_date,end_date,status_name FROM school_years ORDER BY year_number DESC');
 if(!$all){$scope=rows($db,'SELECT year_id FROM user_scopes WHERE user_id=?',[currentActor($db)['id']]);$years=array_values(array_filter($years,fn($y)=>in_array($y['id'],array_column($scope,'year_id'),true)));$grades=array_values(array_filter($grades,fn($g)=>in_array($g['id'],$ids,true)));}
 return ['years'=>$years,'grades'=>$grades,'sections'=>$sections,'phases'=>rows($db,'SELECT id,description,status_name FROM phases'),'departments'=>array_column(rows($db,'SELECT DISTINCT department FROM external_institutions ORDER BY department'),'department')];
}
function scheduleCatalogs(PDO $db): array {
 $admin=(currentActor($db)['role']??'')==='administrador';
 $w=$admin?'1=1':'EXISTS(SELECT 1 FROM schedule_blocks b WHERE b.staff_id=staff.id AND '.scopeSql($db,'b.year_id','b.section_id').')';
 $c=schoolCatalogs($db);$ids=array_column($c['sections'],'id');
 $areas=rows($db,'SELECT section_id,course_name area_name FROM courses UNION SELECT s.id,aa.area_name FROM assignments a JOIN assignment_areas aa ON aa.assignment_id=a.id JOIN sections s ON s.grade_name=a.grade_name AND s.section_name=a.section_name');
 if(!$admin)$areas=array_values(array_filter($areas,fn($a)=>in_array($a['section_id'],$ids,true)));
 $courses=rows($db,'SELECT id,section_id,course_name,code,hours,status FROM courses ORDER BY section_id,sort_order,course_name');
 if(!$admin)$courses=array_values(array_filter($courses,fn($x)=>in_array($x['section_id'],$ids,true)));
 return ['staff'=>rows($db,"SELECT id,CONCAT(last_name,' ',first_name) name,status_name FROM staff WHERE role_name='Docente' AND ".$w),'areas'=>$areas,'courses'=>$courses];
}
