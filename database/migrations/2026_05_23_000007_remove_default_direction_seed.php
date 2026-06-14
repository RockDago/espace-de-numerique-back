<?php

return new class extends Migration {
    private const LEGACY_CODES = ['DIRECTION_DEFAUT', 'DIRECTION_PRINCIPALE'];

    private function linkedRowsCount(PDO $db, int $directionId): int {
        $stmt = $db->prepare(
            "SELECT TABLE_NAME
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND COLUMN_NAME = 'direction_id'
               AND TABLE_NAME <> 'directions'"
        );
        $stmt->execute();

        $total = 0;
        foreach ($stmt->fetchAll() as $row) {
            $table = $row['TABLE_NAME'];
            $countStmt = $db->prepare("SELECT COUNT(*) FROM `{$table}` WHERE direction_id = ?");
            $countStmt->execute([$directionId]);
            $total += (int)$countStmt->fetchColumn();
        }

        return $total;
    }

    public function up(PDO $db): void {
        if (!$this->tableExists('directions')) {
            return;
        }

        $placeholders = implode(', ', array_fill(0, count(self::LEGACY_CODES), '?'));
        $stmt = $db->prepare("SELECT id, code FROM directions WHERE code IN ({$placeholders})");
        $stmt->execute(self::LEGACY_CODES);

        foreach ($stmt->fetchAll() as $direction) {
            $directionId = (int)$direction['id'];
            $linkedRows = $this->linkedRowsCount($db, $directionId);

            if ($linkedRows > 0) {
                echo "Direction legacy {$direction['code']} conservee: {$linkedRows} ligne(s) liee(s). Migrez ou detachez ces donnees avant suppression." . PHP_EOL;
                continue;
            }

            $delete = $db->prepare("DELETE FROM directions WHERE id = ?");
            $delete->execute([$directionId]);
            echo "Direction legacy {$direction['code']} supprimee car elle etait vide." . PHP_EOL;
        }
    }

    public function down(PDO $db): void {
        // Pas de rollback automatique: les directions doivent etre creees depuis l'interface superadmin.
    }
};
