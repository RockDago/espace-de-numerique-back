<?php

/**
 * ---------------------------------------------------------------
 * SuperAdminController - Administration générale (superadmin)
 * ---------------------------------------------------------------
 *
 * Gère les fonctionnalités réservées au superadmin :
 * - Statistiques globales
 * - Gestion des directions (CRUD, statut, restauration)
 * - Gestion des administrateurs (CRUD par direction)
 * - Vue globale des profils et activités
 *
 * Accès : superadmin uniquement
 */

class SuperAdminController
{
    // ---------------------------------------------------------------
    // Constantes
    // ---------------------------------------------------------------

    private const PASSWORD_MIN = 8;
    private const PASSWORD_MAX = 16;

    // ---------------------------------------------------------------
    // Utilitaires
    // ---------------------------------------------------------------

    /**
     * Récupère l'utilisateur connecté et vérifie qu'il est superadmin.
     */
    private function superadminConnecté(Request $req): array
    {
        $utilisateur = AuthMiddleware::vérifier($req);
        return RoleMiddleware::exigerSuperadmin($utilisateur);
    }

    /**
     * Longueur d'une chaîne UTF-8.
     */
    private function longueurTexte(string $valeur): int
    {
        return function_exists('mb_strlen') ? mb_strlen($valeur, 'UTF-8') : strlen($valeur);
    }

    /**
     * Valide la longueur d'un champ texte.
     */
    private function validerLongueur(string $champ, string $valeur, int $min, int $max): void
    {
        $longueur = $this->longueurTexte($valeur);
        if ($longueur < $min) {
            Response::validationErreur("{$champ} doit contenir au moins {$min} caractères");
        }
        if ($longueur > $max) {
            Response::validationErreur("{$champ} ne doit pas dépasser {$max} caractères");
        }
    }

    /**
     * Valide la complexité du mot de passe.
     */
    private function validerMotDePasse(string $motDePasse): void
    {
        $aMajuscule = preg_match('/[A-Z]/', $motDePasse);
        $aChiffre   = preg_match('/[0-9]/', $motDePasse);
        $aCaractèreSpecial = preg_match('/[!@#$%^&*(),.?":{}|<>]/', $motDePasse);

        if (strlen($motDePasse) < self::PASSWORD_MIN
            || strlen($motDePasse) > self::PASSWORD_MAX
            || !$aMajuscule || !$aChiffre || !$aCaractèreSpecial) {
            Response::validationErreur('Mot de passe trop faible');
        }
    }

    /**
     * Valide les données d'une direction.
     */
    private function validerPayloadDirection(array $input, bool $partiel = false): array
    {
        $payload = [];

        if (!$partiel || array_key_exists('nom', $input)) {
            $payload['nom'] = trim((string) ($input['nom'] ?? ''));
            $this->validerLongueur('Le nom', $payload['nom'], 3, 150);
        }

        if (!$partiel || array_key_exists('code', $input)) {
            $payload['code'] = strtoupper(trim((string) ($input['code'] ?? '')));
            $this->validerLongueur('Le code', $payload['code'], 2, 50);
            if (!preg_match('/^[A-Z0-9_-]+$/', $payload['code'])) {
                Response::validationErreur('Le code ne doit contenir que lettres, chiffres, tirets ou underscores');
            }
        }

        foreach (['description', 'email', 'telephone', 'adresse'] as $champ) {
            if (array_key_exists($champ, $input)) {
                $payload[$champ] = trim((string) $input[$champ]);
            }
        }

        if (isset($payload['description']) && $this->longueurTexte($payload['description']) > 250) {
            Response::validationErreur('La description ne doit pas dépasser 250 caractères');
        }
        if (isset($payload['email']) && $payload['email'] !== '' && !filter_var($payload['email'], FILTER_VALIDATE_EMAIL)) {
            Response::validationErreur('Email invalide');
        }
        if (isset($payload['telephone']) && $this->longueurTexte($payload['telephone']) > 50) {
            Response::validationErreur('Téléphone invalide');
        }
        if (isset($payload['adresse']) && $this->longueurTexte($payload['adresse']) > 255) {
            Response::validationErreur('Adresse trop longue');
        }

        if (array_key_exists('active', $input)) {
            $payload['active'] = (bool) $input['active'];
        }

        return $payload;
    }

