<?php

/**
 * ===============================================================
 * Migration - Classe de base pour les migrations de base de données
 * ===============================================================
 *
 * Cette classe abstraite sert de fondation à toutes les migrations
 * de l'application. Chaque fichier de migration doit étendre cette
 * classe et implémenter les méthodes up() et down().
 *
 * Principe de fonctionnement :
 *
 *   - up()    → Applique les changements (création de table, ajout
 *               de colonnes, index, etc.)
 *   - down()  → Annule les changements (suppression de table,
 *               retrait de colonnes, etc.)
 *
 * La classe fournit des méthodes de confort qui délèguent
 * directement à la classe Schema pour la vérification d'existence
 * des tables, colonnes et index, ainsi que pour les ajouts
 * idempotents.
 *
 * Utilisation dans un fichier de migration :
 *
 *   <?php
 *   return new class extends Migration {
 *       public function up(PDO $db): void {
 *           $db->exec("
 *               CREATE TABLE profils (
 *                   id INT AUTO_INCREMENT PRIMARY KEY,
 *                   nom VARCHAR(100) NOT NULL,
 *                   email VARCHAR(255) NOT NULL UNIQUE,
 *                   created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
 *               ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
 *           ");
 *       }
 *
 *       public function down(PDO $db): void {
 *           $db->exec("DROP TABLE IF EXISTS profils");
 *       }
 *   };
 * ===============================================================
 */

abstract class Migration
{
    /**
     * Applique les changements de cette migration.
     *
     * Cette méthode est appelée par le système de migrations
     * (bin/console migrate) dans l'ordre des fichiers (triés
     * par nom). Elle reçoit une connexion PDO active.
     *
     * @param PDO $db Connexion à la base de données
     */
    abstract public function up(PDO $db): void;

    /**
     * Annule les changements de cette migration.
     *
     * Appelée par (bin/console rollback) lors d'un rollback.
     * Doit annuler toutes les modifications apportées par up()
     * de manière réversible.
     *
     * @param PDO $db Connexion à la base de données
     */
    abstract public function down(PDO $db): void;

    // ---------------------------------------------------------------
    // Méthodes de confort (délégation à Schema)
    // ---------------------------------------------------------------

    /**
     * Vérifie si une table existe dans la base de données.
     *
     * Délègue à Schema::tableExists().
     *
     * @param  string $table Nom de la table
     * @return bool          true si la table existe
     */
    protected function tableExists(string $table): bool
    {
        return Schema::tableExists($table);
    }

    /**
     * Vérifie si une colonne existe dans une table.
     *
     * Délègue à Schema::columnExists().
     *
     * @param  string $table  Nom de la table
     * @param  string $column Nom de la colonne
     * @return bool           true si la colonne existe
     */
    protected function columnExists(string $table, string $column): bool
    {
        return Schema::columnExists($table, $column);
    }

    /**
     * Vérifie si un index existe dans une table.
     *
     * Délègue à Schema::indexExists().
     *
     * @param  string $table Nom de la table
     * @param  string $index Nom de l'index
     * @return bool          true si l'index existe
     */
    protected function indexExists(string $table, string $index): bool
    {
        return Schema::indexExists($table, $index);
    }

    /**
     * Ajoute une colonne si elle n'existe pas encore.
     *
     * Opération idempotente : sans risque si la colonne
     * est déjà présente.
     *
     * @param PDO    $db         Connexion PDO
     * @param string $table      Nom de la table
     * @param string $column     Nom de la colonne à ajouter
     * @param string $definition Définition SQL (type + options)
     */
    protected function addColumnIfMissing(PDO $db, string $table, string $column, string $definition): void
    {
        Schema::addColumnIfMissing($db, $table, $column, $definition);
    }

    /**
     * Ajoute un index si il n'existe pas encore.
     *
     * Opération idempotente : sans risque si l'index
     * est déjà présent.
     *
     * @param PDO    $db      Connexion PDO
     * @param string $table   Nom de la table
     * @param string $index   Nom de l'index à ajouter
     * @param string $columns Colonne(s) à indexer
     */
    protected function addIndexIfMissing(PDO $db, string $table, string $index, string $columns): void
    {
        Schema::addIndexIfMissing($db, $table, $index, $columns);
    }
}
