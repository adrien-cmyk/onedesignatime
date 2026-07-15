<?php
/* ============================================================================
   One Design a Time — bibliothèque commune
   (auth admin, données JSON, logique d'enchères, uploads photos, emails)
   ----------------------------------------------------------------------------
   Aucune base de données : tout vit dans data/content.json (source de vérité).
   Inspiré de l'architecture du site Daniel Yule (PHP + FTP, sans BDD).
   ============================================================================ */
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

const ROOT      = __DIR__ . '/..';
const DATA_DIR  = ROOT . '/data';
const DATA_FILE = DATA_DIR . '/content.json';
const LOTS_DIR  = ROOT . '/assets/lots';

/* ------------------------------------------------------------- CONFIG ----- */
function cfg(): array {
    static $c = null;
    if ($c === null) {
        $c = is_file(__DIR__ . '/config.php') ? (include __DIR__ . '/config.php') : [];
        if (!is_array($c)) $c = [];
    }
    return $c;
}

define('EDIT_PASSWORD', (string)(cfg()['edit_password'] ?? 'odat2026'));

/* ---------------------------------------------------------------- AUTH ---- */
function auth_check(string $pw): bool { return hash_equals(EDIT_PASSWORD, $pw); }
function is_logged_in(): bool { return !empty($_SESSION['odat_admin']); }
function login(): void  { $_SESSION['odat_admin'] = true; session_regenerate_id(true); }
function logout(): void { $_SESSION = []; session_destroy(); }
function require_login(): void { if (!is_logged_in()) { header('Location: index.php'); exit; } }

/* CSRF */
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}
function csrf_ok(): bool {
    return isset($_POST['csrf'], $_SESSION['csrf'])
        && hash_equals($_SESSION['csrf'], (string)$_POST['csrf']);
}

/* --------------------------------------------------------------- DATA ----- */
function default_data(): array {
    return [
        'site' => [
            'titre'         => 'One Design a Time',
            'baseline'      => 'Une œuvre d’art à la fois',
            'intro'         => '',
            'email_admin'   => '',
            'contact_email' => '',
            'contact_tel'   => '',
            'livraison'     => '',
            'visite'        => '',
            'adresse'       => '',
        ],
        'lots' => [],
    ];
}

function load_data(): array {
    if (!is_file(DATA_FILE)) return default_data();
    $d = json_decode((string)file_get_contents(DATA_FILE), true);
    if (!is_array($d)) return default_data();
    $d['site'] = array_merge(default_data()['site'], $d['site'] ?? []);
    $d['lots'] = array_values($d['lots'] ?? []);
    return $d;
}

/* Écriture atomique, avec verrou. */
function save_data(array $data): bool {
    if (!is_dir(DATA_DIR)) mkdir(DATA_DIR, 0775, true);
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) return false;
    $tmp = DATA_FILE . '.tmp';
    if (file_put_contents($tmp, $json, LOCK_EX) === false) return false;
    return rename($tmp, DATA_FILE);
}

/* Exécute un callback en section critique (lock partagé sur un fichier verrou)
   pour éviter que deux enchères simultanées ne s'écrasent. */
function with_lock(callable $fn) {
    if (!is_dir(DATA_DIR)) @mkdir(DATA_DIR, 0775, true);
    $lock = fopen(DATA_DIR . '/.lock', 'c');
    if ($lock) { flock($lock, LOCK_EX); }
    try { return $fn(); }
    finally { if ($lock) { flock($lock, LOCK_UN); fclose($lock); } }
}

/* --------------------------------------------------- LOTS & ENCHÈRES ------ */
function find_lot(array $data, string $id): ?array {
    foreach ($data['lots'] as $l) if (($l['id'] ?? '') === $id) return $l;
    return null;
}
function lot_index(array $data, string $id): int {
    foreach ($data['lots'] as $i => $l) if (($l['id'] ?? '') === $id) return $i;
    return -1;
}

/* Prochain identifiant à 3 chiffres. */
function next_lot_id(array $data): string {
    $max = 0;
    foreach ($data['lots'] as $l) { $n = (int)($l['id'] ?? 0); if ($n > $max) $max = $n; }
    return str_pad((string)($max + 1), 3, '0', STR_PAD_LEFT);
}

