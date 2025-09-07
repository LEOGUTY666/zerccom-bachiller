<?php
if (session_status()===PHP_SESSION_NONE) session_start();

function isLoggedIn(): bool { return isset($_SESSION['u']); }
function currentUser() { return $_SESSION['u'] ?? null; }

function loginUser(array $u): void {
  session_regenerate_id(true);
  $_SESSION['u'] = [
    'id'    => $u['id'],
    'name'  => $u['first_name'].' '.$u['last_name_p'],
    'email' => $u['email_system'],
    'role'  => $u['code'], // GERENTE | ADMIN | TRABAJADOR
  ];
}

function logoutUser(): void {
  $_SESSION = [];
  if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(),'',time()-42000,$p['path'],$p['domain'],$p['secure'],$p['httponly']);
  }
  session_destroy();
  header('Location: /modules/login.php'); exit;
}
