<?php

require_once __DIR__ . '/../core/Database.php';

class Activite {
    public static function getAll() {
        $db = Database::getConnection();
        // On récupère aussi les infos du profil lié
        $sql = "SELECT a.*, p.nom as profil_nom, p.role as profil_role, p.fonction as profil_fonction, p.matricule as profil_matricule, p.image as profil_image 
                FROM activites a 
                LEFT JOIN profils p ON a.profil_id = p.id 
                ORDER BY a.created_at DESC";
        $stmt = $db->query($sql);
        $results = $stmt->fetchAll();
        
        return array_map([self::class, 'formatActivite'], $results);
    }

    public static function findById(int $id) {
        $db = Database::getConnection();
        $sql = "SELECT a.*, p.nom as profil_nom, p.role as profil_role, p.fonction as profil_fonction, p.matricule as profil_matricule, p.image as profil_image 
                FROM activites a 
                LEFT JOIN profils p ON a.profil_id = p.id 
                WHERE a.id = ?";
        $stmt = $db->prepare($sql);
        $stmt->execute([$id]);
        $result = $stmt->fetch();
        
        return $result ? self::formatActivite($result) : null;
    }

    public static function search(string $keyword) {
        $db = Database::getConnection();
        $keyword = "%$keyword%";
        $sql = "SELECT a.*, p.nom as profil_nom, p.role as profil_role, p.fonction as profil_fonction, p.matricule as profil_matricule, p.image as profil_image 
                FROM activites a 
                LEFT JOIN profils p ON a.profil_id = p.id 
                WHERE a.nom_activite LIKE ? OR a.responsable LIKE ? OR a.statut LIKE ?
                ORDER BY a.created_at DESC";
        $stmt = $db->prepare($sql);
        $stmt->execute([$keyword, $keyword, $keyword]);
        $results = $stmt->fetchAll();
        
        return array_map([self::class, 'formatActivite'], $results);
    }

    public static function create(array $data) {
        $db = Database::getConnection();
        $sql = "INSERT INTO activites (nom_activite, statut, responsable, participants, commentaire, date_debut, date_fin, profil_id) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
        
        $stmt = $db->prepare($sql);
        $stmt->execute([
            $data['nom_activite'],
            $data['statut'],
            $data['responsable'],
            json_encode($data['participants'] ?? []),
            $data['commentaire'] ?? null,
            $data['date_debut'],
            $data['date_fin'],
            $data['profil_id']
        ]);
        
        return self::findById($db->lastInsertId());
    }

    public static function update(int $id, array $data) {
        $db = Database::getConnection();
        $sql = "UPDATE activites SET nom_activite = ?, statut = ?, responsable = ?, participants = ?, commentaire = ?, date_debut = ?, date_fin = ?, profil_id = ? 
                WHERE id = ?";
        
        $stmt = $db->prepare($sql);
        $stmt->execute([
            $data['nom_activite'],
            $data['statut'],
            $data['responsable'],
            json_encode($data['participants'] ?? []),
            $data['commentaire'] ?? null,
            $data['date_debut'],
            $data['date_fin'],
            $data['profil_id'],
            $id
        ]);
        
        return self::findById($id);
    }

    public static function delete(int $id) {
        $db = Database::getConnection();
        $stmt = $db->prepare("DELETE FROM activites WHERE id = ?");
        return $stmt->execute([$id]);
    }

    private static function formatActivite(array $row): array {
        $activite = $row;
        // Décoder les participants
        $activite['participants'] = json_decode($row['participants'] ?? '[]', true);
        
        // Formater le profil imbriqué
        if (isset($row['profil_id'])) {
            $activite['profil'] = [
                'id' => (int)$row['profil_id'],
                'matricule' => $row['profil_matricule'],
                'nom' => $row['profil_nom'],
                'role' => $row['profil_role'],
                'fonction' => $row['profil_fonction'],
                'image' => $row['profil_image']
            ];
        } else {
            $activite['profil'] = null;
        }

        // Nettoyer les colonnes temporaires
        unset($activite['profil_nom'], $activite['profil_role'], $activite['profil_fonction'], $activite['profil_matricule'], $activite['profil_image']);
        
        return $activite;
    }
}
