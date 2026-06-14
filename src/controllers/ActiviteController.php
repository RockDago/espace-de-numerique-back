<?php

/**
 * ---------------------------------------------------------------
 * ActiviteController - Gestion des activités
 * ---------------------------------------------------------------
 *
 * CRUD pour les activités avec :
 * - Filtrage par direction (périmètre)
 * - Recherche par mot-clé
 * - Validation des dates et participants
 *
 * Accès : tous les utilisateurs connectés (lecture),
 *         sauf personnel (écriture restreinte)
 */

class ActiviteController
{
    // ---------------------------------------------------------------
    // Constantes de validation
    // ---------------------------------------------------------------

    private const STATUTS_AUTORISÉS   = ['En cours', 'Planifiée', 'Terminée'];
    private const ACTIVITY_NAME_MIN   = 10;
    private const ACTIVITY_NAME_MAX   = 120;
    private const ACTIVITY_COMMENT_MIN = 10;
    private const ACTIVITY_COMMENT_MAX = 220;
    private const PERSON_NAME_MIN     = 2;
    private const PERSON_NAME_MAX     = 80;

    // ---------------------------------------------------------------
    // Utilitaires
    // ---------------------------------------------------------------

    /**
     * Vérifie que l'utilisateur peut créer/modifier des activités.
     * Le personnel (role 'personnel') ne peut pas écrire.
     */
    private function assertPeutÉcrireActivitée(array $utilisateur): void
    {
        $rôle = Roles::normaliser($utilisateur['role_normalized'] ?? $utilisateur['role'] ?? '');
        if ($rôle === Roles::PERSONNEL) {
            Response::accèsRefusé('Vous n\'avez pas les droits pour créer ou modifier des activités');
        }
    }

