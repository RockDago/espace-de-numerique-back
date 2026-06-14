<?php

/**
 * ---------------------------------------------------------------
 * UtilisateurController - Gestion des profils utilisateurs
 * ---------------------------------------------------------------
 *
 * CRUD complet pour les utilisateurs (profils) avec :
 * - Filtrage par direction (périmètre)
 * - Gestion des rôles
 * - Upload d'image de profil
 * - Réinitialisation de mot de passe
 * - Activation/désactivation de compte
 *
 * Accès : admin, superadmin (selon les méthodes)
 */

class UtilisateurController
{
    // ---------------------------------------------------------------
    // Constantes de validation
    // ---------------------------------------------------------------

    private const MATRICULE_LENGTH  = 6;
    private const PASSWORD_MIN      = 8;
    private const PASSWORD_MAX      = 16;
    private const NAME_MIN          = 2;
    private const NAME_MAX          = 80;
    private const FUNCTION_MIN      = 2;
    private const FUNCTION_MAX      = 120;
    private const PHONE_LENGTH      = 10;
    private const IMAGE_MAX_LENGTH  = 800000;
    private const IMAGE_UPLOAD_MAX  = 500000;

    private const IMAGE_TYPES_AUTORISÉS = ['image/jpeg', 'image/png', 'image/webp', 'image/jpg'];

    // ---------------------------------------------------------------
    // Utilitaires
    // ---------------------------------------------------------------

    /**
     * Vérifie si l'utilisateur est admin ou superadmin.
     */
    private function estAdminOuSuperadmin(array $utilisateur): bool
    {
        return Roles::estAdminOuSuperadmin($utilisateur);
    }

