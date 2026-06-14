<?php

return new class extends Migration {
    public function up(PDO $db): void {
        // Compatibilite avec l'ancien nom de migration.
        // Aucune direction n'est creee automatiquement.
        // Les activites historiques sont rattachees uniquement si leur profil possede deja une direction.
        if ($this->columnExists('activites', 'direction_id') && $this->columnExists('profils', 'direction_id')) {
            $db->exec(
                "UPDATE activites a
                 INNER JOIN profils p ON p.id = a.profil_id
                 SET a.direction_id = p.direction_id
                 WHERE a.direction_id IS NULL AND p.direction_id IS NOT NULL"
            );
        }

        $missingProfiles = 0;
        if ($this->columnExists('profils', 'direction_id')) {
            $notSuperadminCondition = "LOWER(TRIM(role)) <> 'superadmin'";
            if ($this->columnExists('profils', 'role_normalized')) {
                $notSuperadminCondition .= " AND (role_normalized IS NULL OR role_normalized <> 'superadmin')";
            }

            $missingProfiles = (int)$db->query(
                "SELECT COUNT(*) FROM profils
                 WHERE direction_id IS NULL
                   AND {$notSuperadminCondition}"
            )->fetchColumn();
        }

        $missingActivities = 0;
        if ($this->columnExists('activites', 'direction_id')) {
            $missingActivities = (int)$db->query("SELECT COUNT(*) FROM activites WHERE direction_id IS NULL")->fetchColumn();
        }

        if ($missingProfiles > 0 || $missingActivities > 0) {
            echo "Backfill incomplet: {$missingProfiles} profils et {$missingActivities} activites restent sans direction. Creez une direction puis rattachez-les manuellement." . PHP_EOL;
            return;
        }

        if ($this->columnExists('activites', 'direction_id')) {
            $db->exec("ALTER TABLE activites MODIFY direction_id INT NOT NULL");
        }
    }

    public function down(PDO $db): void {
        if ($this->columnExists('activites', 'direction_id')) {
            $db->exec("ALTER TABLE activites MODIFY direction_id INT NULL");
        }
    }
};
