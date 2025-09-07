<?php
require_once __DIR__ . '/../config/database.php';

$conn->beginTransaction();
try {
  // Roles
  $roles = [
    ['GERENTE','Gerente'],
    ['ADMIN','Administrador'],
    ['TRABAJADOR','Trabajador']
  ];
  foreach ($roles as [$code,$name]) {
    $st = $conn->prepare("INSERT IGNORE INTO roles(code,name) VALUES(:c,:n)");
    $st->execute([':c'=>$code, ':n'=>$name]);
  }

  // Admin inicial
  $roleId = $conn->query("SELECT id FROM roles WHERE code='ADMIN'")->fetchColumn();
  $exists = $conn->prepare("SELECT COUNT(*) FROM users WHERE email_system='admin@zerccom.com'");
  $exists->execute();
  if (!$exists->fetchColumn()) {
    $hash = password_hash('Admin123!', PASSWORD_DEFAULT);
    $st = $conn->prepare("
      INSERT INTO users
        (first_name,last_name_p,last_name_m,doc_type,doc_number,email_personal,email_system,password_hash,role_id,active)
      VALUES
        ('Admin','Sistema','ZERCCOM','DNI','00000000',NULL,'admin@zerccom.com',:h,:r,1)");
    $st->execute([':h'=>$hash, ':r'=>$roleId]);
  }

  $conn->commit();
  echo "OK: roles y admin creados (admin@zerccom.com / Admin123!)";
} catch(Exception $e){
  $conn->rollBack();
  echo "Error: ".$e->getMessage();
}