    /**
     * Vérifie que l'utilisateur est admin/superadmin ou cible son propre compte.
     */
    private function assertAdminOuSoiMême(array $connecté, int $idCible): void
    {
        if (!$this->estAdminOuSuperadmin($connecté) && (int) $connecté['id'] !== $idCible) {
            Response::accèsRefusé('Vous ne pouvez consulter que votre propre compte');
        }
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
     * Valide le format du rôle.
     */
    private function validerRôle(string $rôle): void
    {
        if (!Roles::estValide($rôle)) {
            Response::validationErreur('Rôle invalide');
        }
    }

    /**
     * Valide la complexité du mot de passe.
     */
    private function validerMotDePasse(string $motDePasse): void
    {
        $aMajuscule    = preg_match('/[A-Z]/', $motDePasse);
        $aChiffre      = preg_match('/[0-9]/', $motDePasse);
        $aCaractèreSpecial = preg_match('/[!@#$%^&*(),.?":{}|<>]/', $motDePasse);

        $longueur = strlen($motDePasse);
        if ($longueur < self::PASSWORD_MIN || $longueur > self::PASSWORD_MAX || !$aMajuscule || !$aChiffre || !$aCaractèreSpecial) {
            Response::validationErreur('Mot de passe trop faible (min 8 car., majuscule, chiffre, caractère spécial requis)');
        }
    }

    /**
     * Vérifie que l'utilisateur connecté peut créer ou attribuer un rôle.
     * Un admin ne peut créer que des rôles personnel/utilisateur.
     */
    private function assertPeutAttribuerRôle(array $connecté, string $rôleNormalisé): void
    {
        if (Roles::estSuperadmin($connecté)) {
            return;
        }

        if ($rôleNormalisé === Roles::SUPERADMIN || $rôleNormalisé === Roles::ADMIN) {
            Response::accèsRefusé('Un admin ne peut créer ou attribuer que les rôles personnel/utilisateur');
        }
    }

    /**
     * Normalise et valide les données d'un utilisateur.
     */
    private function normaliserPayload(array $input, bool $estCreation, ?array $utilisateurExistant = null): array
    {
        $rôle = trim((string) ($input['role'] ?? ($utilisateurExistant['role'] ?? 'Simple utilisateur')));
        $this->validerRôle($rôle);
        $rôleNormalisé = Roles::normaliser($rôle);

        $payload = [
            'matricule'       => preg_replace('/\D/', '', (string) ($input['matricule'] ?? '')),
            'nom'             => trim((string) ($input['nom'] ?? '')),
            'role'            => Roles::valeurAffichage($rôleNormalisé),
            'role_normalized' => $rôleNormalisé,
            'fonction'        => trim((string) ($input['fonction'] ?? '')),
            'telephone'       => isset($input['telephone']) ? preg_replace('/\D/', '', (string) $input['telephone']) : null,
            'image'           => $input['image'] ?? null,
        ];

        // Prénom (optionnel)
        if (array_key_exists('prenom', $input)) {
            $payload['prenom'] = trim((string) $input['prenom']);
            if ($payload['prenom'] !== '') {
                $this->validerLongueur('Le prénom', $payload['prenom'], 2, 80);
            }
        }

        // Email (optionnel)
        if (array_key_exists('email', $input)) {
            $payload['email'] = trim((string) $input['email']);
            if ($payload['email'] !== '' && !filter_var($payload['email'], FILTER_VALIDATE_EMAIL)) {
                Response::validationErreur('Email invalide');
            }
        }

        // Direction (optionnel, superadmin uniquement)
        if (array_key_exists('direction_id', $input)) {
            $payload['direction_id'] = $input['direction_id'] !== null ? (int) $input['direction_id'] : null;
        }

        // Champs obligatoires
        if ($payload['matricule'] === '' || $payload['nom'] === '' || $payload['fonction'] === '') {
            Response::validationErreur('Données incomplètes (matricule, nom, fonction requis)');
        }

        $this->validerLongueur('Le nom', $payload['nom'], self::NAME_MIN, self::NAME_MAX);
        $this->validerLongueur('La fonction', $payload['fonction'], self::FUNCTION_MIN, self::FUNCTION_MAX);

        if (strlen($payload['matricule']) !== self::MATRICULE_LENGTH) {
            Response::validationErreur('Le matricule doit contenir exactement 6 chiffres');
        }

        if ($payload['telephone'] !== null && $payload['telephone'] !== '' && strlen($payload['telephone']) !== self::PHONE_LENGTH) {
            Response::validationErreur('Le téléphone doit contenir 10 chiffres');
        }

        // Validation de l'image en base64
        if (is_string($payload['image']) && $payload['image'] !== '') {
            if (!preg_match('/^data:image\/(png|jpe?g|webp);base64,/', $payload['image'])
                || strlen($payload['image']) > self::IMAGE_MAX_LENGTH) {
                Response::validationErreur('Image de profil invalide ou trop lourde');
            }
        }

        // Mot de passe
        $motDePasse = (string) ($input['mot_de_passe'] ?? '');
        if ($rôleNormalisé !== Roles::PERSONNEL && ($estCreation || $motDePasse !== '')) {
            $this->validerMotDePasse($motDePasse);
            $payload['mot_de_passe'] = $motDePasse;
        } elseif ($estCreation) {
            // Générer un mot de passe aléatoire pour le personnel
            $payload['mot_de_passe'] = bin2hex(random_bytes(16));
        } elseif ($motDePasse !== '') {
            $this->validerMotDePasse($motDePasse);
            $payload['mot_de_passe'] = $motDePasse;
        }

        return $payload;
    }

    // ---------------------------------------------------------------
    // Routes
    // ---------------------------------------------------------------

    /**
     * Liste tous les profils (filtrés par direction/rôle).
     *
     * GET /api/profils
     */
    public function getAll(Request $req): void
    {
        $connecté = AuthMiddleware::vérifier($req);
        Response::succès(User::getAllScoped($connecté, $req->query()));
    }

    /**
     * Détail d'un profil.
     *
     * GET /api/profils/{id}
     */
    public function getById(Request $req): void
    {
        $connecté = AuthMiddleware::vérifier($req);
        $idCible = (int) $req->param('id');

        $this->assertAdminOuSoiMême($connecté, $idCible);

        $utilisateur = $this->estAdminOuSuperadmin($connecté)
            ? User::trouverScoped($idCible, $connecté, true)
            : User::trouverParId($idCible, true);

        if (!$utilisateur) {
            Response::nonTrouvé('Utilisateur non trouvé');
        }

        Response::succès($utilisateur);
    }

    /**
     * Crée un nouveau profil.
     *
     * POST /api/profils
     */
    public function create(Request $req): void
    {
        $connecté = AuthMiddleware::vérifier($req);
        RoleMiddleware::exigerAdminOuSuperadmin($connecté);

        $payload = $this->normaliserPayload($req->corps(), true);
        $this->assertPeutAttribuerRôle($connecté, $payload['role_normalized']);

        // Seuls les superadmins peuvent définir la direction
        if (!Roles::estSuperadmin($connecté)) {
            unset($payload['direction_id']);
        } elseif ($payload['role_normalized'] !== Roles::SUPERADMIN && empty($payload['direction_id'])) {
            Response::validationErreur('direction_id est obligatoire pour ce rôle');
        }

        // Vérifier l'unicité du matricule
        if (User::trouverParMatricule($payload['matricule'])) {
            Response::conflit('Ce matricule est déjà utilisé');
        }

        try {
            $utilisateur = User::créerScoped($payload, $connecté);
            AuditLog::journaliser($connecté, 'profil_create', 'profil', $utilisateur['id'], [
                'role' => $utilisateur['role_normalized'],
            ]);
            Response::créée($utilisateur);
        } catch (Exception $e) {
            Response::erreurServeur('Erreur lors de la création de l\'utilisateur');
        }
    }

    /**
     * Met à jour un profil.
     *
     * PUT /api/profils/{id}
     */
    public function update(Request $req): void
    {
        $connecté = AuthMiddleware::vérifier($req);
        $idCible = (int) $req->param('id');
        $this->assertAdminOuSoiMême($connecté, $idCible);

        // Récupérer l'utilisateur cible
        $cible = $this->estAdminOuSuperadmin($connecté)
            ? User::trouverScoped($idCible, $connecté)
            : User::trouverParId($idCible);

        if (!$cible) {
            Response::nonTrouvé('Utilisateur non trouvé');
        }

        // Un admin ne peut pas modifier un autre admin
        if (!Roles::estSuperadmin($connecté)
            && ($cible['role_normalized'] ?? '') === Roles::ADMIN
            && (int) $connecté['id'] !== $idCible) {
            Response::accèsRefusé('Un admin ne peut pas modifier un autre admin');
        }

        $input = $req->corps();
        $nouveauMotDePasse = (string) ($input['mot_de_passe'] ?? '');

        // Si l'utilisateur change son propre mot de passe, vérifier l'ancien
        if ((int) $connecté['id'] === $idCible && $nouveauMotDePasse !== '') {
            $ancienMotDePasse = (string) ($input['current_mot_de_passe'] ?? '');
            $cibleAvecMotDePasse = User::trouverParMatricule($cible['matricule']);

            if ($ancienMotDePasse === '') {
                Response::validationErreur('Mot de passe actuel requis');
            }
            if (strlen($ancienMotDePasse) > self::PASSWORD_MAX) {
                Response::validationErreur('Mot de passe actuel invalide');
            }
            if (!$cibleAvecMotDePasse || !password_verify($ancienMotDePasse, $cibleAvecMotDePasse['mot_de_passe'])) {
                Response::accèsRefusé('Mot de passe actuel incorrect');
            }
        }

        // Un utilisateur non-admin ne peut pas changer son rôle
        if (!$this->estAdminOuSuperadmin($connecté)) {
            $input['role'] = $cible['role'];
        }

        $payload = $this->normaliserPayload($input, false, $cible);

        // Vérifier que l'admin conserve son rôle (ou que le changement est autorisé)
        $conserveSonRôleAdmin = !Roles::estSuperadmin($connecté)
            && (int) $connecté['id'] === $idCible
            && ($cible['role_normalized'] ?? '') === Roles::ADMIN
            && $payload['role_normalized'] === Roles::ADMIN;

        if (!$conserveSonRôleAdmin) {
            $this->assertPeutAttribuerRôle($connecté, $payload['role_normalized']);
        }

        // Vérifier l'unicité du matricule (sauf si inchangé)
        $existant = User::trouverParMatricule($payload['matricule']);
        if ($existant && (int) $existant['id'] !== $idCible) {
            Response::conflit('Ce matricule est déjà utilisé');
        }

        try {
            $resultat = User::mettreÀJourScoped($idCible, $payload, $connecté);
            if (!$resultat) {
                Response::nonTrouvé('Utilisateur non trouvé');
            }
            AuditLog::journaliser($connecté, 'profil_update', 'profil', $idCible);
            Response::succès($resultat);
        } catch (Exception $e) {
            Response::erreurServeur('Erreur lors de la mise à jour');
        }
    }

    /**
     * Supprime un profil.
     *
     * DELETE /api/profils/{id}
     */
    public function remove(Request $req): void
    {
        $connecté = AuthMiddleware::vérifier($req);
        RoleMiddleware::exigerAdminOuSuperadmin($connecté);
        $idCible = (int) $req->param('id');

        // Empêcher l'auto-suppression
        if ((int) $connecté['id'] === $idCible) {
            Response::erreur('Impossible de supprimer votre propre compte', 400);
        }

        $cible = User::trouverScoped($idCible, $connecté);
        if (!$cible) {
            Response::nonTrouvé('Utilisateur non trouvé');
        }

        // Un admin ne peut pas supprimer un autre admin
        if (!Roles::estSuperadmin($connecté) && $cible['role_normalized'] === Roles::ADMIN) {
            Response::accèsRefusé('Un admin ne peut pas supprimer un autre admin');
        }

        $supprimé = User::supprimerScoped($idCible, $connecté);
        if ($supprimé) {
            AuditLog::journaliser($connecté, 'profil_delete', 'profil', $idCible);
        }

        if ($supprimé) {
            Response::succès(['message' => 'Utilisateur supprimé avec succès']);
        } else {
            Response::nonTrouvé('Utilisateur non trouvé');
        }
    }

    // ---------------------------------------------------------------
    // Image de profil
    // ---------------------------------------------------------------

    /**
     * Récupère l'image d'un profil.
     *
     * GET /api/profils/{id}/image
     */
    public function getImage(Request $req): void
    {
        $connecté = AuthMiddleware::vérifier($req);
        $idCible = (int) $req->param('id');
        $this->assertAdminOuSoiMême($connecté, $idCible);

        $cible = $this->estAdminOuSuperadmin($connecté)
            ? User::trouverScoped($idCible, $connecté)
            : User::trouverParId($idCible);

        if (!$cible) {
            Response::nonTrouvé('Utilisateur non trouvé');
        }

        $profil = User::trouverImageParId($idCible);
        Response::succès(['image' => $profil['image'] ?? null]);
    }

    /**
     * Upload d'une image de profil.
     *
     * POST /api/profils/{id}/image
     */
    public function uploadImage(Request $req): void
    {
        $connecté = AuthMiddleware::vérifier($req);
        $idCible = (int) $req->param('id');
        $this->assertAdminOuSoiMême($connecté, $idCible);

        $cible = $this->estAdminOuSuperadmin($connecté)
            ? User::trouverScoped($idCible, $connecté)
            : User::trouverParId($idCible);

        if (!$cible) {
            Response::nonTrouvé('Utilisateur non trouvé');
        }

        // Vérifier la présence du fichier
        $fichier = $req->fichier('image');
        if (!$fichier) {
            Response::validationErreur('Image de profil requise');
        }

        if (($fichier['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            Response::validationErreur('Upload de l\'image impossible');
        }

        if (($fichier['size'] ?? 0) <= 0 || ($fichier['size'] ?? 0) > self::IMAGE_UPLOAD_MAX) {
            Response::validationErreur('Image de profil trop lourde (max 500 Ko)');
        }

        $cheminTmp = (string) ($fichier['tmp_name'] ?? '');
        if ($cheminTmp === '' || !is_uploaded_file($cheminTmp)) {
            Response::validationErreur('Fichier image invalide');
        }

        // Détecter le type MIME réel
        $typeMime = '';
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $typeMime = (string) finfo_file($finfo, $cheminTmp);
                finfo_close($finfo);
            }
        }

        if ($typeMime === '' && function_exists('mime_content_type')) {
            $typeMime = (string) mime_content_type($cheminTmp);
        }

        // Fallback sur l'extension du fichier si la détection automatique n'a pas marché
        if ($typeMime === '' || !in_array($typeMime, self::IMAGE_TYPES_AUTORISÉS, true)) {
            $extension = strtolower(pathinfo($fichier['name'] ?? '', PATHINFO_EXTENSION));
            $extensionMap = [
                'png'  => 'image/png',
                'jpg'  => 'image/jpeg',
                'jpeg' => 'image/jpeg',
                'webp' => 'image/webp',
            ];
            
            $typeMime = $extensionMap[$extension] ?? '';
        }

        if (!in_array($typeMime, self::IMAGE_TYPES_AUTORISÉS, true)) {
            Response::validationErreur('Format d\'image non autorisé (PNG, JPG, JPEG, WebP seulement)');
        }

        // Convertir en base64
        $contenu = file_get_contents($cheminTmp);
        if ($contenu === false) {
            Response::validationErreur('Impossible de lire l\'image');
        }

        $image = 'data:' . $typeMime . ';base64,' . base64_encode($contenu);
        if (strlen($image) > self::IMAGE_MAX_LENGTH) {
            Response::validationErreur('Image de profil trop lourde');
        }

        $resultat = User::mettreÀJourImage($idCible, $image);
        if (!$resultat) {
            Response::nonTrouvé('Utilisateur non trouvé');
        }

        AuditLog::journaliser($connecté, 'profil_image_update', 'profil', $idCible);
        Response::succès($resultat);
    }

