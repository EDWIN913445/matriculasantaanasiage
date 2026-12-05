<?php
declare(strict_types=1);
// Provision fictitious local accounts only from the CLI migration/test setup.
function seedLocalAccess(PDO $db): void {
    if(getenv('IE22627_ENV')!=='test'||!preg_match('/^ie22627_(test|ui|restore)_/',(string)$db->query('SELECT DATABASE()')->fetchColumn()))throw new RuntimeException('Fixtures permitidos solo en bases de pruebas aisladas.');
    foreach([
        ['test-admin','admin.test','Administración de pruebas','AdminPruebasSantaAna!','administrador'],
        ['test-secretaria','secretaria.test','Secretaría de pruebas','SecretariaPruebaSantaAna!','secretaria'],
        ['test-docente','docente.test','Docente de pruebas','DocentePruebasSantaAna!','docente'],
        ['local-emisor','emisor.demo','Emisor ficticio','EmisorSantaAna!','emisor'],
        ['local-receptor','receptor.demo','Responsable de bandeja','ReceptorSantaAna!','receptor'],
        ['local-consulta','consulta.demo','Consulta ficticia','ConsultaSantaAna!','consulta'],
    ] as [$id,$username,$name,$password,$role]){
        $q=$db->prepare('INSERT IGNORE INTO local_users(id,username,display_name,password_hash,role) VALUES(?,?,?,?,?)');
        $q->execute([$id,$username,$name,password_hash($password,PASSWORD_DEFAULT),$role]);
    }
    $db->exec("INSERT IGNORE INTO user_scopes(user_id,year_id,section_id) SELECT u.id,y.id,s.id FROM local_users u CROSS JOIN school_years y CROSS JOIN sections s WHERE u.role IN ('emisor','receptor')");
    $db->exec("INSERT IGNORE INTO user_scopes(user_id,year_id,section_id) SELECT u.id,y.id,s.id FROM local_users u CROSS JOIN school_years y CROSS JOIN sections s WHERE u.role IN ('secretaria','docente','consulta') AND y.id='y-2026' AND s.id='s-1a'");
}
