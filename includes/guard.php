<?php
require_once __DIR__.'/auth.php';

function guard(array $roles=[]): void {
  if (!isLoggedIn()) { header('Location: /modules/login.php'); exit; }
  if ($roles && !in_array(currentUser()['role'],$roles)) {
    http_response_code(403); die('Acceso denegado');
  }
}