    /**
     * Supprime l'image de profil.
     *
     * DELETE /api/profils/{id}/image
     */
    public function deleteImage(Request $req): void
    {
        $connecté = AuthMiddleware::vérifier($req);
        $idCible = (int) $req->param('id');
        $this->assertAdminOuSoiMême($connecté, $idCible);

        $cible = $this->estAdminOuSuperadmin($connecté)
            ? User::trouverScoped($idCible, $connecté)
            : User::trouverParId($idCible);

        if (!$cible) {
            Response::nonTrouvé('Utilisateur non trouvé');
        }

        $resultat = User::supprimerImage($idCible);
        if (!$resultat) {
            Response::nonTrouvé('Utilisateur non trouvé');
        }

        AuditLog::journaliser($connecté, 'profil_image_delete', 'profil', $idCible);
        Response::succès($resultat);
    }

    // ---------------------------------------------------------------
    // Mot de passe et statut
    // ---------------------------------------------------------------

    /**
     * Réinitialise le mot de passe d'un utilisateur.
     *
     * POST /api/profils/{id}/reset-password
     */
    public function resetPassword(Request $req): void
    {
        $connecté = AuthMiddleware::vérifier($req);
        RoleMiddleware::exigerAdminOuSuperadmin($connecté);
        $idCible = (int) $req->param('id');

        if (!User::trouverScoped($idCible, $connecté)) {
            Response::nonTrouvé('Utilisateur non trouvé');
        }

        $input = $req->corps();
        $motDePasse = (string) ($input['mot_de_passe'] ?? '');
        $this->validerMotDePasse($motDePasse);

        $réinitialisé = User::réinitialiserMotDePasse($idCible, $motDePasse);
        if ($réinitialisé) {
            AuditLog::journaliser($connecté, 'profil_password_reset', 'profil', $idCible);
        }

        if ($réinitialisé) {
            Response::succès(['message' => 'Mot de passe réinitialisé']);
        } else {
            Response::nonTrouvé('Utilisateur non trouvé');
        }
    }

