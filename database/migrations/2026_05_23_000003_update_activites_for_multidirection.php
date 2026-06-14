<?php

return new class extends Migration {
    public function up(PDO $db): void {
        // direction_id est d'abord nullable: la migration suivante rattache les anciennes activites.
        $this->addColumnIfMissing($db, 'activites', 'direction_id', 'INT NULL AFTER profil_id');
        $this->addIndexIfMissing($db, 'activites', 'idx_activites_direction_id', '`direction_id`');
        $this->addIndexIfMissing($db, 'activites', 'idx_activites_direction_created', '`direction_id`, `created_at`');

        if ($this->columnExists('activites', 'statut')) {
            $this->addIndexIfMissing($db, 'activites', 'idx_activites_direction_statut', '`direction_id`, `statut`');
        }
    }

    public function down(PDO $db): void {
        foreach (['idx_activites_direction_statut', 'idx_activites_direction_created', 'idx_activites_direction_id'] as $index) {
            if ($this->indexExists('activites', $index)) {
                $db->exec("ALTER TABLE activites DROP INDEX {$index}");
            }
        }

        if ($this->columnExists('activites', 'direction_id')) {
            $db->exec("ALTER TABLE activites DROP COLUMN direction_id");
        }
    }
};
