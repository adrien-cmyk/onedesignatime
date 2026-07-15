<?php
/* ============================================================================
   One Design a Time — Panneau d'administration
   ============================================================================ */
declare(strict_types=1);
date_default_timezone_set('Europe/Zurich');
require __DIR__ . '/lib.php';

$flash = ''; $flash_type = 'ok';
$action = $_POST['action'] ?? '';

/* ------------------------------------------------------------- AUTH -------- */
if ($action === 'login') {
    if (auth_check((string)($_POST['password'] ?? ''))) { login(); header('Location: index.php'); exit; }
    $flash = 'Mot de passe incorrect.'; $flash_type = 'err';
}
if (($_GET['logout'] ?? '') === '1') { logout(); header('Location: index.php'); exit; }

/* ------------------------------------------------------- ACTIONS (auth) --- */
if (is_logged_in() && $action !== '' && $action !== 'login') {
    if (!csrf_ok()) { $flash = 'Session expirée, réessayez.'; $flash_type = 'err'; }
    else {
        $res = with_lock(function () use ($action) {
            $data = load_data();
            $id   = (string)($_POST['id'] ?? '');
            $idx  = $id !== '' ? lot_index($data, $id) : -1;

            switch ($action) {

                case 'save_site':
                    $s = $_POST['site'] ?? [];
                    foreach (['titre','baseline','intro','email_admin','contact_email','contact_tel','livraison','visite','adresse'] as $k)
                        $data['site'][$k] = trim((string)($s[$k] ?? ''));
                    return save_data($data) ? ['ok'=>'Réglages du site enregistrés.'] : ['err'=>'Erreur d’enregistrement.'];

                case 'lot_new':
                    $nid = next_lot_id($data);
                    $data['lots'][] = [
                        'id'=>$nid, 'ref'=>'#'.$nid, 'statut'=>'brouillon',
                        'titre'=>'Nouvel objet', 'sous_titre'=>'', 'resume'=>'',
                        'conte_titre'=>'', 'conte'=>'',
                        'prix_depart'=>0, 'prix_achat_direct'=>0, 'increment'=>50,
                        'date_debut'=>'', 'date_fin'=>'', 'photos'=>[], 'fiche'=>[], 'encheres'=>[], 'vendu'=>null,
                    ];
                    return save_data($data) ? ['ok'=>"Brouillon #$nid créé.", 'focus'=>$nid] : ['err'=>'Erreur.'];

                case 'lot_save':
                    if ($idx < 0) return ['err'=>'Objet introuvable.'];
                    $L = $data['lots'][$idx];
                    $p = $_POST['lot'] ?? [];
                    $L['ref']               = trim((string)($p['ref'] ?? $L['ref']));
                    $L['statut']            = in_array($p['statut'] ?? '', ['brouillon','en_ligne','termine'], true) ? $p['statut'] : 'brouillon';
                    $L['titre']             = trim((string)($p['titre'] ?? ''));
                    $L['sous_titre']        = trim((string)($p['sous_titre'] ?? ''));
                    $L['resume']            = trim((string)($p['resume'] ?? ''));
                    $L['conte_titre']       = trim((string)($p['conte_titre'] ?? ''));
                    $L['conte']             = trim((string)($p['conte'] ?? ''));
                    $L['prix_depart']       = (int)($p['prix_depart'] ?? 0);
                    $L['prix_achat_direct'] = (int)($p['prix_achat_direct'] ?? 0);
                    $L['increment']         = max(1, (int)($p['increment'] ?? 50));
                    $L['date_debut']        = trim((string)($p['date_debut'] ?? ''));
                    $L['date_fin']          = trim((string)($p['date_fin'] ?? ''));
                    $fiche = [];
                    foreach (($_POST['fiche'] ?? []) as $r) {
                        $lab = trim((string)($r['label'] ?? '')); $val = trim((string)($r['valeur'] ?? ''));
                        if ($lab === '' && $val === '') continue;
                        $fiche[] = ['label'=>$lab, 'valeur'=>$val];
                    }
                    $L['fiche'] = $fiche;
                    $data['lots'][$idx] = $L;
                    return save_data($data) ? ['ok'=>'Objet enregistré.', 'focus'=>$id] : ['err'=>'Erreur d’enregistrement.'];

                case 'lot_delete':
                    if ($idx < 0) return ['err'=>'Objet introuvable.'];
                    foreach (($data['lots'][$idx]['photos'] ?? []) as $ph) delete_photo_file($ph);
                    array_splice($data['lots'], $idx, 1);
                    return save_data($data) ? ['ok'=>'Objet supprimé.'] : ['err'=>'Erreur.'];

                case 'photo_add':
                    if ($idx < 0) return ['err'=>'Objet introuvable.'];
                    $added = 0;
                    if (!empty($_FILES['photos']['name']) && is_array($_FILES['photos']['name'])) {
                        foreach ($_FILES['photos']['name'] as $i => $nm) {
                            if ($nm === '' || $_FILES['photos']['error'][$i] !== UPLOAD_ERR_OK) continue;
                            $f = ['name'=>$nm,'type'=>$_FILES['photos']['type'][$i],'tmp_name'=>$_FILES['photos']['tmp_name'][$i],
                                  'error'=>$_FILES['photos']['error'][$i],'size'=>$_FILES['photos']['size'][$i]];
                            $rel = handle_photo_upload($f, $data['lots'][$idx]['id']);
                            if ($rel) { $data['lots'][$idx]['photos'][] = $rel; $added++; }
                        }
                    }
                    if (!$added) return ['err'=>'Aucune photo ajoutée (format JPG/PNG/WEBP, max 12 Mo).', 'focus'=>$id];
                    return save_data($data) ? ['ok'=>"$added photo(s) ajoutée(s).", 'focus'=>$id] : ['err'=>'Erreur.'];

                case 'photo_delete':
                    if ($idx < 0) return ['err'=>'Objet introuvable.'];
                    $ph = (string)($_POST['photo'] ?? '');
                    $arr = $data['lots'][$idx]['photos'] ?? [];
                    $pos = array_search($ph, $arr, true);
                    if ($pos !== false) { array_splice($arr, $pos, 1); delete_photo_file($ph); $data['lots'][$idx]['photos'] = array_values($arr); }
                    return save_data($data) ? ['ok'=>'Photo supprimée.', 'focus'=>$id] : ['err'=>'Erreur.'];

                case 'photo_move':
                    if ($idx < 0) return ['err'=>'Objet introuvable.'];
                    $pos = (int)($_POST['pos'] ?? -1); $dir = ($_POST['dir'] ?? '') === 'up' ? -1 : 1;
                    $arr = $data['lots'][$idx]['photos'] ?? []; $j = $pos + $dir;
                    if ($pos >= 0 && $pos < count($arr) && $j >= 0 && $j < count($arr)) {
                        $t = $arr[$pos]; $arr[$pos] = $arr[$j]; $arr[$j] = $t; $data['lots'][$idx]['photos'] = $arr;
                    }
                    return save_data($data) ? ['ok'=>'Ordre des photos mis à jour.', 'focus'=>$id] : ['err'=>'Erreur.'];

                case 'bid_delete':
                    if ($idx < 0) return ['err'=>'Objet introuvable.'];
                    $tok = (string)($_POST['token'] ?? '');
                    $arr = $data['lots'][$idx]['encheres'] ?? [];
                    $data['lots'][$idx]['encheres'] = array_values(array_filter($arr, fn($b) => (string)($b['token'] ?? '') !== $tok));
                    return save_data($data) ? ['ok'=>'Enchère supprimée.', 'focus'=>$id] : ['err'=>'Erreur.'];

                case 'lot_finalize':
                    if ($idx < 0) return ['err'=>'Objet introuvable.'];
                    $L = $data['lots'][$idx]; $h = highest_bid($L);
                    if (!$h) return ['err'=>'Aucune enchère à attribuer.', 'focus'=>$id];
                    $L['statut'] = 'termine';
                    $L['vendu'] = ['montant'=>(int)$h['montant'], 'type'=>'enchere', 'nom'=>$h['nom'], 'date'=>date('c')];
                    $data['lots'][$idx] = $L;
                    return save_data($data) ? ['ok'=>'Objet clôturé et archivé (vendu à '.chf((int)$h['montant']).').', 'focus'=>$id] : ['err'=>'Erreur.'];

                case 'lot_reopen':
                    if ($idx < 0) return ['err'=>'Objet introuvable.'];
                    $data['lots'][$idx]['statut'] = 'en_ligne';
                    $data['lots'][$idx]['vendu'] = null;
                    return save_data($data) ? ['ok'=>'Objet remis en ligne.', 'focus'=>$id] : ['err'=>'Erreur.'];
            }
            return ['err'=>'Action inconnue.'];
        });
        if (!empty($res['ok'])) { $flash = $res['ok']; $flash_type = 'ok'; }
        elseif (!empty($res['err'])) { $flash = $res['err']; $flash_type = 'err'; }
        if (!empty($res['focus'])) { $_SESSION['focus'] = $res['focus']; }
    }
}

