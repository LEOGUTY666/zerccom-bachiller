<?php
// Entra directo al login (o al dashboard si ya hay sesión)
if (isset($_COOKIE[session_name()])) {
    header('Location: /modules/dashboard.php');
} else {
    header('Location: /modules/login.php');
}
exit;
