<?php
// ============================================================
//  API : Rendez-vous
//  GET    /api/rdv.php?action=liste&patient_id=X
//  GET    /api/rdv.php?action=creneaux&medecin_id=X&date=YYYY-MM-DD
//  POST   /api/rdv.php?action=creer
//  POST   /api/rdv.php?action=confirmer&id=X
//  POST   /api/rdv.php?action=annuler&id=X
//  GET    /api/rdv.php?action=stats&medecin_id=X
// ============================================================
require_once __DIR__ . '/../includes/helpers.php';

startSession();
if (!isLoggedIn()) { jsonError('Non authentifié.', 401); }

$action = $_GET['action'] ?? '';
$input  = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$pdo    = getDB();
$user   = getSessionUser();

switch ($action) {

    // ── LISTE DES RDV ─────────────────────────────────────────
    case 'liste':
        $role = $user['role'];
        if ($role === 'patient') {
            $stmt = $pdo->prepare("
                SELECT r.*,
                       u.prenom AS med_prenom, u.nom AS med_nom,
                       s.nom AS specialite,
                       m.cabinet_ville, m.tarif_consultation, m.teleconsultation
                FROM rendez_vous r
                JOIN medecins m     ON m.id = r.medecin_id
                JOIN utilisateurs u ON u.id = m.utilisateur_id
                JOIN specialites s  ON s.id = m.specialite_id
                WHERE r.patient_id = ?
                ORDER BY r.date_rdv DESC, r.heure_rdv DESC
            ");
            $stmt->execute([$user['id']]);

        } elseif ($role === 'medecin') {
            $medicinId = $user['medecin_id'] ?? 0;
            $filtre    = $_GET['statut'] ?? '';
            $date      = $_GET['date']   ?? '';
            $sql = "
                SELECT r.*,
                       u.prenom AS pat_prenom, u.nom AS pat_nom,
                       u.telephone AS pat_tel
                FROM rendez_vous r
                JOIN utilisateurs u ON u.id = r.patient_id
                WHERE r.medecin_id = ?
            ";
            $params = [$medicinId];
            if ($filtre) { $sql .= " AND r.statut = ?"; $params[] = $filtre; }
            if ($date)   { $sql .= " AND r.date_rdv = ?"; $params[] = $date; }
            $sql .= " ORDER BY r.date_rdv ASC, r.heure_rdv ASC";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);

        } else { // admin
            $stmt = $pdo->prepare("
                SELECT r.*,
                       up.prenom AS pat_prenom, up.nom AS pat_nom,
                       um.prenom AS med_prenom, um.nom AS med_nom,
                       s.nom AS specialite
                FROM rendez_vous r
                JOIN utilisateurs up ON up.id = r.patient_id
                JOIN medecins m      ON m.id  = r.medecin_id
                JOIN utilisateurs um ON um.id = m.utilisateur_id
                JOIN specialites s   ON s.id  = m.specialite_id
                ORDER BY r.date_rdv DESC
                LIMIT 100
            ");
            $stmt->execute();
        }

        jsonSuccess('OK', ['rdv' => $stmt->fetchAll()]);
        break;

    // ── CRÉNEAUX DISPONIBLES ──────────────────────────────────
    case 'creneaux':
        $medecinId = (int)($_GET['medecin_id'] ?? 0);
        $date      = $_GET['date'] ?? '';

        if (!$medecinId || !$date) { jsonError('medecin_id et date requis.'); }

        $dt         = new DateTime($date);
        $jourSemaine = (int)$dt->format('N'); // 1=Lun ... 7=Dim

        // Récupérer plages horaires du médecin pour ce jour
        $stmt = $pdo->prepare("
            SELECT heure_debut, heure_fin, duree_rdv
            FROM disponibilites
            WHERE medecin_id = ? AND jour_semaine = ? AND actif = 1
        ");
        $stmt->execute([$medecinId, $jourSemaine]);
        $plages = $stmt->fetchAll();

        if (!$plages) { jsonSuccess('Aucune disponibilité.', ['creneaux' => []]); }

        // Récupérer RDV déjà pris ce jour
        $stmt2 = $pdo->prepare("
            SELECT heure_rdv FROM rendez_vous
            WHERE medecin_id = ? AND date_rdv = ?
            AND statut NOT IN ('annule','absent')
        ");
        $stmt2->execute([$medecinId, $date]);
        $pris = array_column($stmt2->fetchAll(), 'heure_rdv');

        // Générer tous les créneaux
        $creneaux = [];
        foreach ($plages as $plage) {
            $debut = new DateTime($plage['heure_debut']);
            $fin   = new DateTime($plage['heure_fin']);
            $duree = (int)$plage['duree_rdv'];
            while ($debut < $fin) {
                $heure = $debut->format('H:i:s');
                $creneaux[] = [
                    'heure'       => substr($heure, 0, 5),
                    'disponible'  => !in_array($heure, $pris),
                ];
                $debut->modify("+{$duree} minutes");
            }
        }

        jsonSuccess('OK', ['creneaux' => $creneaux, 'date' => $date]);
        break;

    // ── CRÉER UN RDV ─────────────────────────────────────────
    case 'creer':
        $medecinId = (int)($input['medecin_id'] ?? 0);
        $date      = sanitize($input['date_rdv'] ?? '');
        $heure     = sanitize($input['heure_rdv'] ?? '');
        $type      = sanitize($input['type_rdv']  ?? 'presentiel');
        $motif     = sanitize($input['motif']     ?? '');

        if (!$medecinId || !$date || !$heure) {
            jsonError('medecin_id, date_rdv et heure_rdv sont requis.');
        }

        // Vérifier disponibilité (anti double-réservation)
        $check = $pdo->prepare("
            SELECT id FROM rendez_vous
            WHERE medecin_id = ? AND date_rdv = ? AND heure_rdv = ?
            AND statut NOT IN ('annule','absent')
        ");
        $check->execute([$medecinId, $date, $heure]);
        if ($check->fetch()) { jsonError('Ce créneau est déjà pris. Choisissez un autre.'); }

        // Créer le RDV
        $stmt = $pdo->prepare("
            INSERT INTO rendez_vous (patient_id, medecin_id, date_rdv, heure_rdv, type_rdv, motif, statut)
            VALUES (?, ?, ?, ?, ?, ?, 'en_attente')
        ");
        $stmt->execute([$user['id'], $medecinId, $date, $heure . ':00', $type, $motif]);
        $rdvId = (int)$pdo->lastInsertId();

        // Notifier le médecin
        $med = $pdo->prepare("
            SELECT u.id, u.prenom, u.nom
            FROM medecins m JOIN utilisateurs u ON u.id = m.utilisateur_id
            WHERE m.id = ?
        ")->execute([$medecinId]);
        $medData = $pdo->prepare("
            SELECT u.id FROM medecins m JOIN utilisateurs u ON u.id = m.utilisateur_id WHERE m.id = ?
        ");
        $medData->execute([$medecinId]);
        $medUser = $medData->fetch();
        if ($medUser) {
            creerNotification($medUser['id'], 'rdv_confirme',
                'Nouvelle demande de RDV',
                "{$user['prenom']} {$user['nom']} demande un RDV le " . formatDate($date) . " à " . formatHeure($heure)
            );
        }

        jsonSuccess('Rendez-vous créé avec succès. En attente de confirmation du médecin.', [
            'rdv_id' => $rdvId
        ]);
        break;

    // ── CONFIRMER UN RDV (médecin / admin) ───────────────────
    case 'confirmer':
        $rdvId = (int)($_GET['id'] ?? $input['id'] ?? 0);
        if (!$rdvId) { jsonError('ID rendez-vous requis.'); }

        // Vérifier que le médecin est bien propriétaire
        if ($user['role'] === 'medecin') {
            $check = $pdo->prepare("
                SELECT r.id, r.patient_id, r.date_rdv, r.heure_rdv,
                       u.prenom, u.nom
                FROM rendez_vous r JOIN utilisateurs u ON u.id = r.patient_id
                WHERE r.id = ? AND r.medecin_id = ?
            ");
            $check->execute([$rdvId, $user['medecin_id']]);
        } else {
            $check = $pdo->prepare("
                SELECT r.id, r.patient_id, r.date_rdv, r.heure_rdv,
                       u.prenom, u.nom
                FROM rendez_vous r JOIN utilisateurs u ON u.id = r.patient_id
                WHERE r.id = ?
            ");
            $check->execute([$rdvId]);
        }
        $rdv = $check->fetch();
        if (!$rdv) { jsonError('Rendez-vous introuvable ou accès interdit.', 403); }

        $pdo->prepare("UPDATE rendez_vous SET statut='confirme' WHERE id = ?")
            ->execute([$rdvId]);

        // Notifier patient
        creerNotification($rdv['patient_id'], 'rdv_confirme',
            'RDV confirmé',
            "Votre rendez-vous du " . formatDate($rdv['date_rdv']) . " à " . formatHeure($rdv['heure_rdv']) . " est confirmé."
        );

        jsonSuccess('Rendez-vous confirmé.');
        break;

    // ── ANNULER UN RDV ────────────────────────────────────────
    case 'annuler':
        $rdvId  = (int)($_GET['id'] ?? $input['id'] ?? 0);
        $motif  = sanitize($input['motif_annulation'] ?? '');
        if (!$rdvId) { jsonError('ID rendez-vous requis.'); }

        $stmt = $pdo->prepare("
            SELECT r.*, u.prenom, u.nom, mu.id AS med_user_id
            FROM rendez_vous r
            JOIN utilisateurs u  ON u.id  = r.patient_id
            JOIN medecins m      ON m.id  = r.medecin_id
            JOIN utilisateurs mu ON mu.id = m.utilisateur_id
            WHERE r.id = ?
        ");
        $stmt->execute([$rdvId]);
        $rdv = $stmt->fetch();
        if (!$rdv) { jsonError('Rendez-vous introuvable.', 404); }

        // Vérifier autorisation
        $canCancel = ($user['role'] === 'admin')
            || ($user['role'] === 'patient' && $rdv['patient_id'] === $user['id'])
            || ($user['role'] === 'medecin' && $rdv['med_user_id'] === $user['id']);
        if (!$canCancel) { jsonError('Accès interdit.', 403); }

        $annulePar = $user['role'];
        $pdo->prepare("
            UPDATE rendez_vous
            SET statut='annule', annule_par=?, motif_annulation=?
            WHERE id=?
        ")->execute([$annulePar, $motif, $rdvId]);

        // Notifier l'autre partie
        $notifUserId = ($user['role'] === 'patient') ? $rdv['med_user_id'] : $rdv['patient_id'];
        creerNotification($notifUserId, 'rdv_annule',
            'RDV annulé',
            "Le rendez-vous du " . formatDate($rdv['date_rdv']) . " a été annulé."
        );

        jsonSuccess('Rendez-vous annulé.');
        break;

    // ── STATS MÉDECIN ─────────────────────────────────────────
    case 'stats':
        if (!in_array($user['role'], ['medecin', 'admin'])) {
            jsonError('Accès interdit.', 403);
        }
        $medId = $user['role'] === 'medecin'
            ? ($user['medecin_id'] ?? 0)
            : (int)($_GET['medecin_id'] ?? 0);

        $stats = [];

        $queries = [
            'total_rdv'     => "SELECT COUNT(*) FROM rendez_vous WHERE medecin_id = ?",
            'rdv_confirmes' => "SELECT COUNT(*) FROM rendez_vous WHERE medecin_id = ? AND statut = 'confirme'",
            'rdv_annules'   => "SELECT COUNT(*) FROM rendez_vous WHERE medecin_id = ? AND statut = 'annule'",
            'rdv_aujourd_hui' => "SELECT COUNT(*) FROM rendez_vous WHERE medecin_id = ? AND date_rdv = CURDATE()",
            'rdv_semaine'   => "SELECT COUNT(*) FROM rendez_vous WHERE medecin_id = ? AND date_rdv BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)",
            'rdv_en_attente' => "SELECT COUNT(*) FROM rendez_vous WHERE medecin_id = ? AND statut = 'en_attente'",
        ];

        foreach ($queries as $key => $sql) {
            $s = $pdo->prepare($sql);
            $s->execute([$medId]);
            $stats[$key] = (int)$s->fetchColumn();
        }

        // Taux présence
        if ($stats['total_rdv'] > 0) {
            $absent = $pdo->prepare("SELECT COUNT(*) FROM rendez_vous WHERE medecin_id = ? AND statut = 'absent'");
            $absent->execute([$medId]);
            $stats['taux_presence'] = round((1 - $absent->fetchColumn() / $stats['total_rdv']) * 100, 1);
        } else {
            $stats['taux_presence'] = 100;
        }

        jsonSuccess('OK', ['stats' => $stats]);
        break;

    default:
        jsonError('Action invalide.', 400);
}