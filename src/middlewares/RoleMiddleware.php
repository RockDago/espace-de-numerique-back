<?php

/**
 * ---------------------------------------------------------------
 * RoleMiddleware - Vérification des droits d'accès par rôle
 * ---------------------------------------------------------------
 *
 * Vérifie que l'utilisateur authentifié possède le rôle requis
 * pour accéder à une ressource.
 */

class RoleMiddleware
{
    /**
     * Vérifie que l'utilisateur possède au moins un des rôles donnés.
     *
     * @param  array $utilisateur Données de l'utilisateur
     * @param  array $rôles       Liste des rôles autorisés
     * @return array              L'utilisateur si autorisé, sinon erreur 403
     */
    public static function exiger(array $utilisateur, array $rôles): array
    {
        $rôle = Roles::normaliser(
            $utilisateur['role_normalized'] ?? $utilisateur['role'] ?? ''
        );
        $rôlesNormalisés = array_map([Roles::class, 'normaliser'], $rôles);

        if (!in_array($rôle, $rôlesNormalisés, true)) {
            Response::accèsRefusé('Accès refusé : rôle insuffisant');
        }

        return $utilisateur;
    }

    /**
     * Exige le rôle superadmin uniquement.
     */
    public static function exigerSuperadmin(array $utilisateur): array
    {
        return self::exiger($utilisateur, [Roles::SUPERADMIN]);
    }

    /**
     * Exige le rôle admin ou superadmin.
     */
    public static function exigerAdminOuSuperadmin(array $utilisateur): array
    {
        return self::exiger($utilisateur, [Roles::ADMIN, Roles::SUPERADMIN]);
    }

    /**
     * Vérifie si l'utilisateur peut gérer les comptes (admin ou superadmin).
     */
    public static function peutGérerUtilisateurs(array $utilisateur): bool
    {
        $rôle = Roles::normaliser(
            $utilisateur['role_normalized'] ?? $utilisateur['role'] ?? ''
        );
        return in_array($rôle, [Roles::ADMIN, Roles::SUPERADMIN], true);
    }
}
