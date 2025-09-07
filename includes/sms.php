<?php
// composer require twilio/sdk
require_once __DIR__.'/../vendor/autoload.php';
use Twilio\Rest\Client;

function send_sms($toE164, $message) {
  $sid=getenv('TWILIO_ACCOUNT_SID'); $tok=getenv('TWILIO_AUTH_TOKEN'); $from=getenv('TWILIO_FROM');
  if (!$sid || !$tok || !$from) { error_log('SMS OFF: faltan TWILIO_*'); return false; }
  try { (new Client($sid,$tok))->messages->create($toE164,['from'=>$from,'body'=>$message]); return true; }
  catch(Throwable $e){ error_log('SMS error: '.$e->getMessage()); return false; }
}
