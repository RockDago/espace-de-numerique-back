<?php

require_once __DIR__ . '/../core/Response.php';
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../middlewares/AuthMiddleware.php';

class UtilisateurController {
    private const ADMIN_ROLE = 'Administrateur';
    private const PERSONNEL_ROLE = 'Personnel';
    private const ALLOWED_ROLES = ['Administrateur', 'Simple utilisateur', 'Personnel'];

    private function readInput(): array {
        $input = json_decode(file_get_contents('php://input'), true);
        return is_array($input) ? $input : [];
    }

    private function isAdmin(array $user): bool {
        return ($user['role'] ?? '') === self::ADMIN_ROLE;
    }

    private function assertAdminOrSelf(array $currentUser, int $targetId): void {
        if (!$this->isAdmin($currentUser) && (int)$currentUser['id'] !== $targetId) {
            Response::json(['message' => 'Acces refuse'], 403);
        }
    }

    private function validateRole(string $role): void {
        if (!in_array($role, self::ALLOWED_ROLES, true)) {
            Response::json(['message' => 'Role invalide'], 400);
        }
    }

    private function validatePassword(string $password): void {
        $hasUpper = preg_match('/[A-Z]/', $password);
        $hasNumber = preg_match('/[0-9]/', $password);
        $hasSpecial = preg_match('/[!@#$%^&*(),.?":{}|<>]/', $password);

        if (strlen($password) < 8 || strlen($password) > 16 || !$hasUpper || !$hasNumber || !$hasSpecial) {
            Response::json(['message' => 'Mot de passe trop faible'], 400);
        }
    }

    private function normalizeUserPayload(array $input, bool $isCreate, ?array $currentUser = null): array {
        $role = trim((string)($input['role'] ?? ($currentUser['role'] ?? 'Simple utilisateur')));
        $this->validateRole($role);

        $payload = [
            'matricule' => preg_replace('/\D/', '', (string)($input['matricule'] ?? '')),
            'nom' => trim((string)($input['nom'] ?? '')),
            'role' => $role,
            'fonction' => trim((string)($input['fonction'] ?? '')),
            'telephone' => isset($input['telephone']) ? preg_replace('/\D/', '', (string)$input['telephone']) : null,
            'image' => $input['image'] ?? null,
        ];

        if ($payload['matricule'] === '' || $payload['nom'] === '' || $payload['fonction'] === '') {
            Response::json(['message' => 'Donnees incompletes'], 400);
        }

        if (strlen($payload['matricule']) !== 6) {
            Response::json(['message' => 'Matricule invalide'], 400);
        }

        if ($payload['telephone'] !== null && $payload['telephone'] !== '' && strlen($payload['telephone']) !== 10) {
            Response::json(['message' => 'Telephone invalide'], 400);
        }

        if (is_string($payload['image']) && $payload['image'] !== '') {
            if (!preg_match('/^data:image\/(png|jpe?g|webp);base64,/', $payload['image']) || strlen($payload['image']) > 800000) {
                Response::json(['message' => 'Image de profil invalide ou trop lourde'], 400);
            }
        }

        $password = (string)($input['mot_de_passe'] ?? '');
        if ($role !== self::PERSONNEL_ROLE && ($isCreate || $password !== '')) {
            $this->validatePassword($password);
            $payload['mot_de_passe'] = $password;
        } elseif ($isCreate) {
            $payload['mot_de_passe'] = bin2hex(random_bytes(16));
        } elseif ($password !== '') {
            $this->validatePassword($password);
            $payload['mot_de_passe'] = $password;
        }

        return $payload;
    }

    public function getAll() {
        AuthMiddleware::requireAdmin();
        Response::json(User::getAll());
    }

    public function getById($id) {
        $currentUser = AuthMiddleware::handle();
        $targetId = (int)$id;
        $this->assertAdminOrSelf($currentUser, $targetId);

        $user = User::findById($targetId, true);
        if (!$user) {
            Response::json(['message' => 'Utilisateur non trouve'], 404);
        }

        Response::json($user);
    }

    public function create() {
        AuthMiddleware::requireAdmin();
        $input = $this->readInput();
        $payload = $this->normalizeUserPayload($input, true);

        if (User::findByMatricule($payload['matricule'])) {
            Response::json(['message' => 'Ce matricule est deja utilise'], 409);
        }

        try {
            Response::json(User::create($payload), 201);
        } catch (Exception $e) {
            Response::json(['message' => 'Erreur lors de la creation'], 500);
        }
    }

    public function update($id) {
        $currentUser = AuthMiddleware::handle();
        $targetId = (int)$id;
        $this->assertAdminOrSelf($currentUser, $targetId);
        $targetUser = User::findById($targetId);

        if (!$targetUser) {
            Response::json(['message' => 'Utilisateur non trouve'], 404);
        }

        $input = $this->readInput();
        if (!$this->isAdmin($currentUser)) {
            $input['role'] = $targetUser['role'];
        }

        $payload = $this->normalizeUserPayload($input, false, $targetUser);
        $existing = User::findByMatricule($payload['matricule']);
        if ($existing && (int)$existing['id'] !== $targetId) {
            Response::json(['message' => 'Ce matricule est deja utilise'], 409);
        }

        try {
            $user = User::update($targetId, $payload);
            if (!$user) {
                Response::json(['message' => 'Utilisateur non trouve'], 404);
            }
            Response::json($user);
        } catch (Exception $e) {
            Response::json(['message' => 'Erreur lors de la mise a jour'], 500);
        }
    }

    public function remove($id) {
        $currentUser = AuthMiddleware::requireAdmin();
        $targetId = (int)$id;

        if ((int)$currentUser['id'] === $targetId) {
            Response::json(['message' => 'Impossible de supprimer votre propre compte'], 400);
        }

        $deleted = User::delete($targetId);
        Response::json(
            $deleted ? ['message' => 'Utilisateur supprime avec succes'] : ['message' => 'Utilisateur non trouve'],
            $deleted ? 200 : 404
        );
    }

    public function getImage($id) {
        $currentUser = AuthMiddleware::handle();
        $targetId = (int)$id;
        $this->assertAdminOrSelf($currentUser, $targetId);

        $user = User::findImageById($targetId);
        Response::json(['image' => $user['image'] ?? null]);
    }

    public function resetPassword($id) {
        AuthMiddleware::requireAdmin();
        $input = $this->readInput();
        $password = (string)($input['mot_de_passe'] ?? '');
        $this->validatePassword($password);

        $updated = User::resetPassword((int)$id, $password);
        Response::json(
            $updated ? ['message' => 'Mot de passe reinitialise'] : ['message' => 'Utilisateur non trouve'],
            $updated ? 200 : 404
        );
    }

    public function toggleStatus($id) {
        $currentUser = AuthMiddleware::requireAdmin();
        $targetId = (int)$id;

        if ((int)$currentUser['id'] === $targetId) {
            Response::json(['message' => 'Impossible de desactiver votre propre compte'], 400);
        }

        $newStatus = User::toggleStatus($targetId);
        if ($newStatus === null) {
            Response::json(['message' => 'Utilisateur non trouve'], 404);
        }

        Response::json([
            'message' => 'Statut mis a jour',
            'compte_actif' => (bool)$newStatus
        ]);
    }
}
