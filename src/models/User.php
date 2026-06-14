<?php

/**
 * ---------------------------------------------------------------
 * User - Modèle de gestion des utilisateurs (profils)
 * ---------------------------------------------------------------
 *
 * Gère toutes les opérations CRUD sur la table `profils` :
 * - Création, lecture, mise à jour, suppression (logique)
 * - Filtrage par direction (périmètre)
 * - Gestion des mots de passe, images, statuts
 */

class User
{
    // ---------------------------------------------------------------
    // Utilitaires de schéma
    // ---------------------------------------------------------------

    /**
     * Vérifie si une colonne existe dans la table profils.
     */
    private static function aColonne(string $colonne): bool
    {
        return Schema::tableExists('profils') && Schema::columnExists('profils', $colonne);
    }

    /**
     * Vérifie si la configuration mult-direction est active.
     */
    private static function aDirections(): bool
    {
        return self::aColonne('direction_id') && Schema::tableExists('directions');
    }

    /**
     * Génère la condition de suppression logique (soft delete).
     */
    private static function sqlNonSupprimé(string $alias = 'p'): string
    {
        return self::aColonne('deleted_at') ? "{$alias}.deleted_at IS NULL" : '1 = 1';
    }

    // ---------------------------------------------------------------
    // Sélection des colonnes
    // ---------------------------------------------------------------

    /**
     * Construit la liste des colonnes à sélectionner selon le schéma actuel.
     */
    private static function colonnesSelection(bool $avecImage = false, bool $avecMotDePasse = false): string
    {
        $colonnes = [
            'p.id',
            'p.matricule',
            'p.nom',
            self::aColonne('prenom') ? 'p.prenom' : 'NULL AS prenom',
            self::aColonne('email') ? 'p.email' : 'NULL AS email',
            'p.role',
            self::aColonne('role_normalized') ? 'p.role_normalized' : 'NULL AS role_normalized',
            'p.fonction',
            'p.telephone',
            'p.compte_actif',
            self::aColonne('direction_id') ? 'p.direction_id' : 'NULL AS direction_id',
            self::aColonne('created_by') ? 'p.created_by' : 'NULL AS created_by',
            self::aColonne('created_at') ? 'p.created_at' : 'NULL AS created_at',
            self::aColonne('updated_at') ? 'p.updated_at' : 'NULL AS updated_at',
        ];

        if ($avecMotDePasse) {
            $colonnes[] = 'p.mot_de_passe';
        }
        if ($avecImage) {
            $colonnes[] = 'p.image';
        }

        // Jointure direction
        if (self::aDirections()) {
            $colonnes[] = 'd.nom AS direction_nom';
            $colonnes[] = 'd.code AS direction_code';
            $colonnes[] = 'd.active AS direction_active';
        } else {
            $colonnes[] = 'NULL AS direction_nom';
            $colonnes[] = 'NULL AS direction_code';
            $colonnes[] = 'NULL AS direction_active';
        }

        return implode(', ', $colonnes);
    }

    /**
     * Génère la clause JOIN pour la table directions.
     */
    private static function jointureDirection(): string
    {
        return self::aDirections()
            ? 'LEFT JOIN directions d ON d.id = p.direction_id'
            : '';
    }

    // ---------------------------------------------------------------
    // Formatage des résultats
    // ---------------------------------------------------------------

    /**
     * Formate une ligne utilisateur (cast des types, structure direction).
     */
    private static function formater(array|false $ligne): array|false
    {
        if (!$ligne) {
            return false;
        }

        $ligne['id'] = (int) $ligne['id'];
        $ligne['compte_actif'] = (bool) $ligne['compte_actif'];
        $ligne['role_normalized'] = Roles::normaliser(
            $ligne['role_normalized'] ?? $ligne['role'] ?? ''
        );

        if (isset($ligne['direction_id']) && $ligne['direction_id'] !== null) {
            $ligne['direction_id'] = (int) $ligne['direction_id'];
        } else {
            $ligne['direction_id'] = null;
        }

        if (isset($ligne['created_by']) && $ligne['created_by'] !== null) {
            $ligne['created_by'] = (int) $ligne['created_by'];
        }

        // Structure direction normalisée
        $ligne['direction'] = $ligne['direction_id'] ? [
            'id'     => $ligne['direction_id'],
            'nom'    => $ligne['direction_nom'] ?? null,
            'code'   => $ligne['direction_code'] ?? null,
            'active' => isset($ligne['direction_active']) ? (bool) $ligne['direction_active'] : null,
        ] : null;

        unset($ligne['direction_nom'], $ligne['direction_code'], $ligne['direction_active']);

        return $ligne;
    }