/* Enchère la plus haute (tableau complet). */
function highest_bid(array $lot): ?array {
    $best = null;
    foreach (($lot['encheres'] ?? []) as $b) {
        if ($best === null || (float)$b['montant'] > (float)$best['montant']) $best = $b;
    }
    return $best;
}

/* Montant courant : plus haute enchère, sinon prix de départ. */
function current_amount(array $lot): int {
    $h = highest_bid($lot);
    return $h ? (int)$h['montant'] : (int)($lot['prix_depart'] ?? 0);
}

/* Montant minimum pour une nouvelle enchère. */
function min_next_bid(array $lot): int {
    $h = highest_bid($lot);
    $inc = max(1, (int)($lot['increment'] ?? 50));
    return $h ? (int)$h['montant'] + $inc : (int)($lot['prix_depart'] ?? 0);
}

/* Statut effectif, calculé (tient compte des dates). */
function effective_status(array $lot, ?int $now = null): string {
    $now = $now ?? time();
    $st  = $lot['statut'] ?? 'brouillon';
    if ($st === 'brouillon') return 'brouillon';
    if ($st === 'termine' || !empty($lot['vendu'])) return 'termine';
    $deb = to_ts($lot['date_debut'] ?? '');
    $fin = to_ts($lot['date_fin'] ?? '');
    if ($deb && $now < $deb) return 'a_venir';
    if ($fin && $now > $fin) return 'clos';       // dates dépassées, à archiver
    return 'en_cours';
}

/* Le lot mis en avant sur l'accueil (en ligne : à venir, en cours ou clos). */
function current_lot(array $data): ?array {
    $cands = [];
    foreach ($data['lots'] as $l) {
        $es = effective_status($l);
        if (in_array($es, ['a_venir', 'en_cours', 'clos'], true)) $cands[] = $l;
    }
    if (!$cands) return null;
    // priorité : en cours > clos > à venir ; puis date de début la plus récente
    usort($cands, function ($a, $b) {
        $rank = ['en_cours' => 0, 'clos' => 1, 'a_venir' => 2];
        $ra = $rank[effective_status($a)] ?? 3;
        $rb = $rank[effective_status($b)] ?? 3;
        if ($ra !== $rb) return $ra <=> $rb;
        return strcmp((string)($b['date_debut'] ?? ''), (string)($a['date_debut'] ?? ''));
    });
    return $cands[0];
}

/* Historique : lots vendus / terminés. */
function sold_lots(array $data): array {
    $out = [];
    foreach ($data['lots'] as $l) if (effective_status($l) === 'termine') $out[] = $l;
    usort($out, fn($a, $b) => strcmp((string)($b['vendu']['date'] ?? ''), (string)($a['vendu']['date'] ?? '')));
    return $out;
}

/* Masque un nom pour l'affichage public : « Marie Dupont » -> « Marie D. ». */
function mask_name(string $name): string {
    $name = trim($name);
    if ($name === '') return 'Anonyme';
    $parts = preg_split('/\s+/', $name);
    $first = $parts[0];
    $last  = count($parts) > 1 ? ' ' . mb_strtoupper(mb_substr(end($parts), 0, 1)) . '.' : '';
    return $first . $last;
}

/* ----------------------------------------------------- TEMPS / DATES ------ */
/* Les dates viennent d'un <input type="datetime-local"> : "YYYY-MM-DDTHH:MM",
   interprétées dans le fuseau du site (Europe/Zurich). */
function to_ts(string $s): int {
    $s = trim($s);
    if ($s === '') return 0;
    try { $dt = new DateTime($s, new DateTimeZone(date_default_timezone_get())); return $dt->getTimestamp(); }
    catch (Throwable $e) { return 0; }
}
function fmt_date(string $s): string {
    $ts = to_ts($s);
    if (!$ts) return '';
    $mois = ['', 'janvier','février','mars','avril','mai','juin','juillet','août','septembre','octobre','novembre','décembre'];
    return (int)date('j', $ts) . ' ' . $mois[(int)date('n', $ts)] . ' ' . date('Y', $ts) . ' à ' . date('H\hi', $ts);
}

/* ------------------------------------------------------------- HELPERS ---- */
function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function chf(int $n): string { return "CHF " . number_format($n, 0, '.', "'") . ".–"; }

