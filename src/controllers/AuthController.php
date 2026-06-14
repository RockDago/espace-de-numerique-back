<?php

/**
 * ---------------------------------------------------------------
 * AuthController - Authentification des utilisateurs
 * ---------------------------------------------------------------
 *
 * Gère la connexion (login), la récupération du profil connecté,
 * et la déconnexion.
 */

class AuthController
{
    /** Longueur du matricule (6 chiffres) */
    private const LONGUEUR_MATRICULE = 6;

    /** Taille max du mot de passe */
    private const PASSWORD_MAX = 16;

    /** Rate limiting : tentatives max */
    private const RATE_LIMIT_MAX = 5;

    /** Rate limiting : fenêtre en secondes (15 minutes) */
    private const RATE_LIMIT_FENÊTRE = 900;

    // ---------------------------------------------------------------
    // Connexion
    // ---------------------------------------------------------------

    /**
     * Authentifie un utilisateur avec son matricule et mot de passe.
     *
     * POST /api/login
     * Corps : { "matricule": "123456", "mot_de_passe": "..." }
     */
    public function login(Request $req): void
    {
        $input = $req->corps();

        // Rate limiting basé sur l'IP
        $ip = $req->ip();
        $limiteur = new RateLimiter('login', self::RATE_LIMIT_MAX, self::RATE_LIMIT_FENÊTRE);
        if ($limiteur->aAtteintLaLimite($ip)) {
            Response::erreur(
                'Trop de tentatives de connexion. Réessayez dans 15 minutes.',
                429
            );
        }

        // Vérifier la présence des champs obligatoires
        if (!isset($input['matricule']) || !isset($input['mot_de_passe'])) {
            $limiteur->enregistrer($ip);
            Response::validationErreur('Matricule et mot de passe requis');
        }

        // Nettoyer et valider le matricule (6 chiffres)
        $matricule = preg_replace('/\D/', '', (string) $input['matricule']);
        $motDePasse = (string) $input['mot_de_passe'];

        if (strlen($matricule) !== self::LONGUEUR_MATRICULE) {
            $limiteur->enregistrer($ip);
            Response::validationErreur('Le matricule doit contenir exactement 6 chiffres');
        }

        if ($motDePasse === '' || strlen($motDePasse) > self::PASSWORD_MAX) {
            $limiteur->enregistrer($ip);
            Response::validationErreur('Mot de passe invalide');
        }

        // Rechercher l'utilisateur par matricule
        $utilisateur = User::trouverParMatricule($matricule);

        if (!$utilisateur || !password_verify($motDePasse, $utilisateur['mot_de_passe'])) {
            $limiteur->enregistrer($ip);

            // Journaliser l'échec de connexion
            if (Schema::tableExists('audit_logs')) {
                AuditLog::journaliser(
                    $utilisateur ?: ['id' => null, 'direction_id' => null],
                    'login_failed',
                    'profil',
                    $utilisateur['id'] ?? null,
                    ['ip' => $ip, 'matricule' => $matricule]
                );
            }

            Response::json(['message' => 'Identifiant ou mot de passe incorrect'], 401);
        }

        // Vérifier que le compte est actif
        if (!$utilisateur['compte_actif']) {
            Response::accèsRefusé('Votre compte est désactivé. Veuillez contacter l\'administrateur.');
        }

        // Normaliser le rôle
        $utilisateur['role_normalized'] = Roles::normaliser(
            $utilisateur['role_normalized'] ?? $utilisateur['role'] ?? ''
        );

        // Vérifier la direction (sauf superadmin)
        if (!Roles::estSuperadmin($utilisateur)) {
            $directionId = $utilisateur['direction_id'] ?? null;
            if ($directionId === null || (int) $directionId <= 0) {
                Response::accèsRefusé('Aucune direction n\'est rattachée à ce compte');
            }

            if (Schema::tableExists('directions') && !Direction::estActive((int) $directionId)) {
                Response::accèsRefusé('Votre direction est inactive. Veuillez contacter le superadmin.');
            }
        }

        // Générer le token JWT
        $config = require __DIR__ . '/../../config/app.php';

        $payload = [
            'sub'            => (int) $utilisateur['id'],
            'matricule'      => $utilisateur['matricule'],
            'role'           => $utilisateur['role'],
            'role_normalized' => $utilisateur['role_normalized'],
            'direction_id'   => $utilisateur['direction_id'] ?? null,
            'iat'            => time(),
            'exp'            => time() + $config['jwt']['expiration'],
        ];

        $token = Jwt::encoder($payload, $config['jwt']['secret']);

        // Retirer les données sensibles de la réponse
        unset($utilisateur['mot_de_passe'], $utilisateur['image']);

        // Journaliser la connexion superadmin
        if (Roles::estSuperadmin($utilisateur)) {
            AuditLog::journaliser($utilisateur, 'login_superadmin', 'profil', $utilisateur['id']);
        }

        Response::succès([
            'profil' => $utilisateur,
            'token'  => $token,
        ]);
    }

    // ---------------------------------------------------------------
    // Profil connecté
    // ---------------------------------------------------------------

    /**
     * Retourne les informations de l'utilisateur connecté.
     *
     * GET /api/me
     */
    public function me(Request $req): void
    {
        $utilisateur = AuthMiddleware::vérifier($req);
        unset($utilisateur['mot_de_passe']);
        Response::succès($utilisateur);
    }

    // ---------------------------------------------------------------
    // Déconnexion
    // ---------------------------------------------------------------

    /**
     * Déconnecte l'utilisateur (côté client, pas de traitement serveur).
     *
     * POST /api/logout
     */
    public function logout(Request $req): void
    {
        Response::succès(['message' => 'Déconnecté avec succès']);
    }
}