    // ---------------------------------------------------------------
    // Conditions
    // ---------------------------------------------------------------

    /**
     * Génère une condition SQL pour filtrer par rôle normalisé.
     */
    private static function conditionRôle(string $rôleNormalisé): string
    {
        $colonne = self::aColonne('role_normalized') ? 'p.role_normalized' : 'NULL';

        return match ($rôleNormalisé) {
            Roles::SUPERADMIN => "({$colonne} = 'superadmin' OR LOWER(TRIM(p.role)) = 'superadmin')",
            Roles::ADMIN      => "({$colonne} = 'admin' OR LOWER(TRIM(p.role)) IN ('administrateur', 'admin'))",
            Roles::PERSONNEL  => "({$colonne} = 'personnel' OR LOWER(TRIM(p.role)) = 'personnel')",
            default           => "({$colonne} = 'utilisateur' OR LOWER(TRIM(p.role)) IN ('simple utilisateur', 'utilisateur'))",
        };
    }

    /**
     * Génère les bornes de filtre par année.
     */
    private static function bornesAnnée(array $filtres): ?array
    {
        if (empty($filtres['year']) || !self::aColonne('created_at')) {
            return null;
        }

        $année = (int) $filtres['year'];
        if ($année < 1900 || $année > 2100) {
            return null;
        }

        return ["{$année}-01-01", ($année + 1) . "-01-01"];
    }

    /**
     * Applique un filtre par année aux conditions WHERE.
     */
    private static function appliquerFiltreAnnée(array $filtres, array &$where, array &$params, string $alias = 'p'): void
    {
        $bornes = self::bornesAnnée($filtres);
        if (!$bornes) {
            return;
        }

        [$début, $suivant] = $bornes;
        $where[] = "{$alias}.created_at >= ? AND {$alias}.created_at < ?";
        $params[] = $début;
        $params[] = $suivant;
    }

    // ---------------------------------------------------------------
    // Requêtes principales
    // ---------------------------------------------------------------

    /**
     * Trouve un utilisateur par son ID.
     */
    public static function trouverParId(int $id, bool $avecImage = false): array|false
    {
        $sql = "SELECT " . self::colonnesSelection($avecImage) . "
                FROM profils p
                " . self::jointureDirection() . "
                WHERE p.id = ? AND " . self::sqlNonSupprimé('p');
        $ligne = Database::fetchOne($sql, [$id]);
        return self::formater($ligne);
    }

    /**
     * Trouve un utilisateur par son matricule (inclut le mot de passe pour l'auth).
     */
    public static function trouverParMatricule(string $matricule): array|false
    {
        $sql = "SELECT " . self::colonnesSelection(false, true) . "
                FROM profils p
                " . self::jointureDirection() . "
                WHERE p.matricule = ? AND " . self::sqlNonSupprimé('p');
        $ligne = Database::fetchOne($sql, [$matricule]);
        return self::formater($ligne);
    }

    /**
     * Récupère tous les utilisateurs avec filtres et périmètre (direction).
     */
    public static function getAllScoped(array $utilisateurConnecté, array $filtres = []): array
    {
        $where = [self::sqlNonSupprimé('p')];
        $params = [];

        // Filtre par direction selon le rôle
        $clauseDirection = DirectionScopeMiddleware::clauseWhere($utilisateurConnecté, $params, 'p');
        if ($clauseDirection !== '1 = 1') {
            $where[] = $clauseDirection;
        } elseif (!empty($filtres['direction_id'])) {
            $where[] = 'p.direction_id = ?';
            $params[] = (int) $filtres['direction_id'];
        }

        // Filtre par rôle
        if (!empty($filtres['role'])) {
            $where[] = self::conditionRôle(Roles::normaliser((string) $filtres['role']));
        }

        // Filtre admin seulement
        if (!empty($filtres['admin_only'])) {
            $where[] = self::conditionRôle(Roles::ADMIN);
        }

        // Recherche textuelle
        if (!empty($filtres['search'])) {
            $where[] = '(p.nom LIKE ? OR p.matricule LIKE ? OR p.fonction LIKE ?)';
            $recherche = '%' . trim((string) $filtres['search']) . '%';
            $params[] = $recherche;
            $params[] = $recherche;
            $params[] = $recherche;
        }

        self::appliquerFiltreAnnée($filtres, $where, $params);

        $sql = "SELECT " . self::colonnesSelection() . "
                FROM profils p
                " . self::jointureDirection() . "
                WHERE " . implode(' AND ', $where) . "
                ORDER BY p.created_at DESC, p.id DESC";

        $résultats = Database::fetchAll($sql, $params);
        return array_map([self::class, 'formater'], $résultats);
    }

