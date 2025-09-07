<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
require_once __DIR__.'/../vendor/autoload.php'; // composer require phpmailer/phpmailer

function send_email($to, $subject, $html) {
  $host = getenv('SMTP_HOST') ?: 'smtp.gmail.com';
  $user = getenv('SMTP_USER') ?: '';
  $pass = getenv('SMTP_PASS') ?: '';
  $port = (int)(getenv('SMTP_PORT') ?: 587);
  $from = getenv('SMTP_FROM') ?: 'no-reply@zerccom.com';
  $fromName = getenv('SMTP_FROM_NAME') ?: 'Sistema ZERCCOM';

  $m = new PHPMailer(true);
  try {
    $m->isSMTP(); $m->Host=$host; $m->SMTPAuth=true;
    $m->Username=$user; $m->Password=$pass;
    $m->SMTPSecure=PHPMailer::ENCRYPTION_STARTTLS; $m->Port=$port;
    $m->setFrom($from,$fromName); $m->addAddress($to);
    $m->isHTML(true); $m->Subject=$subject; $m->Body=$html;
    $m->send(); return true;
  } catch (Exception $e) { error_log("Mailer: ".$m->ErrorInfo); return false; }
}