    /**
     * Valide les données d'un administrateur.
     */
    private function validerPayloadAdmin(array $input, bool $estCreation): array
    {
        $payload = [
            'matricule'       => preg_replace('/\D/', '', (string) ($input['matricule'] ?? '')),
            'nom'             => trim((string) ($input['nom'] ?? '')),
            'fonction'        => trim((string) ($input['fonction'] ?? 'Administrateur')),
            'telephone'       => isset($input['telephone']) ? preg_replace('/\D/', '', (string) $input['telephone']) : null,
            'role'            => 'Administrateur',
            'role_normalized' => Roles::ADMIN,
        ];

        if (strlen($payload['matricule']) !== 6) {
            Response::validationErreur('Matricule invalide (6 chiffres requis)');
        }

        $this->validerLongueur('Le nom', $payload['nom'], 2, 80);
        $this->validerLongueur('La fonction', $payload['fonction'], 2, 120);

        if ($payload['telephone'] !== null && $payload['telephone'] !== '' && strlen($payload['telephone']) !== 10) {
            Response::validationErreur('Téléphone invalide (10 chiffres requis)');
        }

        $motDePasse = (string) ($input['mot_de_passe'] ?? '');
        if ($estCreation || $motDePasse !== '') {
            $this->validerMotDePasse($motDePasse);
            $payload['mot_de_passe'] = $motDePasse;
        }

        return $payload;
    }

    // ---------------------------------------------------------------
    // Routes - Statistiques
    // ---------------------------------------------------------------

    /**
     * Statistiques globales.
     *
     * GET /api/superadmin/stats
     */
    public function stats(Request $req): void
    {
        $superadmin = $this->superadminConnecté($req);
        $filtres = $req->query();

        $filtresAdmin = $filtres;
        $filtresAdmin['admin_only'] = true;

        $directions = Direction::tous($filtres);
        $admins = User::getAllScoped($superadmin, $filtresAdmin);
        $activitésRécentes = array_slice(Activite::getAllScoped($superadmin, $filtres), 0, 5);

        Response::succès([
            'directions' => [
                'total'    => count($directions),
                'active'   => count(array_filter($directions, static fn($d) => (bool) $d['active'])),
                'inactive' => count(array_filter($directions, static fn($d) => !(bool) $d['active'])),
            ],
            'admins_total'     => count($admins),
            'profils_total'    => User::compterGlobal($filtres),
            'activites_total'  => Activite::compterGlobalPourSuperadmin($filtres),
            'by_direction'     => $directions,
            'recent_activites' => $activitésRécentes,
        ]);
    }

    // ---------------------------------------------------------------
    // Routes - Directions
    // ---------------------------------------------------------------

    /**
     * Liste toutes les directions.
     *
     * GET /api/superadmin/directions
     */
    public function directions(Request $req): void
    {
        $this->superadminConnecté($req);
        Response::succès(Direction::tous($req->query()));
    }

    /**
     * Détail d'une direction.
     *
     * GET /api/superadmin/directions/{id}
     */
    public function direction(Request $req): void
    {
        $this->superadminConnecté($req);
        $direction = Direction::trouver((int) $req->param('id'));

        if (!$direction) {
            Response::nonTrouvé('Direction non trouvée');
        }

        Response::succès($direction);
    }

    /**
     * Crée une nouvelle direction.
     *
     * POST /api/superadmin/directions
     */
    public function createDirection(Request $req): void
    {
        $superadmin = $this->superadminConnecté($req);
        $payload = $this->validerPayloadDirection($req->corps());

        // Vérifier l'unicité du code
        if (Direction::trouverParCode($payload['code'])) {
            Response::conflit('Ce code direction existe déjà');
        }

        try {
            $direction = Direction::créer($payload, (int) $superadmin['id']);
            AuditLog::journaliser($superadmin, 'direction_create', 'direction', $direction['id']);
            Response::créée($direction);
        } catch (Exception $e) {
            Response::erreurServeur('Erreur lors de la création de la direction');
        }
    }

