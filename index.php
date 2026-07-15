<?php
/* ============================================================================
   One Design a Time — page publique (galerie d'enchère, un objet à la fois)
   ============================================================================ */
declare(strict_types=1);
date_default_timezone_set('Europe/Zurich');
require __DIR__ . '/admin/lib.php';

$data = load_data();
$site = $data['site'];
$lot  = current_lot($data);
$sold = sold_lots($data);

$es       = $lot ? effective_status($lot) : null;
$montant  = $lot ? current_amount($lot) : 0;
$minNext  = $lot ? min_next_bid($lot) : 0;
$nbBids   = $lot ? count($lot['encheres'] ?? []) : 0;
$lead     = $lot ? highest_bid($lot) : null;
$photos   = $lot['photos'] ?? [];

$stateInit = $lot ? [
    'now' => time(),
    'lot' => [
        'id' => $lot['id'], 'ref' => $lot['ref'] ?? '', 'titre' => $lot['titre'],
        'statut' => $es, 'date_debut' => to_ts($lot['date_debut'] ?? ''), 'date_fin' => to_ts($lot['date_fin'] ?? ''),
        'prix_depart' => (int)($lot['prix_depart'] ?? 0), 'prix_direct' => (int)($lot['prix_achat_direct'] ?? 0),
        'increment' => (int)($lot['increment'] ?? 50), 'montant' => $montant, 'min_next' => $minNext,
        'nb_encheres' => $nbBids, 'meneur' => $lead ? mask_name((string)$lead['nom']) : null,
    ],
] : ['now' => time(), 'lot' => null];

$statusLabel = ['a_venir' => 'Enchère à venir', 'en_cours' => 'Enchère en cours', 'clos' => 'Enchère terminée', 'termine' => 'Vendu'][$es] ?? '';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($site['titre']) ?><?= $lot ? ' — ' . h($lot['titre']) : '' ?></title>
<meta name="description" content="<?= h($site['baseline']) ?> — <?= h($lot['resume'] ?? $site['intro']) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,400;0,500;0,600;1,400&family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="icon" href="assets/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body>

<!-- ============================= EN-TÊTE ============================= -->
<header class="nav">
  <a class="nav__brand" href="/">ONE&nbsp;DESIGN&nbsp;A&nbsp;TIME</a>
  <nav class="nav__links">
    <a href="#objet">Objet</a>
    <a href="#conte">Le conte</a>
    <a href="#fiche">Fiche</a>
    <a href="#historique">Historique</a>
    <a href="#contact">Contact</a>
  </nav>
</header>

<?php if (!$lot): /* ---------- Aucun objet en ligne ---------- */ ?>
<section class="empty">
  <p class="empty__k">One Design a Time</p>
  <h1 class="empty__t">Prochainement</h1>
  <p class="empty__p"><?= h($site['intro']) ?></p>
  <?php if ($sold): ?><a class="btn" href="#historique">Voir les pièces passées</a><?php endif; ?>
</section>
<?php else: ?>

