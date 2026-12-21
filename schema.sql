-- Schéma de la base de l'application Web HA
-- Compatible MySQL 8.x et MariaDB 10.6+
-- Import : mysql -u root -p < schema.sql

CREATE DATABASE IF NOT EXISTS webapp_ha
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE webapp_ha;

-- Images affichées par le carrousel (les fichiers sont sur le partage NFS)
CREATE TABLE IF NOT EXISTS images (
  id               INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  nom_fichier      VARCHAR(255)  NOT NULL,
  texte            VARCHAR(255)  NOT NULL,
  ordre_affichage  INT           NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_images_nom_fichier (nom_fichier),
  KEY idx_images_ordre (ordre_affichage)
) ENGINE=InnoDB;

-- Journal des affichages : prouve que la BD est partagée par web1 et web2
CREATE TABLE IF NOT EXISTS logs (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  image_id     INT UNSIGNED    NOT NULL,
  serveur_web  VARCHAR(64)     NOT NULL,
  `timestamp`  TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_logs_timestamp (`timestamp`),
  KEY idx_logs_serveur (serveur_web),
  CONSTRAINT fk_logs_image FOREIGN KEY (image_id)
    REFERENCES images (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Données d'exemple (INSERT IGNORE : le script peut être rejoué sans doublon)
INSERT IGNORE INTO images (nom_fichier, texte, ordre_affichage) VALUES
  ('img1.jpg', 'Good morning',  1),
  ('img2.jpg', 'Bonne journée', 2),
  ('img3.jpg', 'Hello world',   3),
  ('img4.jpg', 'Bonne soirée',  4),
  ('img5.jpg', 'Welcome',       5);