    /**
     * Trouve un utilisateur avec vérification du périmètre (direction).
     */
    public static function trouverScoped(int $id, array $utilisateurConnecté, bool $avecImage = false): array|false
    {
        $utilisateur = self::trouverParId($id, $avecImage);
        if (!$utilisateur) {
            return false;
        }

        DirectionScopeMiddleware::assertMêmeDirection($utilisateur['direction_id'], $utilisateurConnecté);
        return $utilisateur;
    }

    /**
     * Récupère uniquement l'image d'un utilisateur.
     */
    public static function trouverImageParId(int $id): array|false
    {
        $colonnes = ['p.image'];
        if (self::aColonne('direction_id')) {
            $colonnes[] = 'p.direction_id';
        } else {
            $colonnes[] = 'NULL AS direction_id';
        }

        $ligne = Database::fetchOne(
            "SELECT " . implode(', ', $colonnes) . "
             FROM profils p WHERE p.id = ? AND " . self::sqlNonSupprimé('p'),
            [$id]
        );

        if ($ligne && isset($ligne['direction_id'])) {
            $ligne['direction_id'] = $ligne['direction_id'] !== null ? (int) $ligne['direction_id'] : null;
        }

        return $ligne;
    }

    // ---------------------------------------------------------------
    // Création
    // ---------------------------------------------------------------

    /**
     * Crée un nouvel utilisateur.
     */
    public static function créer(array $données): array
    {
        $rôleNormalisé = Roles::normaliser($données['role_normalized'] ?? $données['role'] ?? Roles::UTILISATEUR);
        $données['role'] = $données['role'] ?? Roles::valeurAffichage($rôleNormalisé);
        $données['role_normalized'] = $rôleNormalisé;

        // Les superadmins n'ont pas de direction
        if ($rôleNormalisé === Roles::SUPERADMIN) {
            $données['direction_id'] = null;
        }

        $champs = [
            'matricule'    => $données['matricule'],
            'mot_de_passe' => password_hash($données['mot_de_passe'], PASSWORD_BCRYPT),
            'nom'          => $données['nom'],
            'role'         => $données['role'],
            'fonction'     => $données['fonction'],
            'telephone'    => $données['telephone'] ?? null,
            'image'        => $données['image'] ?? null,
            'compte_actif' => array_key_exists('compte_actif', $données) ? (int) (bool) $données['compte_actif'] : 1,
        ];

        // Champs optionnels (peuvent ne pas exister selon la version de la BD)
        foreach (['role_normalized', 'direction_id', 'created_by', 'prenom', 'email'] as $champOptionnel) {
            if (self::aColonne($champOptionnel) && array_key_exists($champOptionnel, $données)) {
                $champs[$champOptionnel] = $données[$champOptionnel];
            }
        }

        $colonnes = array_keys($champs);
        $placeholders = array_fill(0, count($colonnes), '?');

        $id = Database::insert(
            "INSERT INTO profils (`" . implode('`, `', $colonnes) . "`)
             VALUES (" . implode(', ', $placeholders) . ")",
            array_values($champs)
        );

        return self::trouverParId($id, true);
    }

    /**
     * Crée un utilisateur en forçant le périmètre (direction) si nécessaire.
     */
    public static function créerScoped(array $données, array $utilisateurConnecté): array
    {
        if (!DirectionScopeMiddleware::estSuperadmin($utilisateurConnecté)) {
            $données['direction_id'] = DirectionScopeMiddleware::getDirectionId($utilisateurConnecté);
            $données['created_by'] = $utilisateurConnecté['id'] ?? null;
        }

        return self::créer($données);
    }

    // ---------------------------------------------------------------
    // Mise à jour
    // ---------------------------------------------------------------

