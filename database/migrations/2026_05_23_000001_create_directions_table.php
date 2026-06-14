<?php

return new class extends Migration {
    public function up(PDO $db): void {
        // Table pivot de l'architecture multi-direction. Elle est creee sans toucher aux donnees existantes.
        $db->exec(
            "CREATE TABLE IF NOT EXISTS directions (
                id INT AUTO_INCREMENT PRIMARY KEY,
                nom VARCHAR(150) NOT NULL,
                code VARCHAR(50) NOT NULL UNIQUE,
                description TEXT NULL,
                email VARCHAR(150) NULL,
                telephone VARCHAR(50) NULL,
                adresse VARCHAR(255) NULL,
                active TINYINT(1) NOT NULL DEFAULT 1,
                created_by INT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT NULL,
                deleted_at TIMESTAMP NULL DEFAULT NULL,
                INDEX idx_directions_code (code),
                INDEX idx_directions_active (active),
                INDEX idx_directions_created_by (created_by)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }

    public function down(PDO $db): void {
        // Rollback volontairement prudent: ne supprime la table que si elle existe.
        $db->exec("DROP TABLE IF EXISTS directions");
    }
};
