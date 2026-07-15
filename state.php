<?php
/* ============================================================================
   One Design a Time — état public live du lot en avant (JSON)
   Interrogé par le front (main.js) pour rafraîchir prix + compte à rebours
   sans exposer les emails des enchérisseurs.
   ============================================================================ */
declare(strict_types=1);
date_default_timezone_set('Europe/Zurich');
require __DIR__ . '/admin/lib.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$data = load_data();
$lot  = current_lot($data);

if (!$lot) { echo json_encode(['lot' => null, 'now' => time()]); exit; }

$es   = effective_status($lot);
$lead = highest_bid($lot);

echo json_encode([
    'now'          => time(),
    'lot' => [
        'id'            => $lot['id'],
        'ref'           => $lot['ref'] ?? '',
        'titre'         => $lot['titre'] ?? '',
        'statut'        => $es,                                  // a_venir | en_cours | clos | termine
        'date_debut'    => to_ts($lot['date_debut'] ?? ''),
        'date_fin'      => to_ts($lot['date_fin'] ?? ''),
        'prix_depart'   => (int)($lot['prix_depart'] ?? 0),
        'prix_direct'   => (int)($lot['prix_achat_direct'] ?? 0),
        'increment'     => (int)($lot['increment'] ?? 50),
        'montant'       => current_amount($lot),
        'min_next'      => min_next_bid($lot),
        'nb_encheres'   => count($lot['encheres'] ?? []),
        'meneur'        => $lead ? mask_name((string)$lead['nom']) : null,
    ],
], JSON_UNESCAPED_UNICODE);
