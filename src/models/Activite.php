<?php

/**
 * ---------------------------------------------------------------
 * Activite - Modèle de gestion des activités
 * ---------------------------------------------------------------
 *
 * Gère les opérations CRUD sur la table `activites`.
 * Chaque activité est rattachée à un utilisateur (profil)
 * et à une direction.
 */

class Activite
{
    // ---------------------------------------------------------------
    // Utilitaires de schéma
    // ---------------------------------------------------------------

    private static function aColonne(string $colonne): bool
    {
        return Schema::tableExists('activites') && Schema::columnExists('activites', $colonne);
    }

    private static function aDirections(): bool
    {
        return self::aColonne('direction_id') && Schema::tableExists('directions');
    }

    // ---------------------------------------------------------------
    // Construction SQL
    // ---------------------------------------------------------------

    /**
     * Construit la requête SELECT de base avec les jointures.
     */
    private static function sqlSelect(): string
    {
        $colonneDirection = self::aColonne('direction_id') ? 'a.direction_id' : 'NULL AS direction_id';
        $rôleNormaliséProfil = Schema::columnExists('profils', 'role_normalized')
            ? 'p.role_normalized'
            : 'NULL';

        $selectionDirection = self::aDirections()
            ? ', d.nom AS direction_nom, d.code AS direction_code'
            : ', NULL AS direction_nom, NULL AS direction_code';

        return "SELECT a.*, {$colonneDirection},
                    p.nom AS profil_nom,
                    p.role AS profil_role,
                    {$rôleNormaliséProfil} AS profil_role_normalized,
                    p.fonction AS profil_fonction,
                    p.matricule AS profil_matricule
                    {$selectionDirection}
                FROM activites a
                LEFT JOIN profils p ON a.profil_id = p.id
                " . (self::aDirections() ? 'LEFT JOIN directions d ON d.id = a.direction_id' : '');
    }

    /**
     * Formate une activité (cast des types, participants JSON, structure profil/direction).
     */
    private static function formater(array $ligne): array
    {
        $activité = $ligne;
        $activité['id'] = (int) $ligne['id'];
        $activité['profil_id'] = (int) $ligne['profil_id'];
        $activité['direction_id'] = isset($ligne['direction_id']) && $ligne['direction_id'] !== null
            ? (int) $ligne['direction_id']
            : null;

        // Décoder les participants (stockés en JSON)
        $activité['participants'] = json_decode($ligne['participants'] ?? '[]', true);
        if (!is_array($activité['participants'])) {
            $activité['participants'] = [];
        }

        // Structure profil normalisée
        if (isset($ligne['profil_id'])) {
            $activité['profil'] = [
                'id'               => (int) $ligne['profil_id'],
                'matricule'        => $ligne['profil_matricule'],
                'nom'              => $ligne['profil_nom'],
                'role'             => $ligne['profil_role'],
                'role_normalized'  => Roles::normaliser($ligne['profil_role_normalized'] ?? $ligne['profil_role'] ?? ''),
                'fonction'         => $ligne['profil_fonction'],
            ];
        } else {
            $activité['profil'] = null;
        }

        // Structure direction normalisée
        $activité['direction'] = $activité['direction_id'] ? [
            'id'   => $activité['direction_id'],
            'nom'  => $ligne['direction_nom'] ?? null,
            'code' => $ligne['direction_code'] ?? null,
        ] : null;

        unset(
            $activité['profil_nom'],
            $activité['profil_role'],
            $activité['profil_role_normalized'],
            $activité['profil_fonction'],
            $activité['profil_matricule'],
            $activité['direction_nom'],
            $activité['direction_code']
        );

        return $activité;
    }

    /**
     * Génère la clause WHERE pour le filtrage par direction (périmètre).
     */
    private static function clausePérimètre(array $utilisateur, array &$params, string $alias = 'a'): string
    {
        if (DirectionScopeMiddleware::estSuperadmin($utilisateur)) {
            return '1 = 1';
        }

        $params[] = DirectionScopeMiddleware::getDirectionId($utilisateur);
        return "{$alias}.direction_id = ?";
    }

    /**
     * Génère les bornes de filtre par année (basé sur les dates début/fin).
     */
    private static function bornesAnnée(array $filtres): ?array
    {
        if (empty($filtres['year'])) {
            return null;
        }

        $année = (int) $filtres['year'];
        if ($année < 1900 || $année > 2100) {
            return null;
        }

        return ["{$année}-01-01", ($année + 1) . "-01-01"];
    }

    /**
     * Applique un filtre par année.
     */
    private static function appliquerFiltreAnnée(array $filtres, array &$where, array &$params, string $alias = 'a'): void
    {
        $bornes = self::bornesAnnée($filtres);
        if (!$bornes) {
            return;
        }

        [$début, $suivant] = $bornes;
        $where[] = "({$alias}.date_debut < ? AND {$alias}.date_fin >= ?)";
        $params[] = $suivant;
        $params[] = $début;
    }

