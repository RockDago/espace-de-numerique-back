<?php

/**
 * ===============================================================
 * Roles - Constantes et utilitaires de gestion des rôles
 * ===============================================================
 *
 * Cette classe définit tous les rôles disponibles dans
 * l'application sous forme de constantes typées (string).
 *
 * Hiérarchie des rôles (du plus élevé au plus bas) :
 *
 *   1. SUPERADMIN  → Accès total à toutes les directions
 *   2. ADMIN       → Gère une direction spécifique
 *   3. PERSONNEL   → Consultation + édition limitée
 *   4. UTILISATEUR → Consultation uniquement
 *
 * La classe fournit également :
 *   - Un système de normalisation (insensible à la casse)
 *   - Un mapping d'alias pour la compatibilité ascendante
 *     (ex: 'superadmin' → Roles::SUPERADMIN)
 *   - Des méthodes de vérification de rôle (estSuperadmin, etc.)
 *
 * Utilisation typique :
 *
 *   // Vérifier si un utilisateur a le bon rôle
 *   if (Roles::estSuperadmin($utilisateur)) {
 *       // Accès superadmin
 *   }
 *
 *   // Normaliser un rôle depuis une source externe
 *   $role = Roles::normaliser('Administrateur');
 *   // → 'admin'
 *
 *   // Vérifier le niveau hiérarchique
 *   if (Roles::aAccès('admin', 'utilisateur')) {
 *       // admin ≥ utilisateur → true
 *   }
 * ===============================================================
 */

class Roles
{
    // ---------------------------------------------------------------
    // Constantes de rôles
    // ---------------------------------------------------------------

    /**
     * Super-administrateur : accès complet à toutes les fonctionnalités
     * et à toutes les directions. Peut gérer les administrateurs,
     * les directions, et voir toutes les données sans restriction.
     */
    public const SUPERADMIN = 'superadmin';

    /**
     * Administrateur de direction : gère les utilisateurs et les
     * activités de sa direction uniquement.
     */
    public const ADMIN = 'admin';

    /**
     * Personnel : peut consulter et modifier certaines ressources
     * dans sa direction, avec des privilèges limités.
     */
    public const PERSONNEL = 'personnel';

    /**
     * Utilisateur de base : accès en lecture seule. Rôle par défaut
     * attribué aux nouveaux comptes.
     */
    public const UTILISATEUR = 'utilisateur';

    // ---------------------------------------------------------------
    // Table de correspondance (alias → rôle normalisé)
    // ---------------------------------------------------------------

    /**
     * Mapping des alias pour normaliser les rôles saisis sous
     * différentes formes (français/anglais, casse variable).
     *
     * @var array<string, string>
     */
    private const TABLE_ALIAS = [
        'superadmin'          => self::SUPERADMIN,
        'super admin'         => self::SUPERADMIN,
        'super_admin'         => self::SUPERADMIN,
        'administrateur'      => self::ADMIN,
        'admin'               => self::ADMIN,
        'personnel'           => self::PERSONNEL,
        'staff'               => self::PERSONNEL,
        'simple utilisateur'  => self::UTILISATEUR,
        'utilisateur'         => self::UTILISATEUR,
        'user'                => self::UTILISATEUR,
        'member'              => self::UTILISATEUR,
    ];

    // ---------------------------------------------------------------
    // Normalisation et validation
    // ---------------------------------------------------------------

    /**
     * Normalise un rôle : insensible à la casse, gère les alias
     * français et anglais.
     *
     * Si le rôle n'est pas reconnu, retourne la version en
     * minuscules plutôt que null, pour éviter les erreurs
     * en cascade dans les contrôleurs.
     *
     * @param  string|null $rôle Le rôle à normaliser (ex: "Administrateur")
     * @return string            Le rôle normalisé (ex: "admin")
     *
     * Exemple :
     *   Roles::normaliser("Administrateur") → "admin"
     *   Roles::normaliser("SUPERADMIN")     → "superadmin"
     *   Roles::normaliser("Staff")          → "personnel"
     */
    public static function normaliser(?string $rôle): string
    {
        $rôleNormalisé = strtolower(trim((string) $rôle));

        // 1. Vérifier si c'est déjà un rôle valide
        if (in_array($rôleNormalisé, self::tous(), true)) {
            return $rôleNormalisé;
        }

        // 2. Chercher dans les alias
        return self::TABLE_ALIAS[$rôleNormalisé] ?? $rôleNormalisé;
    }

