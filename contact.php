<?php
/* ============================================================================
   One Design a Time — demande de visite / contact (email à l'administrateur)
   ============================================================================ */
declare(strict_types=1);
date_default_timezone_set('Europe/Zurich');
require __DIR__ . '/admin/lib.php';
require __DIR__ . '/mailer.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
function out(array $x, int $code = 200): void { http_response_code($code); echo json_encode($x, JSON_UNESCAPED_UNICODE); exit; }

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') out(['ok' => false, 'error' => 'method'], 405);
if (!empty($_POST['website'])) out(['ok' => true]); // honeypot

$nom     = trim((string)($_POST['nom'] ?? ''));
$email   = trim((string)($_POST['email'] ?? ''));
$message = trim((string)($_POST['message'] ?? ''));
$objet   = trim((string)($_POST['objet'] ?? ''));

if ($nom === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $message === '') {
    out(['ok' => false, 'error' => 'invalid', 'message' => 'Merci de remplir votre nom, un email valide et un message.']);
}

$data  = load_data();
$to    = (string)($data['site']['contact_email'] ?: $data['site']['email_admin']);
if (!filter_var($to, FILTER_VALIDATE_EMAIL)) out(['ok' => false, 'error' => 'noadmin', 'message' => 'Contact indisponible pour le moment.']);

$body  = "Demande depuis One Design a Time" . ($objet ? " — objet : $objet" : '') . "\n\n"
       . "Nom : $nom\nEmail : $email\n\nMessage :\n$message\n";
$ok = odat_mail($to, "Demande de visite / contact" . ($objet ? " — $objet" : ''), $body, $email);

if ($ok) out(['ok' => true, 'message' => 'Message envoyé. Nous vous répondons rapidement.']);
out(['ok' => false, 'error' => 'mail', 'message' => 'Envoi impossible pour le moment. Écrivez-nous directement par email.']);
