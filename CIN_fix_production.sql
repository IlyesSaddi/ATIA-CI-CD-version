ATIA — Correctif CIN non destructif pour production
====================================================
Fichier: CIN_fix_production.sql
Projet: final_project/
Date: 2026-12-29

Ce fichier est un PATCH, pas un dump de remplacement complet.
Il ne supprime ni la colonne cin_numero, ni les anciennes données/images CIN.
À exécuter après une sauvegarde complète de la base, via l'onglet SQL de phpMyAdmin.

-- 1) Vue d'administration sans CIN (non destructive)
CREATE OR REPLACE VIEW membre_sans_cin AS
SELECT id, nom, prenom, email, telephone, date_naissance, statut,
       consentement, statut_membre, reference_membre, date_adhesion,
       date_submission, justificatif_image_id, recu_paiement_image_id
FROM membre;

-- 2) Vérifier les colonnes CIN
SHOW COLUMNS FROM membre LIKE 'cin%';

-- 3) Lignes existantes avec CIN (lecture seule)
SELECT id, nom, prenom, email, telephone, cin_numero, cin_image_id,
       statut_membre, date_submission
FROM membre
ORDER BY id;

-- 4) Rechercher l'enregistrement lie au 409 DUPLICATE_MEMBER (telephone)
-- Remplace 'LE_NUMERO' par le numero du message d'erreur.
SELECT id, nom, prenom, email, telephone, cin_numero, cin_image_id,
       statut_membre, date_submission
FROM membre
WHERE telephone = 'LE_NUMERO';

-- 5) Contrôle les doublons telephone/email (doit renvoyer 0 ligne si pas de doublon)
SELECT telephone, COUNT(*) AS n
FROM membre
GROUP BY telephone
HAVING COUNT(*) > 1;

SELECT email, COUNT(*) AS n
FROM membre
GROUP BY email
HAVING COUNT(*) > 1;

-- 6) Utiliser la vue sans CIN
SELECT * FROM membre_sans_cin;

====================================================
IMPORTANT
- Le 409 DUPLICATE_MEMBER n'est pas une erreur SQL : l'API refuse volontairement
  un telephone ou un email deja associe a un membre/demande/adhésion.
  Pour continuer, utiliser un autre telephone/email, ou resolver/decider le sort
  de l'enregistrement existant (modification de données, avec sauvegarde).
- Ne pas executer de DELETE/DROP/UPDATE de donnees existantes dans ce fichier.
- Ne pas supprimer la colonne cin_numero : l'API patchée écrit encore dans cette
  colonne (''/NULL) et la colonne doit etre conservee.
- Ne pas effacer la base de production pour corriger un 409 : cela supprimerait
  tous les membres, événements, images et autres données. Utiliser un environnement
  de test/staging pour un reset, ou faire une sauvegarde complète avant toute manipulation.
- Le live tourne encore l'ancien build (registration-bridge.js / formulaire).
  Le correctif du frontend/API doit être déployé; la base seule ne retire pas
  ni le formulaire ni l'ancien script.