    /**
     * Résout l'ID de direction.
     * Pour les non-superadmins, utilise leur direction.
     * Pour les superadmins, utilise celle fournie ou celle du profil.
     */
    private static function résoudreDirectionId(array $données, array $utilisateur, ?int $fallbackDirectionId = null): ?int
    {
        if (!DirectionScopeMiddleware::estSuperadmin($utilisateur)) {
            return DirectionScopeMiddleware::getDirectionId($utilisateur);
        }

        if (!empty($données['direction_id'])) {
            return (int) $données['direction_id'];
        }

        if ($fallbackDirectionId) {
            return $fallbackDirectionId;
        }

        if (!empty($données['profil_id'])) {
            $profil = User::trouverParId((int) $données['profil_id']);
            return $profil['direction_id'] ?? null;
        }

        return null;
    }

    /**
     * Vérifie que le profil responsable appartient bien à la direction.
     */
    private static function assertProfilDansDirection(int $profilId, ?int $directionId): void
    {
        if ($directionId && !User::existeDansDirection($profilId, $directionId)) {
            Response::validationErreur('Le profil responsable ne fait pas partie de cette direction');
        }
    }

    // ---------------------------------------------------------------
    // Requêtes
    // ---------------------------------------------------------------

    /**
     * Récupère toutes les activités avec filtres et périmètre.
     */
    public static function getAllScoped(array $utilisateur, array $filtres = []): array
    {
        $params = [];
        $where = [self::clausePérimètre($utilisateur, $params)];

        // Filtre par direction (superadmin uniquement)
        if (DirectionScopeMiddleware::estSuperadmin($utilisateur) && !empty($filtres['direction_id'])) {
            $where[] = 'a.direction_id = ?';
            $params[] = (int) $filtres['direction_id'];
        }

        // Recherche textuelle
        if (!empty($filtres['search'])) {
            $where[] = '(a.nom_activite LIKE ? OR a.responsable LIKE ? OR a.statut LIKE ?)';
            $recherche = '%' . trim((string) $filtres['search']) . '%';
            $params[] = $recherche;
            $params[] = $recherche;
            $params[] = $recherche;
        }

        self::appliquerFiltreAnnée($filtres, $where, $params);

        $sql = self::sqlSelect()
            . " WHERE " . implode(' AND ', $where)
            . " ORDER BY a.created_at DESC";

        $résultats = Database::fetchAll($sql, $params);
        return array_map([self::class, 'formater'], $résultats);
    }

    /**
     * Trouve une activité par son ID.
     */
    public static function trouverParId(int $id): ?array
    {
        $ligne = Database::fetchOne(self::sqlSelect() . " WHERE a.id = ?", [$id]);
        return $ligne ? self::formater($ligne) : null;
    }

    /**
     * Trouve une activité avec vérification du périmètre (direction).
     */
    public static function trouverScoped(int $id, array $utilisateur): ?array
    {
        $params = [$id];
        $where = ['a.id = ?'];
        $where[] = self::clausePérimètre($utilisateur, $params);

        $ligne = Database::fetchOne(
            self::sqlSelect() . " WHERE " . implode(' AND ', $where),
            $params
        );

        return $ligne ? self::formater($ligne) : null;
    }

    /**
     * Recherche des activités par mot-clé.
     */
    public static function rechercher(string $motClé, array $utilisateur): array
    {
        $params = [];
        $périmètre = self::clausePérimètre($utilisateur, $params);
        $motClé = "%{$motClé}%";
        $params[] = $motClé;
        $params[] = $motClé;
        $params[] = $motClé;

        $sql = self::sqlSelect() . "
                WHERE {$périmètre}
                  AND (a.nom_activite LIKE ? OR a.responsable LIKE ? OR a.statut LIKE ?)
                ORDER BY a.created_at DESC";

        $résultats = Database::fetchAll($sql, $params);
        return array_map([self::class, 'formater'], $résultats);
    }

    // ---------------------------------------------------------------
    // Création
    // ---------------------------------------------------------------