    /**
     * Vérifie si un rôle est valide (présent dans la liste des rôles
     * officiels définis par les constantes de cette classe).
     *
     * @param  string|null $rôle Le rôle à vérifier
     * @return bool              true si le rôle est reconnu
     *
     * Exemple :
     *   Roles::estValide('admin')        → true
     *   Roles::estValide('superadmin')   → true
     *   Roles::estValide('inconnu')      → false
     */
    public static function estValide(?string $rôle): bool
    {
        return in_array(self::normaliser($rôle), self::tous(), true);
    }

    /**
     * Retourne tous les rôles disponibles sous forme de tableau.
     * Utile pour les listes déroulantes, les validations, etc.
     *
     * @return array<int, string> Tableau des constantes de rôles
     */
    public static function tous(): array
    {
        return [
            self::SUPERADMIN,
            self::ADMIN,
            self::PERSONNEL,
            self::UTILISATEUR,
        ];
    }

    /**
     * Retourne la valeur "legacy" (affichable) d'un rôle.
     *
     * Transforme un rôle technique en libellé lisible
     * pour l'interface utilisateur.
     *
     * @param  string|null $rôle Le rôle technique (ex: "admin")
     * @return string            Le libellé affichable (ex: "Administrateur")
     *
     * Exemple :
     *   Roles::valeurAffichage('admin')         → "Administrateur"
     *   Roles::valeurAffichage('utilisateur')   → "Simple utilisateur"
     */
    public static function valeurAffichage(?string $rôle): string
    {
        return match (self::normaliser($rôle)) {
            self::SUPERADMIN  => 'Super administrateur',
            self::ADMIN       => 'Administrateur',
            self::PERSONNEL   => 'Personnel',
            default           => 'Simple utilisateur',
        };
    }

    // ---------------------------------------------------------------
    // Vérifications de rôle sur un utilisateur
    // ---------------------------------------------------------------

    /**
     * Vérifie si l'utilisateur est un super administrateur.
     *
     * Lit d'abord 'role_normalized' (champ normalisé), puis
     * 'role' (champ brut) si le premier est absent, assurant
     * la compatibilité avec les anciennes données.
     *
     * @param  array $utilisateur Tableau de l'utilisateur (doit contenir 'role' ou 'role_normalized')
     * @return bool               true si superadmin
     */
    public static function estSuperadmin(array $utilisateur): bool
    {
        $role = $utilisateur['role_normalized'] ?? $utilisateur['role'] ?? '';
        return self::normaliser($role) === self::SUPERADMIN;
    }

    /**
     * Vérifie si l'utilisateur est un administrateur de direction.
     *
     * @param  array $utilisateur Tableau de l'utilisateur
     * @return bool               true si admin
     */
    public static function estAdmin(array $utilisateur): bool
    {
        $role = $utilisateur['role_normalized'] ?? $utilisateur['role'] ?? '';
        return self::normaliser($role) === self::ADMIN;
    }

    /**
     * Vérifie si l'utilisateur est admin OU superadmin.
     *
     * Méthode pratique pour les endpoints accessibles
     * aux deux niveaux hiérarchiques les plus élevés.
     *
     * @param  array $utilisateur Tableau de l'utilisateur
     * @return bool               true si admin ou superadmin
     */
    public static function estAdminOuSuperadmin(array $utilisateur): bool
    {
        $rôle = self::normaliser($utilisateur['role_normalized'] ?? $utilisateur['role'] ?? '');
        return in_array($rôle, [self::ADMIN, self::SUPERADMIN], true);
    }

    /**
     * Vérifie si le rôle de l'utilisateur a un niveau d'accès
     * supérieur ou égal au niveau minimum requis.
     *
     * Hiérarchie : superadmin > admin > personnel > utilisateur
     *
     * @param  array  $utilisateur Tableau de l'utilisateur
     * @param  string $minimum     Rôle minimum requis
     * @return bool                true si l'utilisateur a accès
     *
     * Exemple :
     *   Roles::aAccès(utilisateurAdmin, 'personnel') → true
     *   Roles::aAccès(utilisateurSimple, 'admin')    → false
     */
    public static function aAccès(array $utilisateur, string $minimum): bool
    {
        $rôle    = self::normaliser($utilisateur['role_normalized'] ?? $utilisateur['role'] ?? '');
        $minimum = self::normaliser($minimum);

        if (!in_array($rôle, self::tous(), true) || !in_array($minimum, self::tous(), true)) {
            return false;
        }

        $hiérarchie = [
            self::SUPERADMIN => 4,
            self::ADMIN      => 3,
            self::PERSONNEL  => 2,
            self::UTILISATEUR => 1,
        ];

        return ($hiérarchie[$rôle] ?? 0) >= ($hiérarchie[$minimum] ?? 0);
    }
}
