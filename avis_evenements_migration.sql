-- ============================================================
-- avis_evenements — avis des membres sur les événements
-- Migration additive : n'affecte aucune table existante.
-- Colonnes : id, evenement_id, membre_id, note, commentaire, created_at
-- ============================================================

CREATE TABLE IF NOT EXISTS avis_evenements (
  id INT NOT NULL AUTO_INCREMENT,
  evenement_id BIGINT NOT NULL,
  membre_id BIGINT NOT NULL,
  note TINYINT UNSIGNED NOT NULL,
  commentaire TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_avis_membre_evenement (membre_id, evenement_id),
  KEY idx_avis_evenement (evenement_id),
  CONSTRAINT fk_avis_evenements_evenement
    FOREIGN KEY (evenement_id) REFERENCES evenement (id) ON DELETE CASCADE,
  CONSTRAINT fk_avis_evenements_membre
    FOREIGN KEY (membre_id) REFERENCES membre (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;