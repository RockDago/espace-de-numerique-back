<?php

return new class extends Migration {
    public function up(PDO $db): void {
        // Journal d'audit best-effort. L'application ne doit jamais etre bloquee si l'audit echoue.
        $db->exec(
            "CREATE TABLE IF NOT EXISTS audit_logs (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NULL,
                direction_id INT NULL,
                action VARCHAR(100) NOT NULL,
                entity_type VARCHAR(100) NULL,
                entity_id INT NULL,
                metadata TEXT NULL,
                ip_address VARCHAR(100) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_audit_logs_user (user_id),
                INDEX idx_audit_logs_direction (direction_id),
                INDEX idx_audit_logs_action (action),
                INDEX idx_audit_logs_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }

    public function down(PDO $db): void {
        $db->exec("DROP TABLE IF EXISTS audit_logs");
    }
};