    /**
     * Crée une nouvelle activité.
     */
    public static function créer(array $données): array
    {
        $colonnes = [
            'nom_activite', 'statut', 'responsable', 'participants',
            'commentaire', 'date_debut', 'date_fin', 'profil_id'
        ];
        $valeurs = [
            $données['nom_activite'],
            $données['statut'],
            $données['responsable'],
            json_encode($données['participants'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $données['commentaire'] ?? null,
            $données['date_debut'],
            $données['date_fin'],
            $données['profil_id'],
        ];

        if (self::aColonne('direction_id')) {
            $colonnes[] = 'direction_id';
            $valeurs[] = $données['direction_id'];
        }

        $placeholders = implode(', ', array_fill(0, count($colonnes), '?'));

        $id = Database::insert(
            "INSERT INTO activites (`" . implode('`, `', $colonnes) . "`) VALUES ({$placeholders})",
            $valeurs
        );

        return self::trouverParId($id);
    }

    /**
     * Crée une activité avec vérification du périmètre.
     */
    public static function créerScoped(array $données, array $utilisateur): array
    {
        $directionId = self::résoudreDirectionId($données, $utilisateur);
        $données['direction_id'] = $directionId;
        self::assertProfilDansDirection((int) $données['profil_id'], $directionId);
        return self::créer($données);
    }

    // ---------------------------------------------------------------
    // Mise à jour
    // ---------------------------------------------------------------

    /**
     * Met à jour une activité.
     */
    public static function mettreÀJour(int $id, array $données): ?array
    {
        $modifications = [
            'nom_activite = ?', 'statut = ?', 'responsable = ?',
            'participants = ?', 'commentaire = ?', 'date_debut = ?',
            'date_fin = ?', 'profil_id = ?',
        ];
        $params = [
            $données['nom_activite'],
            $données['statut'],
            $données['responsable'],
            json_encode($données['participants'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $données['commentaire'] ?? null,
            $données['date_debut'],
            $données['date_fin'],
            $données['profil_id'],
        ];

        if (self::aColonne('direction_id') && array_key_exists('direction_id', $données)) {
            $modifications[] = 'direction_id = ?';
            $params[] = $données['direction_id'];
        }

        $params[] = $id;

        Database::executer(
            "UPDATE activites SET " . implode(', ', $modifications) . " WHERE id = ?",
            $params
        );

        return self::trouverParId($id);
    }

    /**
     * Met à jour une activité avec vérification du périmètre.
     */
    public static function mettreÀJourScoped(int $id, array $données, array $utilisateur): ?array
    {
        $existante = self::trouverScoped($id, $utilisateur);
        if (!$existante) {
            return null;
        }

        $directionId = self::résoudreDirectionId($données, $utilisateur, $existante['direction_id']);
        $données['direction_id'] = $directionId;
        self::assertProfilDansDirection((int) $données['profil_id'], $directionId);
        return self::mettreÀJour($id, $données);
    }

    // ---------------------------------------------------------------
    // Suppression
    // ---------------------------------------------------------------

    /**
     * Supprime définitivement une activité.
     */
    public static function supprimer(int $id): bool
    {
        return Database::executer("DELETE FROM activites WHERE id = ?", [$id]) > 0;
    }

    /**
     * Supprime une activité avec vérification du périmètre.
     */
    public static function supprimerScoped(int $id, array $utilisateur): bool
    {
        if (!self::trouverScoped($id, $utilisateur)) {
            return false;
        }
        return self::supprimer($id);
    }

    // ---------------------------------------------------------------
    // Statistiques
    // ---------------------------------------------------------------

    /**
     * Compte les activités avec filtres et périmètre.
     */
    public static function compterScoped(array $utilisateur, array $filtres = []): int
    {
        $params = [];
        $where = [self::clausePérimètre($utilisateur, $params)];
        self::appliquerFiltreAnnée($filtres, $where, $params);

        return (int) Database::fetchColumn(
            "SELECT COUNT(*) FROM activites a WHERE " . implode(' AND ', $where),
            $params
        );
    }

    /**
     * Compte globalement les activités (pour superadmin).
     */
    public static function compterGlobalPourSuperadmin(array $filtres = []): int
    {
        $where = ['1 = 1'];
        $params = [];
        self::appliquerFiltreAnnée($filtres, $where, $params);

        return (int) Database::fetchColumn(
            "SELECT COUNT(*) FROM activites a WHERE " . implode(' AND ', $where),
            $params
        );
    }

    // ---------------------------------------------------------------
    // Alias anglais pour compatibilité ascendante
    // ---------------------------------------------------------------

    public static function findById(int $id) { return self::trouverParId($id); }
    public static function findScoped(int $id, array $u) { return self::trouverScoped($id, $u); }
    public static function searchScoped(string $kw, array $u) { return self::rechercher($kw, $u); }
    public static function create(array $d) { return self::créer($d); }
    public static function createScoped(array $d, array $u) { return self::créerScoped($d, $u); }
    public static function update(int $id, array $d) { return self::mettreÀJour($id, $d); }
    public static function updateScoped(int $id, array $d, array $u) { return self::mettreÀJourScoped($id, $d, $u); }
    public static function delete(int $id) { return self::supprimer($id); }
    public static function deleteScoped(int $id, array $u) { return self::supprimerScoped($id, $u); }
    public static function countScoped(array $u, array $f = []) { return self::compterScoped($u, $f); }
    public static function countGlobalForSuperadmin(array $f = []) { return self::compterGlobalPourSuperadmin($f); }
}
