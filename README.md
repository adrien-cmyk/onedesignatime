# One Design a Time — site d'enchères

*Une œuvre d'art à la fois.* Galerie de pièces uniques : un seul objet présenté à la fois, avec son conte, sa fiche technique, et une enchère (prix de départ + achat direct), notifications par email, et un historique des pièces vendues.

Site **statique + PHP** (comme le site de Daniel Yule) : aucune base de données, tout vit dans un fichier `data/content.json`. Se téléverse par **FTP** et se gère depuis le navigateur via `/admin`.

---

## 1. Mise en ligne (FTP Infomaniak)

1. Connectez-vous en FTP/SFTP (FileZilla, Cyberduck ou le gestionnaire de fichiers Infomaniak) avec les identifiants du Manager.
2. Téléversez **tout le contenu du dossier** dans le répertoire web du site (chez Infomaniak, en général `web/` ou `sites/onedesignatime.ch/`), en gardant la structure intacte : les `.php`, `.htaccess`, `site.webmanifest`, et les dossiers `assets/`, `admin/`, `data/`.
3. Vérifiez que **`.htaccess`** (fichiers commençant par un point) sont bien envoyés — activez l'affichage des fichiers cachés dans votre client FTP si besoin.
4. C'est en ligne : le site sur `https://votre-domaine.ch/`, la gestion sur `https://votre-domaine.ch/admin/`.

PHP est actif par défaut chez Infomaniak. Aucune installation. Gardez le HTTPS activé (gratuit et automatique).

**Droits d'écriture** : PHP doit pouvoir écrire dans `data/` et `assets/lots/`. Avec un envoi FTP standard, c'est le cas sans réglage. En cas d'erreur « d'enregistrement », vérifiez les permissions (lecture/écriture pour le propriétaire) de ces deux dossiers.

---

## 2. Mot de passe & emails — `admin/config.php`

C'est le **seul fichier à personnaliser**. Ouvrez `admin/config.php` :

- **Mot de passe admin** : remplacez `odat2026` par le vôtre.
- **Emails d'enchère (recommandé)** : décommentez le bloc `'smtp'` et renseignez une boîte mail créée dans le Manager Infomaniak (Mail → adresse de votre domaine). C'est la méthode fiable pour que les notifications partent vraiment (sinon PHP `mail()` est tenté, souvent classé en spam).

```php
'smtp' => [
    'host' => 'mail.infomaniak.com',
    'port' => 465,                          // 465 (SSL) ou 587 (STARTTLS)
    'user' => 'noreply@onedesignatime.ch',  // la boîte créée
    'pass' => 'MOT_DE_PASSE_DE_LA_BOITE',
    'from' => 'noreply@onedesignatime.ch',
],
```

L'adresse qui **reçoit** les notifications d'enchère se règle dans `/admin` → *Réglages du site* → « Email admin ».

---

## 3. Gérer le site — tout se passe dans `/admin`

Allez sur `https://votre-domaine.ch/admin/`, connectez-vous, modifiez, chaque bouton **Enregistrer** publie immédiatement.

### Objets & enchères
- **+ Nouvel objet** crée un brouillon.
- **Statut** : *Brouillon* (caché du site) · *En ligne* (visible ; l'enchère suit les dates) · *Terminé* (part dans l'historique).
- **Dates** : « Ouverture » et « Clôture » de l'enchère. Un objet *En ligne* mais avant sa date d'ouverture affiche « Enchère à venir » ; après la clôture, « Enchère terminée ».  
  → La combinaison **Brouillon + dates** vous permet de tout préparer à l'avance, puis de passer *En ligne* le moment venu.
- **Prix** : prix de départ, achat direct, et incrément minimum entre deux enchères.
- **Le conte** : une ligne vide sépare les paragraphes ; `<strong>…</strong>` pour le gras.
- **Fiche technique** : ajoutez/supprimez/déplacez (↑ ↓) les lignes librement.
- **Photos** : *Ajouter des photos* (plusieurs à la fois, JPG/PNG/WEBP — redimensionnées automatiquement). Boutons ← → pour réordonner, ✕ pour supprimer. **La première photo est la photo principale** (hero).
- **Enchères** : la liste complète (nom, email, montant, date). Vous pouvez supprimer une enchère (ex. offre douteuse).
- **Clôturer & attribuer au meneur** : apparaît quand l'enchère a dépassé sa date de fin — archive l'objet comme *vendu* au meilleur enchérisseur (il passe dans l'historique du site).
- **Supprimer l'objet** : retire l'objet et ses photos.

### Réglages du site
Titre, baseline, introduction, emails, textes « Livraison » et « Visite », adresse.

---

## 4. Comment fonctionnent les enchères

- L'internaute enchérit avec **nom + email** (aucun compte à créer).
- **À chaque enchère** : l'enchérisseur reçoit une confirmation, **les enchérisseurs précédents sont prévenus** qu'ils ont été surenchéris, et vous recevez une notification.
- On ne peut pas surenchérir sur soi-même quand on mène déjà, ni miser sous le minimum.
- **Achat direct** : clôt l'enchère immédiatement ; tous les enchérisseurs sont prévenus, l'objet part dans l'historique.
- Le prix et le compte à rebours se mettent à jour en direct sur la page (sans rechargement).

---

## 5. Structure des fichiers

```
index.php            Page publique (objet en cours + historique)
state.php            État live (prix, compte à rebours) — JSON public, sans emails
bid.php              Dépôt d'enchère / achat direct + envoi des notifications
contact.php          Demande de visite / contact
mailer.php           Envoi d'emails (PHP mail() ou SMTP Infomaniak)
.htaccess            Compression, cache, sécurité
site.webmanifest     Icône / PWA
admin/
  index.php          Panneau d'administration
  lib.php            Cœur commun (auth, données, logique d'enchères, uploads)
  config.php         ← Mot de passe + SMTP (à personnaliser)
  admin.css/.js      Interface du panneau
data/
  content.json       Contenu du site (source de vérité — écrite par l'admin)
  .htaccess          Bloque l'accès web direct aux données
assets/
  css/style.css      Design (blanc / noir / carré, ultra minimaliste)
  js/main.js         Enchère live, compte à rebours, galerie
  favicon.svg
  lots/001/…         Photos de l'objet #001 (Lueur du temps)
```

## 6. Sauvegarde

Pour tout sauvegarder, il suffit de copier le dossier `data/` (contenu + enchères) et `assets/lots/` (photos). Pour repartir de zéro sur un objet, supprimez-le depuis `/admin`.

---

Design : blanc, boutons noirs, angles carrés, ultra minimaliste. Titres en *Playfair Display*, interface en *Inter* (chargées via Google Fonts).