    /**
     * Valide le format d'une date (Y-m-d).
     */
    private function estDateValide(string $date): bool
    {
        $dateParsée = DateTime::createFromFormat('!Y-m-d', $date);
        return $dateParsée instanceof DateTime && $dateParsée->format('Y-m-d') === $date;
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
    private function validerLongueur(string $champ, string $valeur, int $min, int $max, bool $requis = true): void
    {
        $longueur = $this->longueurTexte($valeur);

        if ($requis && $longueur === 0) {
            Response::validationErreur("{$champ} est obligatoire");
        }
        if ($longueur > 0 && $longueur < $min) {
            Response::validationErreur("{$champ} doit contenir au moins {$min} caractères");
        }
        if ($longueur > $max) {
            Response::validationErreur("{$champ} ne doit pas dépasser {$max} caractères");
        }
    }

    /**
     * Valide et normalise les données d'une activité.
     */
    private function validerPayload(array $input): array
    {
        $payload = [
            'nom_activite' => trim((string) ($input['nom_activite'] ?? '')),
            'statut'       => trim((string) ($input['statut'] ?? '')),
            'responsable'  => trim((string) ($input['responsable'] ?? '')),
            'participants' => is_array($input['participants'] ?? null)
                ? array_values(array_filter(
                    array_map(static fn($p) => trim((string) $p), $input['participants']),
                    static fn($p) => $p !== ''
                ))
                : [],
            'commentaire'  => trim((string) ($input['commentaire'] ?? '')),
            'date_debut'   => (string) ($input['date_debut'] ?? ''),
            'date_fin'     => (string) ($input['date_fin'] ?? ''),
            'profil_id'    => (int) ($input['profil_id'] ?? 0),
        ];

        if (isset($input['direction_id'])) {
            $payload['direction_id'] = (int) $input['direction_id'];
        }

        // Champs obligatoires
        if ($payload['nom_activite'] === '' || $payload['responsable'] === '' || $payload['profil_id'] <= 0) {
            Response::validationErreur('Données incomplètes (nom_activite, responsable, profil_id requis)');
        }

        $this->validerLongueur("Le nom de l'activité", $payload['nom_activite'], self::ACTIVITY_NAME_MIN, self::ACTIVITY_NAME_MAX);
        $this->validerLongueur('Le responsable', $payload['responsable'], self::PERSON_NAME_MIN, self::PERSON_NAME_MAX);
        $this->validerLongueur('Le commentaire', $payload['commentaire'], self::ACTIVITY_COMMENT_MIN, self::ACTIVITY_COMMENT_MAX, false);

        foreach ($payload['participants'] as $participant) {
            $this->validerLongueur('Chaque participant', $participant, self::PERSON_NAME_MIN, self::PERSON_NAME_MAX);
        }

        // Valider le statut
        if (!in_array($payload['statut'], self::STATUTS_AUTORISÉS, true)) {
            Response::validationErreur('Statut invalide (En cours, Planifiée, Terminée)');
        }

        // Valider les dates
        if (!$this->estDateValide($payload['date_debut']) || !$this->estDateValide($payload['date_fin'])) {
            Response::validationErreur('Format de date invalide (attendu : YYYY-MM-DD)');
        }

        if ($payload['date_debut'] > $payload['date_fin']) {
            Response::validationErreur('La date de fin doit être postérieure à la date de début');
        }

        return $payload;
    }

    // ---------------------------------------------------------------
    // Routes
    // ---------------------------------------------------------------

    /**
     * Liste toutes les activités.
     *
     * GET /api/activites
     */
    public function getAll(Request $req): void
    {
        $connecté = AuthMiddleware::vérifier($req);
        Response::succès(Activite::getAllScoped($connecté, $req->query()));
    }

    /**
     * Détail d'une activité.
     *
     * GET /api/activites/{id}
     */
    public function getById(Request $req): void
    {
        $connecté = AuthMiddleware::vérifier($req);
        $activité = Activite::trouverScoped((int) $req->param('id'), $connecté);

        if (!$activité) {
            Response::nonTrouvé('Activité non trouvée');
        }

        Response::succès($activité);
    }

    /**
     * Recherche des activités par mot-clé.
     *
     * GET /api/activites/search/{keyword}
     */
    public function search(Request $req): void
    {
        $connecté = AuthMiddleware::vérifier($req);
        $motClé = urldecode($req->param('keyword'));
        Response::succès(Activite::rechercher($motClé, $connecté));
    }

    /**
     * Crée une nouvelle activité.
     *
     * POST /api/activites
     */
    public function create(Request $req): void
    {
        $connecté = AuthMiddleware::vérifier($req);
        $this->assertPeutÉcrireActivitée($connecté);

        $input = $this->validerPayload($req->corps());

        try {
            $activité = Activite::créerScoped($input, $connecté);
            AuditLog::journaliser($connecté, 'activite_create', 'activite', $activité['id']);
            Response::créée($activité);
        } catch (Exception $e) {
            Response::erreurServeur('Erreur lors de la création de l\'activité');
        }
    }

    /**
     * Met à jour une activité.
     *
     * PUT /api/activites/{id}
     */
    public function update(Request $req): void
    {
        $connecté = AuthMiddleware::vérifier($req);
        $this->assertPeutÉcrireActivitée($connecté);

        $input = $this->validerPayload($req->corps());

        try {
            $activité = Activite::mettreÀJourScoped((int) $req->param('id'), $input, $connecté);
            if (!$activité) {
                Response::nonTrouvé('Activité non trouvée');
            }

            AuditLog::journaliser($connecté, 'activite_update', 'activite', (int) $req->param('id'));
            Response::succès($activité);
        } catch (Exception $e) {
            Response::erreurServeur('Erreur lors de la mise à jour de l\'activité');
        }
    }

    /**
     * Supprime une activité.
     *
     * DELETE /api/activites/{id}
     */
    public function remove(Request $req): void
    {
        $connecté = AuthMiddleware::vérifier($req);
        $this->assertPeutÉcrireActivitée($connecté);

        $id = (int) $req->param('id');
        $supprimé = Activite::supprimerScoped($id, $connecté);

        if ($supprimé) {
            AuditLog::journaliser($connecté, 'activite_delete', 'activite', $id);
            Response::succès(['message' => 'Activité supprimée avec succès']);
        } else {
            Response::nonTrouvé('Activité non trouvée');
        }
    }
}
