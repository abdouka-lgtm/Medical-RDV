-- ============================================================
--  Medical_RDV Sénégal — Base de données complète
--  MySQL 5.7+ / MariaDB 10.3+
--  Encodage : UTF-8 Unicode (utf8mb4)
-- ============================================================

CREATE DATABASE IF NOT EXISTS medical_rdv
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE medical_rdv;

-- ============================================================
-- TABLE : utilisateurs
-- ============================================================
CREATE TABLE IF NOT EXISTS utilisateurs (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  prenom        VARCHAR(80)  NOT NULL,
  nom           VARCHAR(80)  NOT NULL,
  email         VARCHAR(150) NOT NULL UNIQUE,
  telephone     VARCHAR(20),
  mot_de_passe  VARCHAR(255) NOT NULL,          -- bcrypt hash
  role          ENUM('patient','medecin','admin') NOT NULL DEFAULT 'patient',
  statut        ENUM('actif','en_attente','suspendu') NOT NULL DEFAULT 'en_attente',
  date_naissance DATE,
  sexe          ENUM('M','F','autre'),
  adresse       VARCHAR(255),
  ville         VARCHAR(100),
  photo_url     VARCHAR(255),
  token_verify  VARCHAR(100),
  date_creation DATETIME DEFAULT CURRENT_TIMESTAMP,
  derniere_connexion DATETIME,
  INDEX idx_email  (email),
  INDEX idx_role   (role),
  INDEX idx_statut (statut)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE : specialites
-- ============================================================
CREATE TABLE IF NOT EXISTS specialites (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  nom           VARCHAR(100) NOT NULL UNIQUE,
  description   TEXT,
  icone         VARCHAR(10),
  actif         TINYINT(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE : medecins (profil étendu)
-- ============================================================
CREATE TABLE IF NOT EXISTS medecins (
  id               INT AUTO_INCREMENT PRIMARY KEY,
  utilisateur_id   INT NOT NULL UNIQUE,
  specialite_id    INT NOT NULL,
  numero_ordre     VARCHAR(50),               -- numéro RPPS / ordre médecins SN
  biographie       TEXT,
  experience_annees INT DEFAULT 0,
  tarif_consultation INT NOT NULL DEFAULT 15000,  -- en FCFA
  secteur          ENUM('conventionné','clinique_privée','cabinet_libéral') DEFAULT 'cabinet_libéral',
  teleconsultation TINYINT(1) DEFAULT 0,
  langues          VARCHAR(200) DEFAULT 'Wolof, Français',
  note_moyenne     DECIMAL(3,2) DEFAULT 0.00,
  nb_avis          INT DEFAULT 0,
  cabinet_adresse  VARCHAR(255),
  cabinet_ville    VARCHAR(100),
  cabinet_lat      DECIMAL(10,8),
  cabinet_lng      DECIMAL(11,8),
  date_creation    DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
  FOREIGN KEY (specialite_id)  REFERENCES specialites(id),
  INDEX idx_specialite (specialite_id),
  INDEX idx_ville      (cabinet_ville),
  INDEX idx_note       (note_moyenne)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE : disponibilites (créneaux récurrents du médecin)
-- ============================================================
CREATE TABLE IF NOT EXISTS disponibilites (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  medecin_id   INT NOT NULL,
  jour_semaine TINYINT NOT NULL,    -- 1=Lun 2=Mar ... 7=Dim
  heure_debut  TIME NOT NULL,
  heure_fin    TIME NOT NULL,
  duree_rdv    INT DEFAULT 30,      -- durée en minutes
  actif        TINYINT(1) DEFAULT 1,
  FOREIGN KEY (medecin_id) REFERENCES medecins(id) ON DELETE CASCADE,
  INDEX idx_medecin_jour (medecin_id, jour_semaine)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE : absences (congés, indisponibilités ponctuelles)
-- ============================================================
CREATE TABLE IF NOT EXISTS absences (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  medecin_id   INT NOT NULL,
  date_debut   DATE NOT NULL,
  date_fin     DATE NOT NULL,
  motif        VARCHAR(200),
  FOREIGN KEY (medecin_id) REFERENCES medecins(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE : rendez_vous
-- ============================================================
CREATE TABLE IF NOT EXISTS rendez_vous (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  patient_id      INT NOT NULL,
  medecin_id      INT NOT NULL,
  date_rdv        DATE NOT NULL,
  heure_rdv       TIME NOT NULL,
  duree           INT DEFAULT 30,
  type_rdv        ENUM('presentiel','teleconsultation') DEFAULT 'presentiel',
  motif           TEXT,
  statut          ENUM('en_attente','confirme','annule','termine','absent') DEFAULT 'en_attente',
  note_patient    TEXT,
  annule_par      ENUM('patient','medecin','admin'),
  motif_annulation VARCHAR(255),
  rappel_envoye   TINYINT(1) DEFAULT 0,
  date_creation   DATETIME DEFAULT CURRENT_TIMESTAMP,
  date_modification DATETIME ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (patient_id)  REFERENCES utilisateurs(id) ON DELETE CASCADE,
  FOREIGN KEY (medecin_id)  REFERENCES medecins(id) ON DELETE CASCADE,
  INDEX idx_patient    (patient_id),
  INDEX idx_medecin    (medecin_id),
  INDEX idx_date       (date_rdv),
  INDEX idx_statut     (statut),
  UNIQUE KEY unique_creneau (medecin_id, date_rdv, heure_rdv)  -- anti double-réservation
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE : consultations (compte-rendu après RDV)
-- ============================================================
CREATE TABLE IF NOT EXISTS consultations (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  rdv_id         INT NOT NULL UNIQUE,
  diagnostic     TEXT,
  traitement     TEXT,
  notes_medecin  TEXT,
  prochain_rdv   DATE,
  date_creation  DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (rdv_id) REFERENCES rendez_vous(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE : ordonnances
-- ============================================================
CREATE TABLE IF NOT EXISTS ordonnances (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  consultation_id INT NOT NULL,
  contenu         TEXT NOT NULL,
  date_emission   DATE NOT NULL,
  date_validite   DATE,
  FOREIGN KEY (consultation_id) REFERENCES consultations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE : avis_patients
-- ============================================================
CREATE TABLE IF NOT EXISTS avis_patients (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  patient_id   INT NOT NULL,
  medecin_id   INT NOT NULL,
  rdv_id       INT,
  note         TINYINT NOT NULL CHECK (note BETWEEN 1 AND 5),
  commentaire  TEXT,
  date_avis    DATETIME DEFAULT CURRENT_TIMESTAMP,
  approuve     TINYINT(1) DEFAULT 0,
  FOREIGN KEY (patient_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
  FOREIGN KEY (medecin_id) REFERENCES medecins(id)     ON DELETE CASCADE,
  FOREIGN KEY (rdv_id)     REFERENCES rendez_vous(id)  ON DELETE SET NULL,
  UNIQUE KEY unique_avis (patient_id, rdv_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE : notifications
-- ============================================================
CREATE TABLE IF NOT EXISTS notifications (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  utilisateur_id INT NOT NULL,
  type         ENUM('rdv_confirme','rdv_annule','rappel','nouveau_avis','message') NOT NULL,
  titre        VARCHAR(200) NOT NULL,
  message      TEXT NOT NULL,
  lu           TINYINT(1) DEFAULT 0,
  date_creation DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
  INDEX idx_user_lu (utilisateur_id, lu)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE : messages (messagerie interne)
-- ============================================================
CREATE TABLE IF NOT EXISTS messages (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  expediteur_id  INT NOT NULL,
  destinataire_id INT NOT NULL,
  sujet        VARCHAR(200),
  contenu      TEXT NOT NULL,
  lu           TINYINT(1) DEFAULT 0,
  date_envoi   DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (expediteur_id)   REFERENCES utilisateurs(id) ON DELETE CASCADE,
  FOREIGN KEY (destinataire_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- DONNÉES INITIALES : Spécialités
-- ============================================================
INSERT INTO specialites (nom, description, icone) VALUES
('Cardiologie',       'Maladies du cœur et des vaisseaux',        '❤️'),
('Dermatologie',      'Maladies de la peau',                       '🧴'),
('Pédiatrie',         'Médecine de l\'enfant',                     '👶'),
('Ophtalmologie',     'Maladies des yeux',                         '👁️'),
('Neurologie',        'Maladies du système nerveux',               '🧠'),
('Orthopédie',        'Maladies des os et articulations',          '🦴'),
('Gynécologie',       'Santé féminine',                            '🌸'),
('Médecine générale', 'Médecine de premier recours',               '🩺'),
('Psychiatrie',       'Santé mentale',                             '💭'),
('Radiologie',        'Imagerie médicale',                         '📷');

-- ============================================================
-- DONNÉES INITIALES : Compte Admin
-- mot de passe : Admin@2025 (bcrypt)
-- ============================================================
INSERT INTO utilisateurs (prenom, nom, email, telephone, mot_de_passe, role, statut, ville) VALUES
('Admin', 'Système', 'admin@medical-rdv.sn', '+221 33 000 00 00',
 '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', -- password: Admin@2025
 'admin', 'actif', 'Dakar');

-- ============================================================
-- DONNÉES INITIALES : Médecins de démonstration
-- mot de passe : Medecin@2025 (même hash bcrypt)
-- ============================================================
INSERT INTO utilisateurs (prenom, nom, email, telephone, mot_de_passe, role, statut, ville) VALUES
('Mamadou',   'Diallo',  'mdiallo@clinique-dakar.sn',      '+221 77 100 00 01', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'medecin', 'actif', 'Dakar'),
('Fatou',     'Ndiaye',  'fndiaye@dermo-thies.sn',         '+221 77 100 00 02', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'medecin', 'actif', 'Thiès'),
('Ibrahima',  'Sow',     'isow@cardio-ziguinchor.sn',      '+221 77 100 00 03', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'medecin', 'actif', 'Ziguinchor'),
('Aïssatou',  'Diop',    'adiop@pediatrie-dakar.sn',       '+221 77 100 00 04', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'medecin', 'actif', 'Dakar'),
('Moussa',    'Sarr',    'msarr@ophtalmo-mbour.sn',        '+221 77 100 00 05', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'medecin', 'actif', 'Mbour'),
('Mariama',   'Ba',      'mba@gyneco-dakar.sn',             '+221 77 100 00 06', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'medecin', 'actif', 'Dakar'),
('Cheikh',    'Fall',    'cfall@neuro-kaolack.sn',         '+221 77 100 00 07', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'medecin', 'actif', 'Kaolack'),
('Rokhaya',   'Gueye',   'rgueye@medgen-saintlouis.sn',    '+221 77 100 00 08', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'medecin', 'actif', 'Saint-Louis');

-- Profils médecins
INSERT INTO medecins (utilisateur_id, specialite_id, numero_ordre, biographie, experience_annees, tarif_consultation, secteur, teleconsultation, langues, cabinet_adresse, cabinet_ville) VALUES
(2, 1, 'OM-SN-0001', 'Cardiologue au CHU Le Dantec depuis 15 ans, spécialisé insuffisance cardiaque.',       15, 15000, 'clinique_privée',  1, 'Wolof, Français',         'Rue Carnot, Plateau',  'Dakar'),
(3, 2, 'OM-SN-0002', 'Dermatologue à Thiès, traitement acné, eczéma, maladies tropicales de la peau.',      10, 12000, 'cabinet_libéral',  0, 'Wolof, Français',         'Avenue Lamine Guèye',  'Thiès'),
(4, 1, 'OM-SN-0003', 'Cardiologue au CHR de Ziguinchor, spécialiste des cardiopathies rhumatismales.',      12, 18000, 'clinique_privée',  1, 'Wolof, Français, Diola',  'Quartier Boucotte',    'Ziguinchor'),
(5, 3, 'OM-SN-0004', 'Pédiatre aux Almadies, spécialiste nutrition infantile et maladies tropicales.',      8,  10000, 'clinique_privée',  1, 'Wolof, Français',         'Almadies Résidence',   'Dakar'),
(6, 4, 'OM-SN-0005', 'Ophtalmologue à Mbour, chirurgie cataracte et glaucome.',                              9,  20000, 'cabinet_libéral',  0, 'Wolof, Français, Sérère', 'Centre médical Mbour', 'Mbour'),
(7, 7, 'OM-SN-0006', 'Gynécologue-obstétricienne à Mermoz, suivi grossesse et contraception.',              11, 14000, 'clinique_privée',  1, 'Wolof, Français',         'Clinique Mermoz',      'Dakar'),
(8, 5, 'OM-SN-0007', 'Neurologue au CHR de Kaolack, épilepsie et AVC.',                                    13, 17000, 'cabinet_libéral',  0, 'Wolof, Français',         'Quartier Médina',      'Kaolack'),
(9, 8, 'OM-SN-0008', 'Médecin généraliste à Saint-Louis, suivi maladies chroniques diabète/HTA.',           7,  8000,  'conventionné',     1, 'Wolof, Français, Pulaar', 'Rue Khalifa Ababacar', 'Saint-Louis');

-- Disponibilités (Lun-Ven 08:00-17:00 pour chaque médecin)
INSERT INTO disponibilites (medecin_id, jour_semaine, heure_debut, heure_fin, duree_rdv) VALUES
(1,1,'08:00','13:00',30),(1,2,'08:00','13:00',30),(1,3,'08:00','13:00',30),(1,4,'08:00','13:00',30),(1,5,'08:00','12:00',30),
(1,1,'15:00','18:00',30),(1,2,'15:00','18:00',30),(1,3,'15:00','18:00',30),(1,4,'15:00','18:00',30),
(2,1,'09:00','13:00',30),(2,2,'09:00','13:00',30),(2,4,'09:00','13:00',30),(2,5,'09:00','12:00',30),
(3,1,'08:00','12:00',30),(3,2,'08:00','12:00',30),(3,3,'08:00','12:00',30),(3,4,'08:00','12:00',30),(3,5,'08:00','12:00',30),
(4,1,'08:00','17:00',30),(4,2,'08:00','17:00',30),(4,3,'08:00','17:00',30),(4,4,'08:00','17:00',30),(4,5,'08:00','12:00',30),
(5,1,'09:00','13:00',30),(5,3,'09:00','13:00',30),(5,5,'09:00','12:00',30),
(6,1,'08:00','12:00',30),(6,2,'08:00','12:00',30),(6,3,'08:00','12:00',30),(6,4,'08:00','12:00',30),(6,5,'08:00','12:00',30),
(7,2,'08:00','12:00',30),(7,4,'08:00','12:00',30),(7,5,'08:00','12:00',30),
(8,1,'08:00','17:00',30),(8,2,'08:00','17:00',30),(8,3,'08:00','17:00',30),(8,4,'08:00','17:00',30),(8,5,'08:00','17:00',30);

-- Patients de démonstration (mot de passe : Patient@2025)
INSERT INTO utilisateurs (prenom, nom, email, telephone, mot_de_passe, role, statut, ville, date_naissance, sexe) VALUES
('Aminata',     'Diallo',  'aminata.d@email.sn',    '+221 77 200 00 01', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'patient', 'actif', 'Dakar',       '1990-03-15', 'F'),
('Mouhamadou',  'Lô',      'mlô@gmail.com',          '+221 77 200 00 02', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'patient', 'actif', 'Thiès',       '1985-07-22', 'M'),
('Serigne',     'Mbaye',   'smbaye@outlook.com',     '+221 77 200 00 03', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'patient', 'actif', 'Dakar',       '1998-11-08', 'M'),
('Khady',       'Seck',    'kseck@email.sn',         '+221 77 200 00 04', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'patient', 'actif', 'Saint-Louis', '1992-05-30', 'F'),
('Babacar',     'Niang',   'bniang@outlook.com',     '+221 77 200 00 05', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'patient', 'actif', 'Mbour',       '1988-09-14', 'M');

-- RDV de démonstration
INSERT INTO rendez_vous (patient_id, medecin_id, date_rdv, heure_rdv, type_rdv, motif, statut) VALUES
(10, 1, CURDATE() + INTERVAL 1 DAY,  '09:00', 'presentiel',       'Douleurs thoraciques',           'confirme'),
(10, 2, CURDATE() + INTERVAL 7 DAY,  '10:30', 'presentiel',       'Éruption cutanée',               'en_attente'),
(11, 3, CURDATE() + INTERVAL 3 DAY,  '08:00', 'teleconsultation', 'Suivi tension artérielle',       'confirme'),
(12, 4, CURDATE(),                    '16:00', 'presentiel',       'Vaccination enfant',             'confirme'),
(13, 6, CURDATE() + INTERVAL 14 DAY, '11:00', 'teleconsultation', 'Consultation prénatale',         'en_attente');