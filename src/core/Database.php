<?php

/**
 * ---------------------------------------------------------------
 * Database - Connexion à la base de données via PDO
 * ---------------------------------------------------------------
 *
 * Cette classe fournit un point d'accès unique (singleton) à la
 * base de données MySQL/MariaDB via PDO.
 *
 * Elle offre également des méthodes utilitaires pour exécuter
 * rapidement des requêtes : fetchAll, fetchOne, insert, executer...
 *
 * Utilisation :
 *   $rows = Database::fetchAll("SELECT * FROM table WHERE id = ?", [1]);
 *   $row  = Database::fetchOne("SELECT * FROM table WHERE id = ?", [1]);
 *   $id   = Database::insert("INSERT INTO table (nom) VALUES (?)", ["test"]);
 *   $aff  = Database::executer("UPDATE table SET nom = ? WHERE id = ?", ["new", 1]);
 */

class Database
{
    /** @var PDO|null Instance unique de la connexion (singleton) */
    private static ?PDO $connexion = null;

    // ---------------------------------------------------------------
    // Connexion
    // ---------------------------------------------------------------

    /**
     * Retourne l'instance unique de connexion PDO.
     * La connexion est établie au premier appel et réutilisée ensuite
     * (pattern Singleton). Configure PDO en mode exception et fetch
     * associatif par défaut.
     *
     * @return PDO
     */
    public static function getConnexion(): PDO
    {
        if (self::$connexion === null) {
            // Charger la configuration depuis config/app.php
            $config = require __DIR__ . '/../../config/app.php';
            $db = $config['db'];

            // Chaîne de connexion DSN
            $dsn = "mysql:host={$db['host']};dbname={$db['dbname']};charset={$db['charset']}";

            try {
                // Création de la connexion PDO avec options
                self::$connexion = new PDO($dsn, $db['username'], $db['password'], [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // Lance des exceptions
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // Tableaux associatifs
                    PDO::ATTR_EMULATE_PREPARES   => false,                  // Requêtes préparées réelles
                ]);
            } catch (PDOException $e) {
                // En cas d'échec, retourner une erreur JSON propre
                http_response_code(500);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode([
                    'message' => 'Erreur de connexion à la base de données',
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }
        }

        return self::$connexion;
    }

    // ---------------------------------------------------------------
    // Requêtes utilitaires
    // ---------------------------------------------------------------

    /**
     * Exécute une requête préparée et retourne le statement PDO.
     * Utile pour les requêtes complexes ou quand on a besoin du
     * PDOStatement directement.
     *
     * @param  string $sql     Requête SQL avec des paramètres (?) positionnels
     * @param  array  $params  Valeurs des paramètres à bind
     * @return PDOStatement
     *
     * Exemple :
     *   $stmt = Database::query("SELECT * FROM users WHERE role = ?", ['admin']);
     *   while ($row = $stmt->fetch()) { ... }
     */
    public static function query(string $sql, array $params = []): PDOStatement
    {
        $stmt = self::getConnexion()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    /**
     * Récupère toutes les lignes d'une requête SQL.
     * Retourne un tableau de tableaux associatifs.
     *
     * @param  string $sql     Requête SQL SELECT
     * @param  array  $params  Paramètres de la requête
     * @return array           Tableau de lignes (tableaux associatifs)
     *
     * Exemple :
     *   $users = Database::fetchAll("SELECT * FROM users WHERE actif = ?", [1]);
     */
    public static function fetchAll(string $sql, array $params = []): array
    {
        return self::query($sql, $params)->fetchAll();
    }

    /**
     * Récupère la première ligne d'une requête SQL.
     * Retourne un tableau associatif ou false si aucune ligne.
     *
     * @param  string     $sql     Requête SQL SELECT
     * @param  array      $params  Paramètres de la requête
     * @return array|false         Tableau associatif ou false
     *
     * Exemple :
     *   $user = Database::fetchOne("SELECT * FROM users WHERE id = ?", [5]);
     */
    public static function fetchOne(string $sql, array $params = []): array|false
    {
        return self::query($sql, $params)->fetch();
    }

    /**
     * Récupère la première colonne de la première ligne.
     * Utile pour les COUNT, SUM, ou toute requête à une seule valeur.
     *
     * @param  string $sql     Requête SQL (ex: SELECT COUNT(*) FROM ...)
     * @param  array  $params  Paramètres de la requête
     * @return mixed           Valeur de la colonne (string, int, ou false)
     *
     * Exemple :
     *   $count = Database::fetchColumn("SELECT COUNT(*) FROM users");
     */
    public static function fetchColumn(string $sql, array $params = []): mixed
    {
        return self::query($sql, $params)->fetchColumn();
    }

    /**
     * Exécute une requête INSERT et retourne l'ID de la ligne créée.
     *
     * @param  string $sql     Requête SQL INSERT
     * @param  array  $params  Valeurs à insérer
     * @return int             ID auto-incrémenté de la nouvelle ligne
     *
     * Exemple :
     *   $id = Database::insert(
     *       "INSERT INTO users (nom, email) VALUES (?, ?)",
     *       ['Dupont', 'dupont@mail.com']
     *   );
     */
    public static function insert(string $sql, array $params = []): int
    {
        self::query($sql, $params);
        return (int) self::getConnexion()->lastInsertId();
    }

    /**
     * Exécute une requête UPDATE ou DELETE et retourne le nombre
     * de lignes affectées.
     *
     * @param  string $sql     Requête SQL UPDATE ou DELETE
     * @param  array  $params  Paramètres de la requête
     * @return int             Nombre de lignes modifiées ou supprimées
     *
     * Exemple :
     *   $affectées = Database::executer(
     *       "UPDATE users SET nom = ? WHERE id = ?",
     *       ['Martin', 5]
     *   );
     */
    public static function executer(string $sql, array $params = []): int
    {
        $stmt = self::query($sql, $params);
        return $stmt->rowCount();
    }
}