<!-- ============================= OBJET / HERO ============================= -->
<main>
<section class="hero" id="objet">
  <div class="hero__text">
    <p class="hero__ref"><?= h($lot['ref'] ?? '') ?> · Pièce unique</p>
    <h1 class="hero__title"><?= h($lot['titre']) ?></h1>
    <p class="hero__sub"><?= h($lot['sous_titre'] ?? '') ?></p>
    <?php if (!empty($lot['resume'])): ?><p class="hero__resume"><?= h($lot['resume']) ?></p><?php endif; ?>

    <!-- Panneau d'enchère -->
    <div class="auction" data-lot="<?= h($lot['id']) ?>">
      <div class="auction__status">
        <span class="dot dot--<?= h($es) ?>"></span>
        <span class="auction__statuslabel js-statuslabel"><?= h($statusLabel) ?></span>
      </div>

      <div class="auction__price">
        <span class="auction__pricelabel js-pricelabel"><?= $nbBids ? 'Enchère actuelle' : 'Prix de départ' ?></span>
        <span class="auction__amount js-amount"><?= h(chf($montant)) ?></span>
      </div>

      <div class="auction__meta">
        <span class="js-bidsinfo"><?= $nbBids ? ($nbBids . ' enchère' . ($nbBids > 1 ? 's' : '') . ($lead ? ' · ' . h(mask_name((string)$lead['nom'])) . ' en tête' : '')) : 'Aucune enchère pour l’instant' ?></span>
      </div>

      <div class="auction__countdown js-countdown" data-fin="<?= to_ts($lot['date_fin'] ?? '') ?>" data-debut="<?= to_ts($lot['date_debut'] ?? '') ?>">
        <?php if ($es === 'a_venir'): ?>
          <span class="cd__label">Ouverture le</span> <span class="cd__val"><?= h(fmt_date($lot['date_debut'] ?? '')) ?></span>
        <?php elseif ($es === 'en_cours'): ?>
          <span class="cd__label">Clôture dans</span> <span class="cd__val js-cdval">—</span>
        <?php else: ?>
          <span class="cd__label">Clôturée le</span> <span class="cd__val"><?= h(fmt_date($lot['date_fin'] ?? '')) ?></span>
        <?php endif; ?>
      </div>

      <div class="auction__actions">
        <button class="btn btn--big js-openbid" <?= $es === 'en_cours' ? '' : 'disabled' ?>>Enchérir</button>
        <?php if (!empty($lot['prix_achat_direct'])): ?>
        <button class="btn btn--ghost btn--big js-openbuy" <?= $es === 'en_cours' ? '' : 'disabled' ?>>
          Achat direct · <?= h(chf((int)$lot['prix_achat_direct'])) ?>
        </button>
        <?php endif; ?>
      </div>
      <p class="auction__hint js-hint">
        <?php if ($es === 'en_cours'): ?>Enchère minimum : <span class="js-minnext"><?= h(chf($minNext)) ?></span>. Vous serez averti par email en cas de surenchère.
        <?php elseif ($es === 'a_venir'): ?>Les enchères ouvriront bientôt. La visite de l’objet est déjà possible.
        <?php else: ?>Les enchères sont closes pour cet objet.<?php endif; ?>
      </p>
    </div>
  </div>

  <div class="hero__media">
    <?php if (!empty($photos)): ?>
    <button class="hero__img js-lightbox" data-i="0" style="border:0;padding:0;cursor:zoom-in;background:none">
      <img src="<?= h($photos[0]) ?>" alt="<?= h($lot['titre']) ?>" loading="eager">
    </button>
    <?php endif; ?>
  </div>
</section>

<!-- ============================= GALERIE ============================= -->
<?php if (count($photos) > 1): ?>
<section class="gallery" aria-label="Galerie">
  <?php foreach ($photos as $i => $p): if ($i === 0) continue; ?>
    <button class="gallery__cell js-lightbox" data-i="<?= $i ?>" style="border:0;padding:0;cursor:zoom-in;background:none">
      <img src="<?= h($p) ?>" alt="<?= h($lot['titre']) ?> — vue <?= $i + 1 ?>" loading="lazy">
    </button>
  <?php endforeach; ?>
</section>
<?php endif; ?>

<!-- ============================= LE CONTE ============================= -->
<section class="conte" id="conte">
  <div class="conte__head">
    <p class="section__k">Le conte</p>
    <p class="conte__note">Chaque objet porte son conte — une histoire, entre vérité et légende.</p>
  </div>
  <div class="conte__body">
    <?php if (!empty($lot['conte_titre'])): ?><h2 class="conte__title"><?= h($lot['conte_titre']) ?></h2><?php endif; ?>
    <div class="conte__text"><?= conte_to_html((string)($lot['conte'] ?? '')) ?></div>
  </div>
</section>

<!-- ============================= FICHE TECHNIQUE ============================= -->
<section class="fiche" id="fiche">
  <div class="fiche__head">
    <p class="section__k">Fiche technique</p>
    <h2 class="fiche__title"><?= h($lot['titre']) ?></h2>
  </div>
  <dl class="fiche__list">
    <?php foreach (($lot['fiche'] ?? []) as $row): ?>
    <div class="fiche__row"><dt><?= h($row['label'] ?? '') ?></dt><dd><?= h($row['valeur'] ?? '') ?></dd></div>
    <?php endforeach; ?>
  </dl>
</section>

<!-- ============================= LIVRAISON & VISITE ============================= -->
<section class="infos">
  <div class="infos__col">
    <p class="section__k">Visite</p>
    <p><?= h($site['visite']) ?></p>
    <a class="lnk" href="#contact">Demander une visite →</a>
  </div>
  <div class="infos__col">
    <p class="section__k">Livraison</p>
    <p><?= h($site['livraison']) ?></p>
  </div>
</section>
</main>
<?php endif; ?>