    /**
     * Met à jour un utilisateur.
     */
    public static function mettreÀJour(int $id, array $données): array|false
    {
        // Normaliser le rôle si présent
        if (array_key_exists('role', $données)) {
            $données['role_normalized'] = Roles::normaliser($données['role_normalized'] ?? $données['role']);
            $données['role'] = Roles::valeurAffichage($données['role']);
        }

        if (Roles::normaliser($données['role_normalized'] ?? $données['role'] ?? '') === Roles::SUPERADMIN) {
            $données['direction_id'] = null;
        }

        $champsAutorisés = ['matricule', 'nom', 'role', 'fonction', 'telephone', 'image'];
        foreach (['role_normalized', 'direction_id', 'created_by', 'prenom', 'email'] as $champOptionnel) {
            if (self::aColonne($champOptionnel)) {
                $champsAutorisés[] = $champOptionnel;
            }
        }

        $modifications = [];
        $params = [];

        foreach ($champsAutorisés as $champ) {
            if (array_key_exists($champ, $données)) {
                $modifications[] = "`{$champ}` = ?";
                $params[] = $données[$champ];
            }
        }

        // Mot de passe
        if (!empty($données['mot_de_passe'])) {
            $modifications[] = "mot_de_passe = ?";
            $params[] = password_hash($données['mot_de_passe'], PASSWORD_BCRYPT);
        }

        if (self::aColonne('updated_at')) {
            $modifications[] = "updated_at = CURRENT_TIMESTAMP";
        }

        if (empty($modifications)) {
            return false;
        }

        $params[] = $id;
        Database::executer(
            "UPDATE profils SET " . implode(', ', $modifications) . " WHERE id = ?",
            $params
        );

        return self::trouverParId($id, true);
    }

    /**
     * Met à jour un utilisateur avec vérification du périmètre.
     */
    public static function mettreÀJourScoped(int $id, array $données, array $utilisateurConnecté): array|false
    {
        $cible = self::trouverScoped($id, $utilisateurConnecté, true);
        if (!$cible) {
            return false;
        }

        if (!DirectionScopeMiddleware::estSuperadmin($utilisateurConnecté)) {
            unset($données['direction_id'], $données['created_by']);
        }

        if (Roles::normaliser($cible['role_normalized'] ?? $cible['role'] ?? '') === Roles::SUPERADMIN) {
            $données['direction_id'] = null;
        }

        return self::mettreÀJour($id, $données);
    }

    /**
     * Met à jour uniquement l'image de profil.
     */
    public static function mettreÀJourImage(int $id, string $image): array|false
    {
        $affecté = Database::executer(
            "UPDATE profils SET image = ? WHERE id = ?",
            [$image, $id]
        );

        if ($affecté === 0 && !self::trouverParId($id)) {
            return false;
        }

        return self::trouverParId($id, true);
    }

    /**
     * Supprime l'image de profil (la remet à NULL).
     */
    public static function supprimerImage(int $id): array|false
    {
        $affecté = Database::executer(
            "UPDATE profils SET image = NULL WHERE id = ?",
            [$id]
        );

        if ($affecté === 0 && !self::trouverParId($id)) {
            return false;
        }

        return self::trouverParId($id, true);
    }

    // ---------------------------------------------------------------
    // Suppression (logique)
    // ---------------------------------------------------------------

    /**
     * Supprime un utilisateur (logique si possible, physique sinon).
     */
    public static function supprimer(int $id): bool
    {
        if (self::aColonne('deleted_at')) {
            return Database::executer(
                "UPDATE profils SET deleted_at = CURRENT_TIMESTAMP, compte_actif = 0
                 WHERE id = ? AND deleted_at IS NULL",
                [$id]
            ) > 0;
        }

        return Database::executer("DELETE FROM profils WHERE id = ?", [$id]) > 0;
    }

    /**
     * Supprime un utilisateur avec vérification du périmètre.
     */
    public static function supprimerScoped(int $id, array $utilisateurConnecté): bool
    {
        if (!self::trouverScoped($id, $utilisateurConnecté)) {
            return false;
        }

        return self::supprimer($id);
    }

    // ---------------------------------------------------------------
    // Statut du compte
    // ---------------------------------------------------------------

    /**
     * Active/désactive le compte (bascule).
     */
    public static function basculerStatut(int $id): ?bool
    {
        $affecté = Database::executer(
            "UPDATE profils SET compte_actif = NOT compte_actif WHERE id = ?",
            [$id]
        );

        if ($affecté === 0) {
            return null;
        }

        $utilisateur = self::trouverParId($id);
        return $utilisateur ? (bool) $utilisateur['compte_actif'] : null;
    }

