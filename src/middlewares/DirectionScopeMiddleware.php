<?php

/**
 * ---------------------------------------------------------------
 * DirectionScopeMiddleware - Gestion du périmètre par direction
 * ---------------------------------------------------------------
 *
 * Permet aux modèles de filtrer les données selon la direction
 * de l'utilisateur connecté. Les superadmins voient tout,
 * les autres utilisateurs ne voient que leur direction.
 */

class DirectionScopeMiddleware
{
    /**
     * Vérifie si l'utilisateur est un superadmin.
     */
    public static function estSuperadmin(array $utilisateur): bool
    {
        return Roles::estSuperadmin($utilisateur);
    }

    /**
     * Retourne l'ID de direction de l'utilisateur.
     * Pour les utilisateurs non-superadmin, la direction est obligatoire.
     *
     * @param  array  $utilisateur Données de l'utilisateur
     * @return int|null
     */
    public static function getDirectionId(array $utilisateur): ?int
    {
        if (self::estSuperadmin($utilisateur)) {
            return isset($utilisateur['direction_id']) ? (int) $utilisateur['direction_id'] : null;
        }

        $directionId = $utilisateur['direction_id'] ?? null;
        if ($directionId === null || (int) $directionId <= 0) {
            Response::accèsRefusé('Aucune direction rattachée à votre compte');
        }

        return (int) $directionId;
    }

    /**
     * Vérifie qu'une ressource appartient à la même direction que l'utilisateur.
     * Les superadmins sont exemptés de cette vérification.
     *
     * @param  mixed $idDirectionRessource ID de la direction de la ressource
     * @param  array $utilisateur          Données de l'utilisateur
     */
    public static function assertMêmeDirection(mixed $idDirectionRessource, array $utilisateur): void
    {
        if (self::estSuperadmin($utilisateur)) {
            return;
        }

        if ((int) $idDirectionRessource !== self::getDirectionId($utilisateur)) {
            Response::nonTrouvé('Ressource introuvable');
        }
    }

    /**
     * Force l'ID de direction dans les données pour les utilisateurs non-superadmin.
     *
     * @param  array $données     Données à modifier
     * @param  array $utilisateur Utilisateur connecté
     * @return array              Données avec direction_id forcé
     */
    public static function forcerDirection(array $données, array $utilisateur): array
    {
        if (!self::estSuperadmin($utilisateur)) {
            $données['direction_id'] = self::getDirectionId($utilisateur);
        }

        return $données;
    }

    /**
     * Génère une clause WHERE pour filtrer par direction.
     * Utilisé par les modèles dans leurs requêtes SQL.
     *
     * @param  array  $utilisateur Utilisateur connecté
     * @param  array  $params      Référence au tableau des paramètres (sera complété)
     * @param  string $alias       Alias de la table (ex: 'p', 'a')
     * @return string              Clause SQL (ex: "p.direction_id = ?")
     */
    public static function clauseWhere(array $utilisateur, array &$params, string $alias = ''): string
    {
        if (self::estSuperadmin($utilisateur)) {
            return '1 = 1';
        }

        $prefixe = $alias ? "{$alias}." : '';
        $params[] = self::getDirectionId($utilisateur);
        return "{$prefixe}direction_id = ?";
    }
}
