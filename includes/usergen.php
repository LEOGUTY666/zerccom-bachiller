<?php
// includes/usergen.php
function normalize_str($s) {
  $s = mb_strtolower($s, 'UTF-8');
  $map=['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ä'=>'a','ë'=>'e','ï'=>'i','ö'=>'o','ü'=>'u','ñ'=>'n'];
  $s = strtr($s, $map);
  return preg_replace('/[^a-z0-9]+/u','',$s);
}
function first_token($full) {
  $parts = preg_split('/\s+/u', trim($full));
  return $parts[0] ?? '';
}
function build_base_email_local($firstName,$lastNameP,$lastNameM,$docNumber,$shortFirst=true){
  $fn = normalize_str($firstName);
  $lnp= normalize_str($lastNameP);
  $lnm= normalize_str($lastNameM ?? '');
  $fnPart = $shortFirst ? mb_substr($fn,0,3,'UTF-8') : $fn;
  $lnPart = mb_substr($lnp ?: $lnm, 0, 4, 'UTF-8');
  $last3 = substr(preg_replace('/\D+/','',$docNumber), -3);
  return "{$fnPart}.{$lnPart}{$last3}";
}
function ensure_unique_email(PDO $conn,$local,$domain='zerccom.com'){
  $email = "{$local}@{$domain}";
  $q=$conn->prepare("SELECT 1 FROM users WHERE email_system=:e LIMIT 1");
  for($i=1;;$i++){
    $q->execute([':e'=>$email]);
    if(!$q->fetch()) return $email;
    $email = sprintf("%s%02d@%s",$local,$i,$domain);
  }
}
function generate_username($firstName,$lastNameP,$docNumber){
  $fn=normalize_str($firstName); $ln=normalize_str($lastNameP);
  $last3 = substr(preg_replace('/\D+/','',$docNumber), -3);
  return mb_substr($fn,0,1,'UTF-8').$ln.$last3;
}
function generate_temp_password($length=10){
  $bytes = random_bytes(32);
  $base  = rtrim(strtr(base64_encode($bytes), '+/','-_'),'=');
  $pwd   = preg_replace('/[^A-Za-z0-9\-\_]/','',$base);
  return substr($pwd,0,$length);
}