    /**
     * Définit le statut du compte (actif/inactif).
     */
    public static function définirStatut(int $id, bool $actif): ?bool
    {
        $affecté = Database::executer(
            "UPDATE profils SET compte_actif = ? WHERE id = ?",
            [(int) $actif, $id]
        );

        if ($affecté === 0 && !self::trouverParId($id)) {
            return null;
        }

        $utilisateur = self::trouverParId($id);
        return $utilisateur ? (bool) $utilisateur['compte_actif'] : null;
    }

    /**
     * Réinitialise le mot de passe d'un utilisateur.
     */
    public static function réinitialiserMotDePasse(int $id, string $nouveauMotDePasse): bool
    {
        return Database::executer(
            "UPDATE profils SET mot_de_passe = ? WHERE id = ?",
            [password_hash($nouveauMotDePasse, PASSWORD_BCRYPT), $id]
        ) > 0;
    }

    // ---------------------------------------------------------------
    // Vérifications
    // ---------------------------------------------------------------

    /**
     * Vérifie si un utilisateur existe dans une direction donnée.
     */
    public static function existeDansDirection(int $profilId, int $directionId): bool
    {
        if (!self::aColonne('direction_id')) {
            return true;
        }

        return (bool) Database::fetchColumn(
            "SELECT COUNT(*) FROM profils p
             WHERE p.id = ? AND p.direction_id = ? AND " . self::sqlNonSupprimé('p'),
            [$profilId, $directionId]
        );
    }

    // ---------------------------------------------------------------
    // Statistiques
    // ---------------------------------------------------------------

    /**
     * Compte le nombre total d'utilisateurs (global).
     */
    public static function compterGlobal(array $filtres = []): int
    {
        $where = [self::sqlNonSupprimé('p')];
        $params = [];
        self::appliquerFiltreAnnée($filtres, $where, $params);

        return (int) Database::fetchColumn(
            "SELECT COUNT(*) FROM profils p WHERE " . implode(' AND ', $where),
            $params
        );
    }

    /**
     * Compte les utilisateurs par direction.
     */
    public static function compterParDirection(): array
    {
        if (!self::aColonne('direction_id')) {
            return [];
        }

        return Database::fetchAll(
            "SELECT direction_id, COUNT(*) AS total
             FROM profils p
             WHERE " . self::sqlNonSupprimé('p') . "
             GROUP BY direction_id"
        );
    }

    /**
     * Crée un administrateur pour une direction spécifique.
     */
    public static function créerAdminPourDirection(int $directionId, array $données, array $superadmin): array
    {
        $données['role'] = 'Administrateur';
        $données['role_normalized'] = Roles::ADMIN;
        $données['direction_id'] = $directionId;
        $données['created_by'] = $superadmin['id'] ?? null;
        return self::créer($données);
    }

    // ---------------------------------------------------------------
    // Alias anglais pour compatibilité ascendante
    // (les anciens contrôleurs utilisent encore ces noms)
    // ---------------------------------------------------------------

    public static function findById(int $id, bool $includeImage = false) { return self::trouverParId($id, $includeImage); }
    public static function findByMatricule(string $matricule) { return self::trouverParMatricule($matricule); }
    public static function findScoped(int $id, array $user, bool $img = false) { return self::trouverScoped($id, $user, $img); }
    public static function findImageById(int $id) { return self::trouverImageParId($id); }
    public static function create(array $data) { return self::créer($data); }
    public static function createScoped(array $data, array $user) { return self::créerScoped($data, $user); }
    public static function update(int $id, array $data) { return self::mettreÀJour($id, $data); }
    public static function updateScoped(int $id, array $data, array $user) { return self::mettreÀJourScoped($id, $data, $user); }
    public static function updateImage(int $id, string $image) { return self::mettreÀJourImage($id, $image); }
    public static function deleteImage(int $id) { return self::supprimerImage($id); }
    public static function delete(int $id) { return self::supprimer($id); }
    public static function deleteScoped(int $id, array $user) { return self::supprimerScoped($id, $user); }
    public static function toggleStatus(int $id) { return self::basculerStatut($id); }
    public static function setStatus(int $id, bool $active) { return self::définirStatut($id, $active); }
    public static function resetPassword(int $id, string $pwd) { return self::réinitialiserMotDePasse($id, $pwd); }
    public static function existsInDirection(int $pid, int $did) { return self::existeDansDirection($pid, $did); }
    public static function countGlobal(array $f = []) { return self::compterGlobal($f); }
    public static function countByDirection() { return self::compterParDirection(); }
    public static function createAdminForDirection(int $did, array $d, array $u) { return self::créerAdminPourDirection($did, $d, $u); }
}
