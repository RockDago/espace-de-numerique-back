<?php

/**
 * ---------------------------------------------------------------
 * AuthMiddleware - Authentification par token JWT
 * ---------------------------------------------------------------
 *
 * Vérifie que la requête contient un token JWT valide dans
 * l'en-tête Authorization: Bearer <token>.
 * Retourne l'utilisateur authentifié ou envoie une erreur 401.
 */

class AuthMiddleware
{
    /**
     * Vérifie le token JWT et retourne l'utilisateur authentifié.
     *
     * @param  Request|null $requête (Optionnel) Requête HTTP
     * @return array Données de l'utilisateur authentifié
     */
    public static function vérifier(?Request $requête = null): array
    {
        if ($requête === null) {
            $requête = new Request();
        }

        // Récupérer le token Bearer depuis l'en-tête Authorization
        $token = $requête->token();
        if ($token === '') {
            Response::nonAuthentifié('Token Bearer manquant');
        }

        // Décoder le token JWT
        $config = require __DIR__ . '/../../config/app.php';

        try {
            $payload = Jwt::decoder($token, $config['jwt']['secret']);
        } catch (Exception $e) {
            Response::nonAuthentifié('Token invalide ou expiré');
        }

        // Charger l'utilisateur depuis la base de données
        $utilisateur = User::trouverParId((int) $payload['sub']);

        if (!$utilisateur) {
            Response::nonAuthentifié('Utilisateur introuvable');
        }

        // Vérifier que le compte est actif
        if (isset($utilisateur['compte_actif']) && !$utilisateur['compte_actif']) {
            Response::accèsRefusé('Compte désactivé');
        }

        // Vérifier la direction rattachée (sauf pour superadmin)
        $utilisateur['role_normalized'] = Roles::normaliser(
            $utilisateur['role_normalized'] ?? $utilisateur['role'] ?? ''
        );

        if (!Roles::estSuperadmin($utilisateur)) {
            $directionId = $utilisateur['direction_id'] ?? null;
            if ($directionId === null || (int) $directionId <= 0) {
                Response::accèsRefusé('Aucune direction rattachée à ce compte');
            }

            if (Schema::tableExists('directions') && !Direction::estActive((int) $directionId)) {
                Response::accèsRefusé('Direction inactive');
            }
        }

        return $utilisateur;
    }

    /**
     * Configure un middleware qui exige un ou plusieurs rôles spécifiques.
     *
     * Exemple : AuthMiddleware::exigerRôle(['admin', 'superadmin'])
     *
     * @param  array    $rôles Liste des rôles autorisés
     * @return callable Middleware à passer au Router
     */
    public static function exigerRôle(array $rôles): callable
    {
        return function (Request $requête) use ($rôles): void {
            $utilisateur = self::vérifier($requête);
            $rôle = Roles::normaliser(
                $utilisateur['role_normalized'] ?? $utilisateur['role'] ?? ''
            );

            if (!in_array($rôle, array_map([Roles::class, 'normaliser'], $rôles), true)) {
                Response::accèsRefusé('Vous n\'avez pas les droits nécessaires');
            }

            // Stocker l'utilisateur dans la requête pour les contrôleurs
            $requête->setParametres(array_merge(
                $requête->parametres(),
                ['_utilisateur' => $utilisateur]
            ));
        };
    }
}
