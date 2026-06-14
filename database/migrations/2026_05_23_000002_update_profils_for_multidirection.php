<?php

return new class extends Migration {
    public function up(PDO $db): void {
        // Ajout progressif: toutes les colonnes sont nullable pour permettre le backfill avant contraintes fortes.
        $this->addColumnIfMissing($db, 'profils', 'direction_id', 'INT NULL AFTER compte_actif');
        $this->addColumnIfMissing($db, 'profils', 'role_normalized', 'VARCHAR(50) NULL AFTER role');
        $this->addColumnIfMissing($db, 'profils', 'created_by', 'INT NULL AFTER direction_id');
        $this->addColumnIfMissing($db, 'profils', 'deleted_at', 'TIMESTAMP NULL DEFAULT NULL AFTER updated_at');

        $this->addIndexIfMissing($db, 'profils', 'idx_profils_direction_id', '`direction_id`');
        $this->addIndexIfMissing($db, 'profils', 'idx_profils_role_direction', '`role_normalized`, `direction_id`');
        $this->addIndexIfMissing($db, 'profils', 'idx_profils_created_by', '`created_by`');

        $db->exec(
            "UPDATE profils
             SET role_normalized = CASE
                WHEN LOWER(TRIM(role)) = 'superadmin' THEN 'superadmin'
                WHEN LOWER(TRIM(role)) IN ('administrateur', 'admin') THEN 'admin'
                WHEN LOWER(TRIM(role)) = 'personnel' THEN 'personnel'
                WHEN LOWER(TRIM(role)) IN ('simple utilisateur', 'utilisateur') THEN 'utilisateur'
                ELSE LOWER(TRIM(role))
             END
             WHERE role_normalized IS NULL OR role_normalized = ''"
        );
    }

    public function down(PDO $db): void {
        // Rollback non destructeur sur les donnees: seuls les index/colonnes ajoutes sont retires si possible.
        foreach (['idx_profils_created_by', 'idx_profils_role_direction', 'idx_profils_direction_id'] as $index) {
            if ($this->indexExists('profils', $index)) {
                $db->exec("ALTER TABLE profils DROP INDEX {$index}");
            }
        }

        foreach (['deleted_at', 'created_by', 'role_normalized', 'direction_id'] as $column) {
            if ($this->columnExists('profils', $column)) {
                $db->exec("ALTER TABLE profils DROP COLUMN {$column}");
            }
        }
    }
};
