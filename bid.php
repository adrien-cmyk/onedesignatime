<?php
/* ============================================================================
   One Design a Time — dépôt d'une enchère ou achat direct
   Endpoint public appelé par le formulaire d'enchère (fetch POST → JSON).
   ============================================================================ */
declare(strict_types=1);
date_default_timezone_set('Europe/Zurich');
require __DIR__ . '/admin/lib.php';
require __DIR__ . '/mailer.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

function out(array $x, int $code = 200): void { http_response_code($code); echo json_encode($x, JSON_UNESCAPED_UNICODE); exit; }

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') out(['ok' => false, 'error' => 'method'], 405);
if (!empty($_POST['website'])) out(['ok' => true, 'message' => 'Merci.']); // honeypot

$lotId  = trim((string)($_POST['lot'] ?? ''));
$nom    = trim((string)($_POST['nom'] ?? ''));
$email  = trim((string)($_POST['email'] ?? ''));
$tel    = trim((string)($_POST['tel'] ?? ''));
$achat  = !empty($_POST['achat_direct']);
$montIn = (int)preg_replace('/[^0-9]/', '', (string)($_POST['montant'] ?? '0'));

if ($nom === '' || mb_strlen($nom) < 2)                 out(['ok' => false, 'error' => 'nom',   'message' => 'Merci d’indiquer votre nom.']);
if (!filter_var($email, FILTER_VALIDATE_EMAIL))          out(['ok' => false, 'error' => 'email', 'message' => 'Adresse email invalide.']);

/* Section critique : lecture + validation + écriture sous verrou. */
$result = with_lock(function () use ($lotId, $nom, $email, $tel, $achat, $montIn) {
    $data = load_data();
    $idx  = lot_index($data, $lotId);
    if ($idx < 0) return ['ok' => false, 'error' => 'lot', 'message' => 'Objet introuvable.'];

    $lot = $data['lots'][$idx];
    if (effective_status($lot) !== 'en_cours') {
        return ['ok' => false, 'error' => 'closed', 'message' => 'Les enchères ne sont pas ouvertes pour cet objet.'];
    }

    $lead = highest_bid($lot);
    // On ne peut pas surenchérir sur soi-même quand on mène déjà.
    if ($lead && strcasecmp((string)$lead['email'], $email) === 0 && !$achat) {
        return ['ok' => false, 'error' => 'self', 'message' => 'Vous êtes déjà le meilleur enchérisseur.'];
    }

    if ($achat) {
        $montant = (int)($lot['prix_achat_direct'] ?? 0);
        if ($montant <= 0) return ['ok' => false, 'error' => 'nodirect', 'message' => 'L’achat direct n’est pas disponible.'];
        $type = 'direct';
    } else {
        $min = min_next_bid($lot);
        if ($montIn < $min) {
            return ['ok' => false, 'error' => 'low', 'message' => 'Enchère trop basse. Minimum : ' . chf($min) . '.',
                    'min' => $min];
        }
        // achat direct atteint via enchère → bascule en achat direct
        $direct = (int)($lot['prix_achat_direct'] ?? 0);
        $montant = $montIn;
        $type = ($direct > 0 && $montIn >= $direct) ? 'direct' : 'enchere';
    }

    // Enchérisseurs précédents à prévenir (emails distincts, hors nouveau).
    $prev = [];
    foreach (($lot['encheres'] ?? []) as $b) {
        $e = strtolower(trim((string)$b['email']));
        if ($e && strcasecmp($e, $email) !== 0) $prev[$e] = ['nom' => $b['nom'], 'email' => $b['email']];
    }

    $bid = [
        'nom'     => $nom,
        'email'   => $email,
        'tel'     => $tel,
        'montant' => $montant,
        'type'    => $type,
        'date'    => date('c'),
        'token'   => bin2hex(random_bytes(8)),
    ];
    $lot['encheres'][] = $bid;

    if ($type === 'direct') {
        $lot['statut'] = 'termine';
        $lot['vendu']  = ['montant' => $montant, 'type' => 'direct', 'nom' => $nom, 'date' => date('c')];
    }

    $data['lots'][$idx] = $lot;
    if (!save_data($data)) return ['ok' => false, 'error' => 'save', 'message' => 'Erreur d’enregistrement, réessayez.'];

    return [
        'ok' => true, 'type' => $type, 'montant' => $montant,
        'lot' => ['id' => $lot['id'], 'titre' => $lot['titre'], 'ref' => $lot['ref'] ?? ''],
        'site' => $data['site'],
        'prev' => array_values($prev),
        'min_next' => min_next_bid($lot),
        'message' => $type === 'direct'
            ? 'Achat direct confirmé. Nous vous contactons pour la suite.'
            : 'Votre enchère de ' . chf($montant) . ' est enregistrée.',
    ];
});

