<?php

require_once __DIR__ . '/../core/Database.php';

class User {
    public static function findById(int $id) {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT id, matricule, nom, role, fonction, telephone, image, compte_actif FROM profils WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch();
    }

    public static function findByMatricule(string $matricule) {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT * FROM profils WHERE matricule = ?");
        $stmt->execute([$matricule]);
        return $stmt->fetch();
    }

    public static function getAll() {
        $db = Database::getConnection();
        $stmt = $db->query("SELECT id, matricule, nom, role, fonction, telephone, image, compte_actif FROM profils ORDER BY created_at DESC");
        return $stmt->fetchAll();
    }

    public static function create(array $data) {
        $db = Database::getConnection();
        $sql = "INSERT INTO profils (matricule, mot_de_passe, nom, role, fonction, telephone, image, compte_actif) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
        
        $stmt = $db->prepare($sql);
        $stmt->execute([
            $data['matricule'],
            password_hash($data['mot_de_passe'], PASSWORD_BCRYPT),
            $data['nom'],
            $data['role'],
            $data['fonction'],
            $data['telephone'] ?? null,
            $data['image'] ?? null,
            1 // compte_actif par défaut
        ]);
        
        return self::findById($db->lastInsertId());
    }

    public static function update(int $id, array $data) {
        $db = Database::getConnection();
        $fields = [];
        $params = [];

        $allowedFields = ['matricule', 'nom', 'role', 'fonction', 'telephone', 'image'];
        foreach ($allowedFields as $field) {
            if (isset($data[$field])) {
                $fields[] = "$field = ?";
                $params[] = $data[$field];
            }
        }

        if (isset($data['mot_de_passe']) && !empty($data['mot_de_passe'])) {
            $fields[] = "mot_de_passe = ?";
            $params[] = password_hash($data['mot_de_passe'], PASSWORD_BCRYPT);
        }

        if (empty($fields)) return false;

        $params[] = $id;
        $sql = "UPDATE profils SET " . implode(', ', $fields) . " WHERE id = ?";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);

        return self::findById($id);
    }

    public static function delete(int $id) {
        $db = Database::getConnection();
        $stmt = $db->prepare("DELETE FROM profils WHERE id = ?");
        return $stmt->execute([$id]);
    }

    public static function toggleStatus(int $id) {
        $db = Database::getConnection();
        $stmt = $db->prepare("UPDATE profils SET compte_actif = NOT compte_actif WHERE id = ?");
        $stmt->execute([$id]);
        
        $user = self::findById($id);
        return $user['compte_actif'];
    }

    public static function resetPassword(int $id, string $newPassword) {
        $db = Database::getConnection();
        $stmt = $db->prepare("UPDATE profils SET mot_de_passe = ? WHERE id = ?");
        return $stmt->execute([password_hash($newPassword, PASSWORD_BCRYPT), $id]);
    }
}