    /**
     * Met à jour une direction.
     *
     * PUT /api/superadmin/directions/{id}
     */
    public function updateDirection(Request $req): void
    {
        $superadmin = $this->superadminConnecté($req);
        $directionId = (int) $req->param('id');

        if (!Direction::trouver($directionId)) {
            Response::nonTrouvé('Direction non trouvée');
        }

        $payload = $this->validerPayloadDirection($req->corps(), true);

        // Vérifier l'unicité du code si modifié
        if (isset($payload['code'])) {
            $existante = Direction::trouverParCode($payload['code']);
            if ($existante && (int) $existante['id'] !== $directionId) {
                Response::conflit('Ce code direction existe déjà');
            }
        }

        $miseÀJour = Direction::mettreÀJour($directionId, $payload);
        AuditLog::journaliser($superadmin, 'direction_update', 'direction', $directionId);
        Response::succès($miseÀJour);
    }

    /**
     * Active ou désactive une direction.
     *
     * PATCH /api/superadmin/directions/{id}/status
     */
    public function directionStatus(Request $req): void
    {
        $superadmin = $this->superadminConnecté($req);
        $directionId = (int) $req->param('id');

        if (!Direction::trouver($directionId)) {
            Response::nonTrouvé('Direction non trouvée');
        }

        $input = $req->corps();
        $actif = (bool) ($input['active'] ?? true);

        $miseÀJour = Direction::définirActif($directionId, $actif);
        AuditLog::journaliser($superadmin, 'direction_status_update', 'direction', $directionId, [
            'active' => $actif,
        ]);
        Response::succès($miseÀJour);
    }

    /**
     * Supprime logiquement une direction.
     *
     * DELETE /api/superadmin/directions/{id}
     */
    public function deleteDirection(Request $req): void
    {
        $superadmin = $this->superadminConnecté($req);
        $directionId = (int) $req->param('id');

        if (!Direction::trouver($directionId)) {
            Response::nonTrouvé('Direction non trouvée');
        }

        $supprimé = Direction::supprimerSoft($directionId);
        if ($supprimé) {
            AuditLog::journaliser($superadmin, 'direction_delete_soft', 'direction', $directionId);
        }

        if ($supprimé) {
            Response::succès(['message' => 'Direction désactivée']);
        } else {
            Response::nonTrouvé('Direction non trouvée');
        }
    }

    /**
     * Restaure une direction supprimée.
     *
     * POST /api/superadmin/directions/{id}/restore
     */
    public function restoreDirection(Request $req): void
    {
        $superadmin = $this->superadminConnecté($req);
        $direction = Direction::restaurer((int) $req->param('id'));

        if (!$direction) {
            Response::nonTrouvé('Direction non trouvée');
        }

        AuditLog::journaliser($superadmin, 'direction_restore', 'direction', (int) $req->param('id'));
        Response::succès($direction);
    }

    // ---------------------------------------------------------------
    // Routes - Administrateurs
    // ---------------------------------------------------------------

    /**
     * Crée un administrateur pour une direction.
     *
     * POST /api/superadmin/directions/{id}/admins
     */
    public function createAdminForDirection(Request $req): void
    {
        $superadmin = $this->superadminConnecté($req);
        $directionId = (int) $req->param('id');

        if (!Direction::existe($directionId)) {
            Response::nonTrouvé('Direction non trouvée');
        }

        $payload = $this->validerPayloadAdmin($req->corps(), true);

        if (User::trouverParMatricule($payload['matricule'])) {
            Response::conflit('Ce matricule est déjà utilisé');
        }

        $admin = User::créerAdminPourDirection($directionId, $payload, $superadmin);
        AuditLog::journaliser($superadmin, 'admin_create', 'profil', $admin['id'], [
            'direction_id' => $directionId,
        ]);
        Response::créée($admin);
    }