/* Nettoie un fragment HTML éditable (conte) : liste blanche de balises. */
function sanitize_fragment(string $html): string {
    $html = preg_replace('#<(script|style|iframe|object|embed)[^>]*>.*?</\1>#is', '', $html);
    $html = strip_tags($html, '<br><strong><b><em><i><p><span>');
    $html = preg_replace('#\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $html);
    return trim($html);
}

/* Conte : convertit un texte (paragraphes séparés par lignes vides) en HTML. */
function conte_to_html(string $txt): string {
    $blocks = preg_split('/\n\s*\n/', trim($txt));
    $out = [];
    foreach ($blocks as $b) {
        $b = trim($b);
        if ($b === '') continue;
        $b = sanitize_fragment(nl2br($b, false));
        $out[] = '<p>' . $b . '</p>';
    }
    return implode("\n", $out);
}

/* -------------------------------------------------------------- UPLOAD ---- */
const ALLOWED_IMG = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

function slugify(string $s): string {
    $s = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: $s;
    $s = strtolower($s);
    $s = preg_replace('/[^a-z0-9]+/', '-', $s);
    return trim((string)$s, '-') ?: 'photo';
}

/* Enregistre une photo uploadée dans assets/lots/<id>/ ; renvoie le chemin
   relatif au site (assets/lots/…) ou null. */
function handle_photo_upload(array $file, string $lotId): ?string {
    if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) return null;
    if ($file['size'] > 12 * 1024 * 1024) return null; // 12 Mo max
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = $finfo->file($file['tmp_name']);
    if (!isset(ALLOWED_IMG[$mime])) return null;
    $ext = ALLOWED_IMG[$mime];

    $dir = LOTS_DIR . '/' . preg_replace('/[^0-9A-Za-z_-]/', '', $lotId);
    if (!is_dir($dir)) mkdir($dir, 0775, true);

    // nom unique : lot-<id>-<compteur>.<ext>
    $i = 1;
    do {
        $name   = 'lot-' . $lotId . '-' . str_pad((string)$i, 2, '0', STR_PAD_LEFT) . '.' . $ext;
        $target = $dir . '/' . $name;
        $i++;
    } while (is_file($target) && $i < 999);

    if (!move_uploaded_file($file['tmp_name'], $target)) return null;

    // ré-échantillonnage web (max 1600 px) si GD est présent
    downscale_image($target, 1600, 85);

    return 'assets/lots/' . basename($dir) . '/' . $name;
}

/* Réduit une image en place (max côté long), via GD si disponible. */
function downscale_image(string $path, int $max = 1600, int $quality = 85): void {
    if (!function_exists('imagecreatefromjpeg')) return;
    $info = @getimagesize($path);
    if (!$info) return;
    [$w, $h] = $info;
    if ($w <= $max && $h <= $max) return;
    $ratio = min($max / $w, $max / $h);
    $nw = (int)round($w * $ratio); $nh = (int)round($h * $ratio);
    switch ($info[2]) {
        case IMAGETYPE_JPEG: $src = @imagecreatefromjpeg($path); break;
        case IMAGETYPE_PNG:  $src = @imagecreatefrompng($path);  break;
        case IMAGETYPE_WEBP: $src = @imagecreatefromwebp($path); break;
        default: return;
    }
    if (!$src) return;
    $dst = imagecreatetruecolor($nw, $nh);
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
    switch ($info[2]) {
        case IMAGETYPE_PNG:  imagejpeg($dst, $path, $quality); break; // aplatit en jpg qualité
        case IMAGETYPE_WEBP: imagewebp($dst, $path, $quality); break;
        default:             imagejpeg($dst, $path, $quality);
    }
    imagedestroy($src); imagedestroy($dst);
}

/* Supprime physiquement une photo (chemin relatif au site). */
function delete_photo_file(string $rel): void {
    $rel = str_replace('\\', '/', $rel);
    if (strpos($rel, 'assets/lots/') !== 0) return;         // garde-fou
    $abs = ROOT . '/' . $rel;
    $real = realpath($abs);
    $base = realpath(LOTS_DIR);
    if ($real && $base && strpos($real, $base) === 0 && is_file($real)) @unlink($real);
}