$logged = is_logged_in();
$D = $logged ? load_data() : [];
$focus = $_SESSION['focus'] ?? ''; unset($_SESSION['focus']);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Admin — One Design a Time</title>
<link rel="stylesheet" href="admin.css">
</head>
<body>
<?php if ($flash): ?><div class="flash flash--<?=$flash_type?>"><?=h($flash)?></div><?php endif; ?>

<?php if (!$logged): /* =================== CONNEXION =================== */ ?>
<div class="gate">
  <div class="gate__card">
    <div class="gate__brand">ONE&nbsp;DESIGN&nbsp;A&nbsp;TIME</div>
    <p class="muted">Espace d’administration</p>
    <form method="post" autocomplete="off">
      <input type="hidden" name="action" value="login">
      <label>Mot de passe</label>
      <input class="in" type="password" name="password" required autofocus>
      <button class="btn" type="submit">Se connecter</button>
    </form>
  </div>
</div>

<?php else: /* =================== ÉDITEUR =================== */
  $site = $D['site'];
  $csrf = csrf_token();
?>
<header class="top">
  <div class="top__brand">ONE&nbsp;DESIGN&nbsp;A&nbsp;TIME <em>· admin</em></div>
  <div class="top__actions">
    <a class="lnk" href="../" target="_blank" rel="noopener">Voir le site ↗</a>
    <a class="lnk lnk--out" href="?logout=1">Déconnexion</a>
  </div>
