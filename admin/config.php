<?php
/* ----------------------------------------------------------------------------
   Configuration locale — À NE PAS PARTAGER PUBLIQUEMENT.
   Ce fichier PHP n'est jamais servi en clair. Modifiez-le puis renvoyez-le
   par FTP. C'est le seul fichier à personnaliser avant la mise en ligne.
   ---------------------------------------------------------------------------- */
return [

    /* Mot de passe du panneau d'administration (/admin). À CHANGER. */
    'edit_password' => 'odat2026',

    /* ------------------------------------------------------------------------
       ENVOI DES EMAILS PAR SMTP (recommandé chez Infomaniak)
       Décommentez et renseignez avec une boîte mail créée dans le Manager
       Infomaniak (Mail → adresse du domaine). C'est la méthode la plus fiable
       pour que les notifications d'enchère partent vraiment.
       Sans ce bloc, le site tente PHP mail() (peut finir en spam).
       ------------------------------------------------------------------------ */
    // 'smtp' => [
    //     'host' => 'mail.infomaniak.com',
    //     'port' => 465,                          // 465 (SSL) ou 587 (STARTTLS)
    //     'user' => 'noreply@onedesignatime.ch',  // l'adresse de la boîte créée
    //     'pass' => 'MOT_DE_PASSE_DE_LA_BOITE',   // son mot de passe
    //     'from' => 'noreply@onedesignatime.ch',  // (optionnel) sinon = user
    // ],

    /* Journal d'emails (débogage). Laisser commenté en production.
    'mail_log' => __DIR__ . '/../data/_maillog.txt',
    */

];
