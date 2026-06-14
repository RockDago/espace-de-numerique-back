<?php

/**
 * ---------------------------------------------------------------
 * Direction - Modèle de gestion des directions
 * ---------------------------------------------------------------
 *
 * Gère les opérations CRUD sur la table `directions`.
 * Une direction représente une entité organisationnelle
 * (ministère, département, etc.).
 */

class Direction
{
    // ---------------------------------------------------------------
    // Utilitaires
    // ---------------------------------------------------------------

    /**
     * Génère les bornes de filtre par année.
     */
    private static function bornesAnnée(array $filtres): ?array
    {
        if (empty($filtres['year']) || !Schema::columnExists('directions', 'created_at')) {
            return null;
        }

        $année = (int) $filtres['year'];
        if ($année < 1900 || $année > 2100) {
            return null;
        }

        return ["{$année}-01-01", ($année + 1) . "-01-01"];
    }

    /**
     * Formate une ligne de résultat (cast des types).
     */
    private static function formater(?array $ligne): ?array
    {
        if (!$ligne) {
            return null;
        }

        foreach (['id', 'created_by', 'admins_count', 'profils_count', 'activites_count'] as $cle) {
            if (array_key_exists($cle, $ligne) && $ligne[$cle] !== null) {
                $ligne[$cle] = (int) $ligne[$cle];
            }
        }

        if (array_key_exists('active', $ligne)) {
            $ligne['active'] = (bool) $ligne['active'];
        }

        return $ligne;
    }

    // ---------------------------------------------------------------
    // Requêtes
    // ---------------------------------------------------------------

    /**
     * Récupère toutes les directions avec des statistiques (admins, profils, activités).
     */
    public static function tous(array $filtres = []): array
    {
        $where = ["d.deleted_at IS NULL"];
        $params = [];
        $paramsJointure = [];
        $bornesAnnée = self::bornesAnnée($filtres);

        $jointureProfil = "LEFT JOIN profils p ON p.direction_id = d.id AND p.deleted_at IS NULL";
        $jointureActivite = "LEFT JOIN activites a ON a.direction_id = d.id";

        // Inclure les supprimés ?
        if (($filtres['include_deleted'] ?? false) === true) {
            $where = ['1 = 1'];
        }

        // Filtre actif/inactif
        if (isset($filtres['active']) && $filtres['active'] !== '') {
            $where[] = 'd.active = ?';
            $params[] = (int) (bool) $filtres['active'];
        }

        // Recherche textuelle
        if (!empty($filtres['search'])) {
            $where[] = '(d.nom LIKE ? OR d.code LIKE ?)';
            $recherche = '%' . $filtres['search'] . '%';
            $params[] = $recherche;
            $params[] = $recherche;
        }

        // Filtre par année
        if ($bornesAnnée) {
            [$début, $suivant] = $bornesAnnée;
            $where[] = 'd.created_at >= ? AND d.created_at < ?';
            $params[] = $début;
            $params[] = $suivant;

            if (Schema::columnExists('profils', 'created_at')) {
                $jointureProfil .= ' AND p.created_at >= ? AND p.created_at < ?';
                $paramsJointure[] = $début;
                $paramsJointure[] = $suivant;
            }

            if (Schema::columnExists('activites', 'date_debut') && Schema::columnExists('activites', 'date_fin')) {
                $jointureActivite .= ' AND a.date_debut < ? AND a.date_fin >= ?';
                $paramsJointure[] = $suivant;
                $paramsJointure[] = $début;
            }
        }

        $sql = "SELECT d.*,
                    SUM(CASE WHEN p.id IS NOT NULL AND (p.role_normalized = 'admin' OR p.role IN ('Administrateur', 'admin')) THEN 1 ELSE 0 END) AS admins_count,
                    COUNT(DISTINCT p.id) AS profils_count,
                    COUNT(DISTINCT a.id) AS activites_count
                FROM directions d
                {$jointureProfil}
                {$jointureActivite}
                WHERE " . implode(' AND ', $where) . "
                GROUP BY d.id
                ORDER BY d.created_at DESC, d.id DESC";

        $résultats = Database::fetchAll($sql, array_merge($paramsJointure, $params));
        return array_map([self::class, 'formater'], $résultats);
    }

    /**
     * Trouve une direction par son ID.
     */
    public static function trouver(int $id, bool $inclureSupprimé = false): ?array
    {
        $where = $inclureSupprimé ? 'id = ?' : 'id = ? AND deleted_at IS NULL';
        $ligne = Database::fetchOne(
            "SELECT * FROM directions WHERE {$where}",
            [$id]
        );
        return self::formater($ligne ?: null);
    }

    /**
     * Trouve une direction par son code.
     */
    public static function trouverParCode(string $code): ?array
    {
        $ligne = Database::fetchOne(
            "SELECT * FROM directions WHERE code = ? AND deleted_at IS NULL",
            [$code]
        );
        return self::formater($ligne ?: null);
    }

    // ---------------------------------------------------------------
    // Création
    // ---------------------------------------------------------------