if (empty($result['ok'])) out($result, 200);

/* ------------------------------------------------------- NOTIFICATIONS ---- */
$site     = $result['site'];
$titreLot = $result['lot']['titre'];
$ref      = $result['lot']['ref'];
$montant  = (int)$result['montant'];
$isDirect = ($result['type'] === 'direct');
$adminTo  = (string)($site['email_admin'] ?: $site['contact_email']);
$sujetLot = $titreLot . ($ref ? " ($ref)" : '');

/* 1) Confirmation à l'enchérisseur */
if ($isDirect) {
    $bodyBuyer = "Bonjour $nom,\n\nVotre achat direct de l’objet « $titreLot » est confirmé au prix de "
        . chf($montant) . ".\n\nNous vous contactons très vite pour organiser la remise ou la livraison (colis 10 kg) et le paiement.\n\n"
        . ($site['visite'] ? $site['visite'] . "\n\n" : '')
        . "Merci et à bientôt,\nOne Design a Time";
} else {
    $bodyBuyer = "Bonjour $nom,\n\nVotre enchère de " . chf($montant) . " sur l’objet « $titreLot » est bien enregistrée. "
        . "Vous êtes actuellement en tête.\n\nNous vous préviendrons par email si une enchère passe au-dessus de la vôtre. "
        . "Vous pourrez alors renchérir.\n\nMerci,\nOne Design a Time";
}
odat_mail($email, ($isDirect ? "Achat confirmé — " : "Enchère enregistrée — ") . $sujetLot, $bodyBuyer);

/* 2) Alerte aux enchérisseurs précédents */
foreach ($result['prev'] as $p) {
    if ($isDirect) {
        $body = "Bonjour {$p['nom']},\n\nL’objet « $titreLot » vient d’être acquis en achat direct. L’enchère est close.\n\n"
            . "Merci de votre intérêt — un nouvel objet sera bientôt présenté sur One Design a Time.\n\nÀ bientôt,\nOne Design a Time";
        $sujet = "Enchère close — $sujetLot";
    } else {
        $body = "Bonjour {$p['nom']},\n\nUne nouvelle enchère de " . chf($montant) . " a été déposée sur l’objet « $titreLot ». "
            . "Vous n’êtes plus le meilleur enchérisseur.\n\nPour repasser en tête, rendez-vous sur le site :\n"
            . site_url() . "\n\nProchaine enchère minimum : " . chf((int)$result['min_next']) . ".\n\nOne Design a Time";
        $sujet = "Vous avez été surenchéri — $sujetLot";
    }
    odat_mail((string)$p['email'], $sujet, $body);
}

/* 3) Notification à l'administrateur */
if (filter_var($adminTo, FILTER_VALIDATE_EMAIL)) {
    $body = ($isDirect ? "ACHAT DIRECT" : "Nouvelle enchère") . " sur « $titreLot » ($ref)\n\n"
        . "Montant : " . chf($montant) . "\nNom : $nom\nEmail : $email\n" . ($tel ? "Tél : $tel\n" : '')
        . "Date : " . date('d.m.Y H:i') . "\n\n" . site_url() . "/admin/";
    odat_mail($adminTo, ($isDirect ? "★ Achat direct — " : "Nouvelle enchère — ") . $sujetLot, $body, $email);
}

out(['ok' => true, 'type' => $result['type'], 'montant' => $montant, 'min_next' => $result['min_next'], 'message' => $result['message']]);

function site_url(): string {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = (string)($_SERVER['HTTP_HOST'] ?? 'onedesignatime.ch');
    return $scheme . '://' . $host;
}