<!-- ============================= HISTORIQUE ============================= -->
<section class="histo" id="historique">
  <div class="histo__head">
    <p class="section__k">Historique</p>
    <h2 class="histo__title">Pièces confiées</h2>
  </div>
  <?php if (!$sold): ?>
    <p class="histo__empty">Aucune pièce n’a encore été confiée. La première histoire s’écrit en ce moment.</p>
  <?php else: ?>
  <div class="histo__grid">
    <?php foreach ($sold as $s): $ph = $s['photos'][0] ?? ''; ?>
    <article class="histo__card">
      <?php if ($ph): ?><div class="histo__img"><img src="<?= h($ph) ?>" alt="<?= h($s['titre']) ?>" loading="lazy"></div><?php endif; ?>
      <div class="histo__info">
        <p class="histo__ref"><?= h($s['ref'] ?? '') ?></p>
        <h3><?= h($s['titre']) ?></h3>
        <p class="histo__price">Vendu · <?= h(chf((int)($s['vendu']['montant'] ?? 0))) ?></p>
      </div>
    </article>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</section>

<!-- ============================= CONTACT ============================= -->
<section class="contact" id="contact">
  <div class="contact__head">
    <p class="section__k">Contact</p>
    <h2 class="contact__title">Une question, une visite&nbsp;?</h2>
    <p class="contact__intro">Écrivez-nous — la visite des objets avant d’enchérir est vivement encouragée.</p>
    <?php if (!empty($site['contact_email'])): ?>
    <p class="contact__email"><a href="mailto:<?= h($site['contact_email']) ?>"><?= h($site['contact_email']) ?></a></p>
    <?php endif; ?>
  </div>
  <form class="contact__form js-contact" novalidate>
    <input type="hidden" name="objet" value="<?= $lot ? h($lot['titre'] . ' (' . ($lot['ref'] ?? '') . ')') : '' ?>">
    <input type="text" name="website" class="hp" tabindex="-1" autocomplete="off" aria-hidden="true">
    <div class="row2">
      <label class="field"><span>Nom</span><input type="text" name="nom" required></label>
      <label class="field"><span>Email</span><input type="email" name="email" required></label>
    </div>
    <label class="field"><span>Message</span><textarea name="message" rows="4" required></textarea></label>
    <button class="btn" type="submit">Envoyer</button>
    <p class="formmsg js-contactmsg" role="status"></p>
  </form>
</section>

<footer class="foot">
  <span>© <?= date('Y') ?> One Design a Time</span>
  <span class="foot__base"><?= h($site['baseline']) ?></span>
  <a class="foot__admin" href="admin/">Administration</a>
</footer>

<!-- ============================= MODALE ENCHÈRE ============================= -->
<div class="modal" id="bidModal" hidden>
  <div class="modal__box">
    <button class="modal__close js-close" aria-label="Fermer">✕</button>
    <p class="section__k js-modalkind">Enchérir</p>
    <h3 class="modal__title"><?= $lot ? h($lot['titre']) : '' ?></h3>
    <p class="modal__amount js-modalamount"></p>
    <form class="js-bidform" novalidate>
      <input type="hidden" name="lot" value="<?= $lot ? h($lot['id']) : '' ?>">
      <input type="hidden" name="achat_direct" value="" class="js-achat">
      <input type="text" name="website" class="hp" tabindex="-1" autocomplete="off" aria-hidden="true">
      <label class="field js-montantfield"><span>Votre enchère (CHF)</span>
        <input type="number" name="montant" step="1" min="0" inputmode="numeric">
      </label>
      <div class="row2">
        <label class="field"><span>Nom</span><input type="text" name="nom" required></label>
        <label class="field"><span>Email</span><input type="email" name="email" required></label>
      </div>
      <label class="field"><span>Téléphone (facultatif)</span><input type="tel" name="tel"></label>
      <button class="btn btn--big js-submitbid" type="submit">Valider mon enchère</button>
      <p class="formmsg js-bidmsg" role="status"></p>
      <p class="modal__legal">En validant, vous acceptez d’être recontacté par email au sujet de cette enchère. Aucune création de compte.</p>
    </form>
  </div>
</div>

<!-- ============================= LIGHTBOX ============================= -->
<div class="lb" id="lightbox" hidden>
  <button class="lb__close js-lbclose" aria-label="Fermer">✕</button>
  <button class="lb__nav lb__prev js-lbprev" aria-label="Précédent">‹</button>
  <img class="lb__img js-lbimg" src="" alt="">
  <button class="lb__nav lb__next js-lbnext" aria-label="Suivant">›</button>
</div>

<script>
window.ODAT = {
  state: <?= json_encode($stateInit, JSON_UNESCAPED_UNICODE) ?>,
  photos: <?= json_encode(array_values($photos), JSON_UNESCAPED_UNICODE) ?>
};
</script>
<script src="assets/js/main.js"></script>
</body>
</html>
