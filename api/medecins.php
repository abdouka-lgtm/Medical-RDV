<?php
// ============================================================
//  API : Médecins
//  GET /api/medecins.php?action=liste
//  GET /api/medecins.php?action=profil&id=X
//  GET /api/medecins.php?action=avis&medecin_id=X
//  POST /api/medecins.php?action=noter
// ============================================================
require_once __DIR__ . '/../includes/helpers.php';

$action = $_GET['action'] ?? 'liste';
$pdo    = getDB();

switch ($action) {

    // ── LISTE / RECHERCHE ─────────────────────────────────────
    case 'liste':
        $q          = sanitize($_GET['q']           ?? '');
        $ville      = sanitize($_GET['ville']        ?? '');
        $specialite = sanitize($_GET['specialite']   ?? '');
        $tele       = isset($_GET['teleconsultation']) ? 1 : null;
        $noteMin    = (float)($_GET['note_min']      ?? 0);
        $prixMax    = (int)($_GET['prix_max']         ?? 999999);
        $tri        = sanitize($_GET['tri']           ?? 'disponibilite');

        $sql    = "
            SELECT m.id, m.tarif_consultation, m.teleconsultation,
                   m.note_moyenne, m.nb_avis, m.cabinet_ville,
                   m.cabinet_adresse, m.secteur, m.langues, m.experience_annees,
                   u.prenom, u.nom, u.photo_url,
                   s.nom AS specialite, s.icone AS specialite_icone
            FROM medecins m
            JOIN utilisateurs u ON u.id = m.utilisateur_id
            JOIN specialites s  ON s.id = m.specialite_id
            WHERE u.statut = 'actif'
        ";
        $params = [];

        if ($q) {
            $sql .= " AND (u.prenom LIKE ? OR u.nom LIKE ? OR s.nom LIKE ?)";
            $like = "%$q%";
            $params = array_merge($params, [$like, $like, $like]);
        }
        if ($ville) {
            $sql .= " AND m.cabinet_ville LIKE ?";
            $params[] = "%$ville%";
        }
        if ($specialite) {
            $sql .= " AND s.nom = ?";
            $params[] = $specialite;
        }
        if ($tele !== null) {
            $sql .= " AND m.teleconsultation = ?";
            $params[] = $tele;
        }
        if ($noteMin > 0) {
            $sql .= " AND m.note_moyenne >= ?";
            $params[] = $noteMin;
        }
        if ($prixMax < 999999) {
            $sql .= " AND m.tarif_consultation <= ?";
            $params[] = $prixMax;
        }

        $sql .= match($tri) {
            'note'       => " ORDER BY m.note_moyenne DESC",
            'prix_asc'   => " ORDER BY m.tarif_consultation ASC",
            'prix_desc'  => " ORDER BY m.tarif_consultation DESC",
            default      => " ORDER BY m.note_moyenne DESC",
        };

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $medecins = $stmt->fetchAll();

        // Ajouter prochain créneau disponible pour chaque médecin
        foreach ($medecins as &$med) {
            $med['prochain_creneau'] = getProchainCreneau($pdo, $med['id']);
        }

        jsonSuccess('OK', [
            'medecins' => $medecins,
            'total'    => count($medecins)
        ]);
        break;

    // ── PROFIL COMPLET ────────────────────────────────────────
    case 'profil':
        $id = (int)($_GET['id'] ?? 0);
        if (!$id) { jsonError('ID médecin requis.'); }

        $stmt = $pdo->prepare("
            SELECT m.*, u.prenom, u.nom, u.email, u.telephone, u.photo_url,
                   s.nom AS specialite, s.icone AS specialite_icone
            FROM medecins m
            JOIN utilisateurs u ON u.id = m.utilisateur_id
            JOIN specialites s  ON s.id = m.specialite_id
            WHERE m.id = ? AND u.statut = 'actif'
        ");
        $stmt->execute([$id]);
        $med = $stmt->fetch();
        if (!$med) { jsonError('Médecin introuvable.', 404); }

        // Disponibilités
        $dispo = $pdo->prepare("
            SELECT jour_semaine, heure_debut, heure_fin, duree_rdv
            FROM disponibilites WHERE medecin_id = ? AND actif = 1
            ORDER BY jour_semaine, heure_debut
        ");
        $dispo->execute([$id]);
        $med['disponibilites'] = $dispo->fetchAll();

        jsonSuccess('OK', ['medecin' => $med]);
        break;

    // ── AVIS ──────────────────────────────────────────────────
    case 'avis':
        $medId = (int)($_GET['medecin_id'] ?? 0);
        if (!$medId) { jsonError('medecin_id requis.'); }

        $stmt = $pdo->prepare("
            SELECT a.note, a.commentaire, a.date_avis,
                   u.prenom, u.nom
            FROM avis_patients a
            JOIN utilisateurs u ON u.id = a.patient_id
            WHERE a.medecin_id = ? AND a.approuve = 1
            ORDER BY a.date_avis DESC
            LIMIT 20
        ");
        $stmt->execute([$medId]);

        $stats = $pdo->prepare("
            SELECT
                COUNT(*) AS total,
                ROUND(AVG(note), 2) AS moyenne,
                SUM(note=5) AS n5, SUM(note=4) AS n4,
                SUM(note=3) AS n3, SUM(note=2) AS n2, SUM(note=1) AS n1
            FROM avis_patients WHERE medecin_id = ? AND approuve = 1
        ");
        $stats->execute([$medId]);

        jsonSuccess('OK', [
            'avis'  => $stmt->fetchAll(),
            'stats' => $stats->fetch()
        ]);
        break;

    // ── NOTER UN MÉDECIN ──────────────────────────────────────
    case 'noter':
        startSession();
        if (!isLoggedIn()) { jsonError('Connectez-vous pour laisser un avis.', 401); }

        $input   = json_decode(file_get_contents('php://input'), true) ?? $_POST;
        $medId   = (int)($input['medecin_id'] ?? 0);
        $rdvId   = (int)($input['rdv_id']     ?? 0) ?: null;
        $note    = (int)($input['note']        ?? 0);
        $comment = sanitize($input['commentaire'] ?? '');
        $user    = getSessionUser();

        if (!$medId || $note < 1 || $note > 5) {
            jsonError('medecin_id et note (1-5) requis.');
        }

        // Un seul avis par RDV
        if ($rdvId) {
            $check = $pdo->prepare("SELECT id FROM avis_patients WHERE rdv_id = ?");
            $check->execute([$rdvId]);
            if ($check->fetch()) { jsonError('Vous avez déjà laissé un avis pour ce rendez-vous.'); }
        }

        $stmt = $pdo->prepare("
            INSERT INTO avis_patients (patient_id, medecin_id, rdv_id, note, commentaire, approuve)
            VALUES (?, ?, ?, ?, ?, 1)
            ON DUPLICATE KEY UPDATE note=VALUES(note), commentaire=VALUES(commentaire)
        ");
        $stmt->execute([$user['id'], $medId, $rdvId, $note, $comment]);

        // Recalculer note moyenne
        $avg = $pdo->prepare("
            SELECT COUNT(*) AS nb, ROUND(AVG(note),2) AS moy
            FROM avis_patients WHERE medecin_id = ? AND approuve = 1
        ");
        $avg->execute([$medId]);
        $data = $avg->fetch();
        $pdo->prepare("UPDATE medecins SET note_moyenne=?, nb_avis=? WHERE id=?")
            ->execute([$data['moy'], $data['nb'], $medId]);

        jsonSuccess('Avis enregistré. Merci !');
        break;

    default:
        jsonError('Action invalide.');
}

// ── Helper : prochain créneau ─────────────────────────────────
function getProchainCreneau(PDO $pdo, int $medId): ?string {
    for ($i = 0; $i <= 14; $i++) {
        $date = (new DateTime("+$i days"))->format('Y-m-d');
        $jour = (int)(new DateTime($date))->format('N');

        $dispo = $pdo->prepare("
            SELECT heure_debut, heure_fin, duree_rdv
            FROM disponibilites
            WHERE medecin_id = ? AND jour_semaine = ? AND actif = 1
            LIMIT 1
        ");
        $dispo->execute([$medId, $jour]);
        $plage = $dispo->fetch();
        if (!$plage) continue;

        $pris = $pdo->prepare("
            SELECT heure_rdv FROM rendez_vous
            WHERE medecin_id = ? AND date_rdv = ?
            AND statut NOT IN ('annule','absent')
        ");
        $pris->execute([$medId, $date]);
        $taken = array_column($pris->fetchAll(), 'heure_rdv');

        $debut = new DateTime($plage['heure_debut']);
        $fin   = new DateTime($plage['heure_fin']);
        $duree = (int)$plage['duree_rdv'];

        while ($debut < $fin) {
            if (!in_array($debut->format('H:i:s'), $taken)) {
                $jours = ['Lun','Mar','Mer','Jeu','Ven','Sam','Dim'];
                $label = $i === 0 ? "Aujourd'hui" : ($i === 1 ? 'Demain' : $jours[$jour-1]);
                return "$label · " . $debut->format('H:i');
            }
            $debut->modify("+{$duree} minutes");
        }
    }
    return null;
}