    /**
     * Crée une nouvelle direction.
     */
    public static function créer(array $données, ?int $crééPar): array
    {
        $id = Database::insert(
            "INSERT INTO directions (nom, code, description, email, telephone, adresse, active, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $données['nom'],
                $données['code'],
                $données['description'] ?? null,
                $données['email'] ?? null,
                $données['telephone'] ?? null,
                $données['adresse'] ?? null,
                isset($données['active']) ? (int) (bool) $données['active'] : 1,
                $crééPar,
            ]
        );

        return self::trouver($id);
    }

    // ---------------------------------------------------------------
    // Mise à jour
    // ---------------------------------------------------------------

    /**
     * Met à jour une direction.
     */
    public static function mettreÀJour(int $id, array $données): ?array
    {
        $modifications = [];
        $params = [];

        foreach (['nom', 'code', 'description', 'email', 'telephone', 'adresse'] as $champ) {
            if (array_key_exists($champ, $données)) {
                $modifications[] = "`{$champ}` = ?";
                $params[] = $données[$champ];
            }
        }

        if (array_key_exists('active', $données)) {
            $modifications[] = 'active = ?';
            $params[] = (int) (bool) $données['active'];
        }

        if (empty($modifications)) {
            return self::trouver($id);
        }

        $modifications[] = 'updated_at = CURRENT_TIMESTAMP';
        $params[] = $id;

        Database::executer(
            "UPDATE directions SET " . implode(', ', $modifications) . " WHERE id = ? AND deleted_at IS NULL",
            $params
        );

        return self::trouver($id);
    }

    /**
     * Active ou désactive une direction.
     */
    public static function définirActif(int $id, bool $actif): ?array
    {
        Database::executer(
            "UPDATE directions SET active = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND deleted_at IS NULL",
            [(int) $actif, $id]
        );
        return self::trouver($id);
    }

    // ---------------------------------------------------------------
    // Suppression (logique)
    // ---------------------------------------------------------------

    /**
     * Supprime logiquement une direction (soft delete).
     */
    public static function supprimerSoft(int $id): bool
    {
        return Database::executer(
            "UPDATE directions SET deleted_at = CURRENT_TIMESTAMP, active = 0 WHERE id = ? AND deleted_at IS NULL",
            [$id]
        ) > 0;
    }

    /**
     * Restaure une direction supprimée.
     */
    public static function restaurer(int $id): ?array
    {
        Database::executer(
            "UPDATE directions SET deleted_at = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = ?",
            [$id]
        );
        return self::trouver($id);
    }

    // ---------------------------------------------------------------
    // Vérifications
    // ---------------------------------------------------------------

    /**
     * Vérifie si une direction existe.
     */
    public static function existe(int $id): bool
    {
        return self::trouver($id) !== null;
    }

    /**
     * Vérifie si une direction est active.
     */
    public static function estActive(?int $id): bool
    {
        if ($id === null) {
            return false;
        }

        $direction = self::trouver($id);
        return $direction ? (bool) $direction['active'] : false;
    }

    // ---------------------------------------------------------------
    // Statistiques
    // ---------------------------------------------------------------

    /**
     * Retourne les statistiques pour une ou toutes les directions.
     */
    public static function stats(?int $id = null): array
    {
        $filtreDirection = $id ? 'WHERE d.id = ? AND d.deleted_at IS NULL' : 'WHERE d.deleted_at IS NULL';
        $params = $id ? [$id] : [];

        return Database::fetchAll(
            "SELECT d.id, d.nom, d.code, d.active,
                SUM(CASE WHEN p.id IS NOT NULL AND (p.role_normalized = 'admin' OR p.role IN ('Administrateur', 'admin')) THEN 1 ELSE 0 END) AS admins_count,
                COUNT(DISTINCT p.id) AS profils_count,
                COUNT(DISTINCT a.id) AS activites_count
             FROM directions d
             LEFT JOIN profils p ON p.direction_id = d.id AND p.deleted_at IS NULL
             LEFT JOIN activites a ON a.direction_id = d.id
             {$filtreDirection}
             GROUP BY d.id
             ORDER BY d.nom ASC",
            $params
        );
    }

    // ---------------------------------------------------------------
    // Alias anglais pour compatibilité ascendante
    // ---------------------------------------------------------------

    public static function all(array $f = []) { return self::tous($f); }
    public static function find(int $id, bool $d = false) { return self::trouver($id, $d); }
    public static function findByCode(string $c) { return self::trouverParCode($c); }
    public static function create(array $d, ?int $u) { return self::créer($d, $u); }
    public static function update(int $id, array $d) { return self::mettreÀJour($id, $d); }
    public static function setActive(int $id, bool $a) { return self::définirActif($id, $a); }
    public static function deleteSoft(int $id) { return self::supprimerSoft($id); }
    public static function restore(int $id) { return self::restaurer($id); }
    public static function exists(int $id) { return self::existe($id); }
    public static function isActive(?int $id) { return self::estActive($id); }
    public static function getStats(?int $id = null) { return self::stats($id); }
}
