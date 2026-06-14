<?php

/**
 * ===============================================================
 * Schema - Inspection du schéma de la base de données
 * ===============================================================
 *
 * Cette classe utilitaire permet d'inspecter le schéma de la
 * base de données MySQL/MariaDB au moment de l'exécution.
 *
 * Fonctionnalités :
 *   - Vérifier l'existence d'une table
 *   - Vérifier l'existence d'une colonne dans une table
 *   - Vérifier l'existence d'un index
 *   - Ajouter une colonne si elle n'existe pas encore
 *   - Ajouter un index s'il n'existe pas encore
 *
 * Utile pour :
 *   - Les migrations qui doivent être idempotentes
 *   - Les modèles qui doivent s'adapter à différentes
 *     versions du schéma (compatibilité ascendante)
 *   - Les seeders qui doivent vérifier l'état de la DB
 *     avant d'insérer des données
 *
 * Tous les résultats sont mis en cache statique pour éviter
 * les requêtes répétées à information_schema pendant
 * une même requête HTTP.
 *
 * Utilisation :
 *
 *   if (Schema::tableExists('profils')) {
 *       $colonne = Schema::columnExists('profils', 'email');
 *   }
 *
 *   // Ajout sécurisé (idempotent)
 *   Schema::addColumnIfMissing($db, 'profils', 'avatar', "VARCHAR(255) DEFAULT NULL");
 * ===============================================================
 */

class Schema
{
    /** @var array Cache des résultats de tableExists() */
    private static array $cacheTables = [];

    /** @var array Cache des résultats de columnExists() */
    private static array $cacheColonnes = [];

    /** @var array Cache des résultats de indexExists() */
    private static array $cacheIndex = [];

    // ---------------------------------------------------------------
    // Vérifications d'existence
    // ---------------------------------------------------------------

    /**
     * Vérifie si une table existe dans la base de données courante.
     *
     * Interroge information_schema.TABLES avec la base active
     * (DATABASE()) et met en cache le résultat pour la session.
     *
     * @param  string $table Nom de la table à vérifier
     * @return bool          true si la table existe
     *
     * Exemple :
     *   Schema::tableExists('profils') → true
     *   Schema::tableExists('ancienne_table') → false
     */
    public static function tableExists(string $table): bool
    {
        if (!array_key_exists($table, self::$cacheTables)) {
            $existe = (bool) Database::fetchColumn(
                "SELECT COUNT(*) FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?",
                [$table]
            );
            self::$cacheTables[$table] = $existe;
        }

        return self::$cacheTables[$table];
    }

    /**
     * Vérifie si une colonne existe dans une table spécifique.
     *
     * @param  string $table    Nom de la table
     * @param  string $colonne  Nom de la colonne à vérifier
     * @return bool             true si la colonne existe dans cette table
     *
     * Exemple :
     *   Schema::columnExists('profils', 'email') → true
     *   Schema::columnExists('profils', 'ancien_champ') → false
     */
    public static function columnExists(string $table, string $colonne): bool
    {
        $cle = "{$table}.{$colonne}";

        if (!array_key_exists($cle, self::$cacheColonnes)) {
            $existe = (bool) Database::fetchColumn(
                "SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?",
                [$table, $colonne]
            );
            self::$cacheColonnes[$cle] = $existe;
        }

        return self::$cacheColonnes[$cle];
    }

    /**
     * Vérifie si un index existe dans une table spécifique.
     *
     * @param  string $table Nom de la table
     * @param  string $index Nom de l'index à vérifier
     * @return bool          true si l'index existe
     *
     * Exemple :
     *   Schema::indexExists('profils', 'idx_email') → true
     */
    public static function indexExists(string $table, string $index): bool
    {
        $cle = "{$table}.{$index}";

        if (!array_key_exists($cle, self::$cacheIndex)) {
            $existe = (bool) Database::fetchColumn(
                "SELECT COUNT(*) FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?",
                [$table, $index]
            );
            self::$cacheIndex[$cle] = $existe;
        }

        return self::$cacheIndex[$cle];
    }

    // ---------------------------------------------------------------
    // Modifications idempotentes
    // ---------------------------------------------------------------

    /**
     * Ajoute une colonne à une table si elle n'existe pas déjà.
     *
     * Cette méthode est idempotente : on peut l'appeler plusieurs fois
     * sans risque d'erreur (ALTER TABLE n'est exécuté qu'une fois).
     * Utile dans les migrations et les seeders.
     *
     * @param  PDO    $db          Connexion PDO active
     * @param  string $table       Nom de la table à modifier
     * @param  string $colonne     Nom de la colonne à ajouter
     * @param  string $définition  Définition SQL complète (type + contraintes)
     *
     * Exemple :
     *   Schema::addColumnIfMissing($db, 'profils', 'avatar',
     *       "VARCHAR(255) DEFAULT NULL AFTER `email`"
     *   );
     */
    public static function addColumnIfMissing(PDO $db, string $table, string $colonne, string $définition): void
    {
        if (!self::columnExists($table, $colonne)) {
            $db->exec("ALTER TABLE `{$table}` ADD COLUMN `{$colonne}` {$définition}");
            self::clearCache();
        }
    }

    /**
     * Ajoute un index à une table s'il n'existe pas déjà.
     *
     * Idempotent également : l'index n'est créé qu'une seule fois.
     *
     * @param  PDO    $db        Connexion PDO active
     * @param  string $table     Nom de la table
     * @param  string $index     Nom de l'index
     * @param  string $colonnes  Colonne(s) à indexer (ex: "email" ou "nom, prenom")
     *
     * Exemple :
     *   Schema::addIndexIfMissing($db, 'profils', 'idx_email', 'email');
     */
    public static function addIndexIfMissing(PDO $db, string $table, string $index, string $colonnes): void
    {
        if (!self::indexExists($table, $index)) {
            $db->exec("ALTER TABLE `{$table}` ADD INDEX `{$index}` ({$colonnes})");
            self::clearCache();
        }
    }

    // ---------------------------------------------------------------
    // Gestion du cache
    // ---------------------------------------------------------------

    /**
     * Vide tous les caches de la classe.
     *
     * À appeler après toute modification du schéma (ALTER TABLE)
     * pour forcer une re-vérification lors du prochain appel.
     */
    public static function clearCache(): void
    {
        self::$cacheTables   = [];
        self::$cacheColonnes = [];
        self::$cacheIndex    = [];
    }
}