</header>

<main class="wrap">

  <!-- ===================== OBJETS ===================== -->
  <div class="sechead">
    <h1>Objets &amp; enchères</h1>
    <form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="lot_new">
      <button class="btn btn--add" type="submit">+ Nouvel objet</button></form>
  </div>
  <p class="lead">Un objet en <strong>brouillon</strong> n’apparaît pas sur le site. Passez-le <strong>en ligne</strong> et réglez les dates de début et de fin pour ouvrir l’enchère. Les objets <strong>terminés</strong> vont dans l’historique.</p>

  <?php if (empty($D['lots'])): ?>
    <p class="empty">Aucun objet pour l’instant. Cliquez sur « + Nouvel objet » pour commencer.</p>
  <?php endif; ?>

  <?php foreach ($D['lots'] as $L):
    $es = effective_status($L);
    $badge = ['brouillon'=>'Brouillon','a_venir'=>'À venir','en_cours'=>'En cours','clos'=>'Clôturé (à archiver)','termine'=>'Vendu / archivé'][$es] ?? $es;
    $open = ($focus === $L['id']) || ($es === 'en_cours') || (count($D['lots']) === 1);
    $bids = $L['encheres'] ?? []; usort($bids, fn($a,$b)=>(float)$b['montant']<=>(float)$a['montant']);
  ?>
  <details class="lot" <?= $open ? 'open' : '' ?> id="lot-<?=h($L['id'])?>">
    <summary class="lot__sum">
      <span class="lot__id"><?=h($L['ref'] ?: ('#'.$L['id']))?></span>
      <span class="lot__name"><?=h($L['titre'])?></span>
      <span class="badge badge--<?=h($es)?>"><?=h($badge)?></span>
      <span class="lot__price"><?= $L['prix_depart'] ? h(chf(current_amount($L))) : '' ?></span>
    </summary>

    <div class="lot__body">

      <!-- Champs principaux -->
      <form method="post" class="lot__form">
        <input type="hidden" name="csrf" value="<?=h($csrf)?>">
        <input type="hidden" name="action" value="lot_save">
        <input type="hidden" name="id" value="<?=h($L['id'])?>">

        <div class="grid2">
          <div class="f"><label>Titre de l’objet</label><input class="in" name="lot[titre]" value="<?=h($L['titre'])?>"></div>
          <div class="f f--sm"><label>Référence</label><input class="in" name="lot[ref]" value="<?=h($L['ref'])?>" placeholder="#001"></div>
        </div>
        <div class="f"><label>Sous-titre</label><input class="in" name="lot[sous_titre]" value="<?=h($L['sous_titre'])?>"></div>
        <div class="f"><label>Résumé (accroche courte)</label><textarea class="in" name="lot[resume]" rows="2"><?=h($L['resume'])?></textarea></div>

        <div class="grid3">
          <div class="f"><label>Statut</label>
            <select class="in" name="lot[statut]">
              <option value="brouillon" <?=$L['statut']==='brouillon'?'selected':''?>>Brouillon (caché)</option>
              <option value="en_ligne"  <?=$L['statut']==='en_ligne' ?'selected':''?>>En ligne</option>
              <option value="termine"   <?=$L['statut']==='termine'  ?'selected':''?>>Terminé / archivé</option>
            </select>
          </div>
          <div class="f"><label>Ouverture de l’enchère</label><input class="in" type="datetime-local" name="lot[date_debut]" value="<?=h($L['date_debut'])?>"></div>
          <div class="f"><label>Clôture de l’enchère</label><input class="in" type="datetime-local" name="lot[date_fin]" value="<?=h($L['date_fin'])?>"></div>
        </div>

        <div class="grid3">
          <div class="f"><label>Prix de départ (CHF)</label><input class="in" type="number" name="lot[prix_depart]" value="<?=h($L['prix_depart'])?>"></div>
          <div class="f"><label>Achat direct (CHF)</label><input class="in" type="number" name="lot[prix_achat_direct]" value="<?=h($L['prix_achat_direct'])?>"></div>
          <div class="f"><label>Incrément mini (CHF)</label><input class="in" type="number" name="lot[increment]" value="<?=h($L['increment'])?>"></div>
        </div>

        <div class="f"><label>Titre du conte</label><input class="in" name="lot[conte_titre]" value="<?=h($L['conte_titre'])?>"></div>
        <div class="f"><label>Le conte <span class="hint">(une ligne vide sépare les paragraphes · &lt;strong&gt;…&lt;/strong&gt; pour le gras)</span></label>
          <textarea class="in in--conte" name="lot[conte]" rows="12"><?=h($L['conte'])?></textarea></div>

        <!-- Fiche technique -->
        <div class="subhead">Fiche technique</div>
        <div class="rows" data-fiche="<?=h($L['id'])?>">
          <?php foreach (($L['fiche'] ?? []) as $r): ?>
          <div class="frow">
            <input class="in" name="fiche[][label]" value="<?=h($r['label'])?>" placeholder="Intitulé (ex. Poids)">
            <input class="in" name="fiche[][valeur]" value="<?=h($r['valeur'])?>" placeholder="Valeur (ex. 8 kg)">
            <button type="button" class="mini" data-move="up" title="Monter">↑</button>
            <button type="button" class="mini" data-move="down" title="Descendre">↓</button>
            <button type="button" class="mini mini--del" data-del title="Supprimer">✕</button>
          </div>
          <?php endforeach; ?>
        </div>
        <button type="button" class="add" data-addfiche>+ Ajouter une ligne</button>

        <div class="savebar">
          <button class="btn" type="submit">Enregistrer l’objet</button>
        </div>
      </form>

      <!-- Photos -->
      <div class="subhead">Photos <span class="hint">(la première est la photo principale)</span></div>
      <div class="photos">
        <?php foreach (($L['photos'] ?? []) as $pi => $ph): ?>
        <div class="ph">
          <div class="ph__img"><img src="../<?=h($ph)?>" alt="" loading="lazy"></div>
          <div class="ph__act">
            <?php if ($pi === 0): ?><span class="ph__main">Principale</span><?php endif; ?>
            <form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="photo_move"><input type="hidden" name="id" value="<?=h($L['id'])?>"><input type="hidden" name="pos" value="<?=$pi?>"><input type="hidden" name="dir" value="up"><button class="mini" <?=$pi===0?'disabled':''?> title="Avancer">←</button></form>
            <form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="photo_move"><input type="hidden" name="id" value="<?=h($L['id'])?>"><input type="hidden" name="pos" value="<?=$pi?>"><input type="hidden" name="dir" value="down"><button class="mini" <?=$pi===count($L['photos'])-1?'disabled':''?> title="Reculer">→</button></form>
            <form method="post" onsubmit="return confirm('Supprimer cette photo ?')"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="photo_delete"><input type="hidden" name="id" value="<?=h($L['id'])?>"><input type="hidden" name="photo" value="<?=h($ph)?>"><button class="mini mini--del" title="Supprimer">✕</button></form>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
      <form method="post" enctype="multipart/form-data" class="photoadd">
        <input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="photo_add"><input type="hidden" name="id" value="<?=h($L['id'])?>">
        <input class="in in--file" type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple>
        <button class="btn btn--ghost" type="submit">Ajouter des photos</button>
      </form>

      <!-- Enchères -->
      <div class="subhead">Enchères <span class="hint"><?=count($bids)?></span></div>
      <?php if (!$bids): ?>
        <p class="empty empty--sm">Aucune enchère pour le moment.</p>
      <?php else: ?>
      <table class="bids">
        <thead><tr><th>Montant</th><th>Nom</th><th>Email</th><th>Tél.</th><th>Date</th><th>Type</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($bids as $k => $b): ?>
          <tr class="<?=$k===0?'bids__lead':''?>">
            <td class="bids__amt"><?=h(chf((int)$b['montant']))?><?=$k===0?' <span class="tag">meneur</span>':''?></td>
            <td><?=h($b['nom'])?></td>
            <td><a href="mailto:<?=h($b['email'])?>"><?=h($b['email'])?></a></td>
            <td><?=h($b['tel'] ?? '')?></td>
            <td><?=h(date('d.m.Y H:i', strtotime((string)$b['date'])))?></td>
            <td><?=h($b['type'] ?? 'enchere')?></td>
            <td><form method="post" onsubmit="return confirm('Supprimer cette enchère ?')"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="bid_delete"><input type="hidden" name="id" value="<?=h($L['id'])?>"><input type="hidden" name="token" value="<?=h($b['token'] ?? '')?>"><button class="mini mini--del">✕</button></form></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <?php endif; ?>

      <!-- Actions du lot -->
      <div class="lotactions">
        <?php if ($es === 'clos' && $bids): ?>
          <form method="post" onsubmit="return confirm('Clôturer et attribuer au meneur ?')"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="lot_finalize"><input type="hidden" name="id" value="<?=h($L['id'])?>"><button class="btn" type="submit">Clôturer &amp; attribuer au meneur (<?=h(chf((int)$bids[0]['montant']))?>)</button></form>
        <?php endif; ?>
        <?php if ($es === 'termine'): ?>
          <form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="lot_reopen"><input type="hidden" name="id" value="<?=h($L['id'])?>"><button class="btn btn--ghost" type="submit">Remettre en ligne</button></form>
        <?php endif; ?>
        <form method="post" onsubmit="return confirm('Supprimer définitivement cet objet et ses photos ?')" class="lotactions__del"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="lot_delete"><input type="hidden" name="id" value="<?=h($L['id'])?>"><button class="btn btn--danger" type="submit">Supprimer l’objet</button></form>
      </div>

    </div>
  </details>
  <?php endforeach; ?>

  <!-- ===================== RÉGLAGES DU SITE ===================== -->
  <div class="sechead sechead--mt"><h1>Réglages du site</h1></div>
  <form method="post" class="card">
    <input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="save_site">
    <div class="grid2">
      <div class="f"><label>Titre du site</label><input class="in" name="site[titre]" value="<?=h($site['titre'])?>"></div>
      <div class="f"><label>Baseline</label><input class="in" name="site[baseline]" value="<?=h($site['baseline'])?>"></div>
    </div>
    <div class="f"><label>Introduction</label><textarea class="in" name="site[intro]" rows="2"><?=h($site['intro'])?></textarea></div>
    <div class="grid3">
      <div class="f"><label>Email admin <span class="hint">(notifications d’enchères)</span></label><input class="in" type="email" name="site[email_admin]" value="<?=h($site['email_admin'])?>"></div>
      <div class="f"><label>Email de contact <span class="hint">(affiché)</span></label><input class="in" type="email" name="site[contact_email]" value="<?=h($site['contact_email'])?>"></div>
      <div class="f"><label>Téléphone</label><input class="in" name="site[contact_tel]" value="<?=h($site['contact_tel'])?>"></div>
    </div>
    <div class="f"><label>Texte « Livraison »</label><textarea class="in" name="site[livraison]" rows="2"><?=h($site['livraison'])?></textarea></div>
    <div class="f"><label>Texte « Visite »</label><textarea class="in" name="site[visite]" rows="2"><?=h($site['visite'])?></textarea></div>
    <div class="f"><label>Adresse / lieu</label><input class="in" name="site[adresse]" value="<?=h($site['adresse'])?>"></div>
    <div class="savebar"><button class="btn" type="submit">Enregistrer les réglages</button></div>
  </form>

</main>

<template id="tpl-frow"><div class="frow">
  <input class="in" name="fiche[][label]" placeholder="Intitulé (ex. Poids)">
  <input class="in" name="fiche[][valeur]" placeholder="Valeur (ex. 8 kg)">
  <button type="button" class="mini" data-move="up">↑</button>
  <button type="button" class="mini" data-move="down">↓</button>
  <button type="button" class="mini mini--del" data-del>✕</button></div></template>

<script src="admin.js"></script>
<?php if ($focus): ?><script>document.getElementById('lot-<?=h($focus)?>')?.scrollIntoView();</script><?php endif; ?>
<?php endif; ?>
</body>
</html>