    /**
     * Active ou désactive un compte.
     *
     * POST /api/profils/{id}/toggle-status
     */
    public function toggleStatus(Request $req): void
    {
        $connecté = AuthMiddleware::vérifier($req);
        RoleMiddleware::exigerAdminOuSuperadmin($connecté);
        $idCible = (int) $req->param('id');

        // Empêcher l'auto-désactivation
        if ((int) $connecté['id'] === $idCible) {
            Response::erreur('Impossible de désactiver votre propre compte', 400);
        }

        $cible = User::trouverScoped($idCible, $connecté);
        if (!$cible) {
            Response::nonTrouvé('Utilisateur non trouvé');
        }

        // Un admin ne peut pas changer le statut d'un autre admin
        if (!Roles::estSuperadmin($connecté) && $cible['role_normalized'] === Roles::ADMIN) {
            Response::accèsRefusé('Un admin ne peut pas changer le statut d\'un autre admin');
        }

        $nouveauStatut = User::basculerStatut($idCible);
        if ($nouveauStatut === null) {
            Response::nonTrouvé('Utilisateur non trouvé');
        }

        AuditLog::journaliser($connecté, 'profil_status_toggle', 'profil', $idCible, [
            'compte_actif' => $nouveauStatut,
        ]);

        Response::succès([
            'message'      => 'Statut mis à jour',
            'compte_actif' => (bool) $nouveauStatut,
        ]);
    }
}
