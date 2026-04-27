<?php

require_once __DIR__ . '/../core/Response.php';
require_once __DIR__ . '/../models/Activite.php';
require_once __DIR__ . '/../middlewares/AuthMiddleware.php';

class ActiviteController {
    private const ALLOWED_STATUSES = ['En cours', 'Planifiee', 'Terminee'];

    private function readInput(): array {
        $input = json_decode(file_get_contents('php://input'), true);
        return is_array($input) ? $input : [];
    }

    private function isValidDate(string $date): bool {
        $parsedDate = DateTime::createFromFormat('!Y-m-d', $date);
        return $parsedDate instanceof DateTime && $parsedDate->format('Y-m-d') === $date;
    }

    private function validatePayload(array $input): array {
        $payload = [
            'nom_activite' => trim((string)($input['nom_activite'] ?? '')),
            'statut' => trim((string)($input['statut'] ?? '')),
            'responsable' => trim((string)($input['responsable'] ?? '')),
            'participants' => is_array($input['participants'] ?? null)
                ? array_values(array_filter(array_map(static fn($participant) => trim((string)$participant), $input['participants']), static fn($participant) => $participant !== ''))
                : [],
            'commentaire' => trim((string)($input['commentaire'] ?? '')),
            'date_debut' => (string)($input['date_debut'] ?? ''),
            'date_fin' => (string)($input['date_fin'] ?? ''),
            'profil_id' => (int)($input['profil_id'] ?? 0),
        ];

        if ($payload['nom_activite'] === '' || $payload['responsable'] === '' || $payload['profil_id'] <= 0) {
            Response::json(['message' => 'Donnees incompletes'], 400);
        }

        if (!in_array($payload['statut'], self::ALLOWED_STATUSES, true)) {
            Response::json(['message' => 'Statut invalide'], 400);
        }

        if (!$this->isValidDate($payload['date_debut']) || !$this->isValidDate($payload['date_fin'])) {
            Response::json(['message' => 'Date invalide'], 400);
        }

        if ($payload['date_debut'] > $payload['date_fin']) {
            Response::json(['message' => 'La date de fin doit etre posterieure a la date de debut'], 400);
        }

        return $payload;
    }

    public function getAll() {
        AuthMiddleware::handle();
        Response::json(Activite::getAll());
    }

    public function getById($id) {
        AuthMiddleware::handle();
        $activite = Activite::findById((int)$id);

        if (!$activite) {
            Response::json(['message' => 'Activite non trouvee'], 404);
        }

        Response::json($activite);
    }

    public function search($keyword) {
        AuthMiddleware::handle();
        Response::json(Activite::search(urldecode($keyword)));
    }

    public function create() {
        AuthMiddleware::requireAdmin();
        $input = $this->validatePayload($this->readInput());

        try {
            Response::json(Activite::create($input), 201);
        } catch (Exception $e) {
            Response::json(['message' => 'Erreur lors de la creation'], 500);
        }
    }

    public function update($id) {
        AuthMiddleware::requireAdmin();
        $input = $this->validatePayload($this->readInput());

        try {
            $activite = Activite::update((int)$id, $input);
            if (!$activite) {
                Response::json(['message' => 'Activite non trouvee'], 404);
            }

            Response::json($activite);
        } catch (Exception $e) {
            Response::json(['message' => 'Erreur lors de la mise a jour'], 500);
        }
    }

    public function remove($id) {
        AuthMiddleware::requireAdmin();
        $deleted = Activite::delete((int)$id);
        Response::json(
            $deleted ? ['message' => 'Activite supprimee avec succes'] : ['message' => 'Activite non trouvee'],
            $deleted ? 200 : 404
        );
    }
}