    /**
     * Liste tous les administrateurs.
     *
     * GET /api/superadmin/admins
     */
    public function admins(Request $req): void
    {
        $superadmin = $this->superadminConnecté($req);
        $filtres = $req->query();
        $filtres['admin_only'] = true;
        Response::succès(User::getAllScoped($superadmin, $filtres));
    }

    /**
     * Met à jour un administrateur.
     *
     * PUT /api/superadmin/admins/{id}
     */
    public function updateAdmin(Request $req): void
    {
        $superadmin = $this->superadminConnecté($req);
        $adminId = (int) $req->param('id');

        $admin = User::trouverScoped($adminId, $superadmin);
        if (!$admin || $admin['role_normalized'] !== Roles::ADMIN) {
            Response::nonTrouvé('Admin non trouvé');
        }

        $input = $req->corps();
        $payload = $this->validerPayloadAdmin($input, false);

        if (isset($input['direction_id'])) {
            $payload['direction_id'] = (int) $input['direction_id'];
        }

        $existant = User::trouverParMatricule($payload['matricule']);
        if ($existant && (int) $existant['id'] !== $adminId) {
            Response::conflit('Ce matricule est déjà utilisé');
        }

        $miseÀJour = User::mettreÀJourScoped($adminId, $payload, $superadmin);
        AuditLog::journaliser($superadmin, 'admin_update', 'profil', $adminId);
        Response::succès($miseÀJour);
    }

    /**
     * Active ou désactive un administrateur.
     *
     * PATCH /api/superadmin/admins/{id}/status
     */
    public function adminStatus(Request $req): void
    {
        $superadmin = $this->superadminConnecté($req);
        $adminId = (int) $req->param('id');

        $admin = User::trouverScoped($adminId, $superadmin);
        if (!$admin || $admin['role_normalized'] !== Roles::ADMIN) {
            Response::nonTrouvé('Admin non trouvé');
        }

        $input = $req->corps();
        $actif = (bool) ($input['active'] ?? true);
        $nouveauStatut = User::définirStatut($adminId, $actif);

        AuditLog::journaliser($superadmin, 'admin_status_update', 'profil', $adminId, [
            'compte_actif' => $nouveauStatut,
        ]);

        Response::succès([
            'message'      => 'Statut mis à jour',
            'compte_actif' => (bool) $nouveauStatut,
        ]);
    }

    /**
     * Supprime un administrateur.
     *
     * DELETE /api/superadmin/admins/{id}
     */
    public function deleteAdmin(Request $req): void
    {
        $superadmin = $this->superadminConnecté($req);
        $adminId = (int) $req->param('id');

        $admin = User::trouverScoped($adminId, $superadmin);
        if (!$admin || $admin['role_normalized'] !== Roles::ADMIN) {
            Response::nonTrouvé('Admin non trouvé');
        }

        $supprimé = User::supprimerScoped($adminId, $superadmin);
        if ($supprimé) {
            AuditLog::journaliser($superadmin, 'admin_delete', 'profil', $adminId);
        }

        if ($supprimé) {
            Response::succès(['message' => 'Admin supprimé']);
        } else {
            Response::nonTrouvé('Admin non trouvé');
        }
    }

    // ---------------------------------------------------------------
    // Routes - Vue globale
    // ---------------------------------------------------------------

    /**
     * Liste globale des profils (toutes directions).
     *
     * GET /api/superadmin/profils
     */
    public function profils(Request $req): void
    {
        $superadmin = $this->superadminConnecté($req);
        Response::succès(User::getAllScoped($superadmin, $req->query()));
    }

    /**
     * Liste globale des activités (toutes directions).
     *
     * GET /api/superadmin/activites
     */
    public function activites(Request $req): void
    {
        $superadmin = $this->superadminConnecté($req);
        Response::succès(Activite::getAllScoped($superadmin, $req->query()));
    }
}
