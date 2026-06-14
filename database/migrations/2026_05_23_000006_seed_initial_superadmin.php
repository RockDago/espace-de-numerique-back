<?php

return new class extends Migration {
    public function up(PDO $db): void {
        // Identifiant initial: matricule 999999 / mot de passe temporaire ChangeMe123!
        // Le mot de passe est hashe avec password_hash et doit etre change immediatement apres installation.
        $superadminWhere = ["LOWER(TRIM(role)) = 'superadmin'"];
        if ($this->columnExists('profils', 'role_normalized')) {
            $superadminWhere[] = "role_normalized = 'superadmin'";
        }

        $stmt = $db->prepare("SELECT id FROM profils WHERE " . implode(' OR ', $superadminWhere) . " LIMIT 1");
        $stmt->execute();
        $existingId = $stmt->fetchColumn();

        if ($existingId) {
            $fields = ['role = ?', 'direction_id = NULL', 'compte_actif = 1'];
            $params = ['superadmin'];

            if ($this->columnExists('profils', 'role_normalized')) {
                $fields[] = 'role_normalized = ?';
                $params[] = 'superadmin';
            }

            $params[] = (int)$existingId;
            $update = $db->prepare("UPDATE profils SET " . implode(', ', $fields) . " WHERE id = ?");
            $update->execute($params);
            return;
        }

        $fields = [
            'matricule' => '999999',
            'mot_de_passe' => password_hash('ChangeMe123!', PASSWORD_BCRYPT),
            'nom' => 'Super Admin',
            'role' => 'superadmin',
            'fonction' => 'Super administrateur systeme',
            'telephone' => '0349999999',
            'image' => null,
            'compte_actif' => 1,
            'direction_id' => null,
            'created_by' => null,
        ];

        foreach (['role_normalized' => 'superadmin', 'prenom' => 'Admin', 'email' => 'superadmin@etn.local'] as $column => $value) {
            if ($this->columnExists('profils', $column)) {
                $fields[$column] = $value;
            }
        }

        $columns = array_keys($fields);
        $insert = $db->prepare(
            "INSERT INTO profils (`" . implode('`, `', $columns) . "`) VALUES (" . implode(', ', array_fill(0, count($columns), '?')) . ")"
        );
        $insert->execute(array_values($fields));
    }

    public function down(PDO $db): void {
        // Ne supprime pas automatiquement le superadmin pour eviter de verrouiller l'administration.
    }
};
