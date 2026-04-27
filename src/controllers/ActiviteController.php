<?php

require_once __DIR__ . '/../core/Response.php';
require_once __DIR__ . '/../models/Activite.php';
require_once __DIR__ . '/../middlewares/AuthMiddleware.php';

class ActiviteController {
    public function getAll() {
        AuthMiddleware::handle();
        $activites = Activite::getAll();
        Response::json($activites);
    }

    public function getById($id) {
        AuthMiddleware::handle();
        $activite = Activite::findById((int)$id);
        if (!$activite) {
            Response::json(['message' => 'Activité non trouvée'], 404);
        }
        Response::json($activite);
    }

    public function search($keyword) {
        AuthMiddleware::handle();
        $keyword = urldecode($keyword);
        $activites = Activite::search($keyword);
        Response::json($activites);
    }

    public function create() {
        AuthMiddleware::handle();
        $input = json_decode(file_get_contents('php://input'), true);
        
        if (!isset($input['nom_activite']) || !isset($input['profil_id'])) {
            Response::json(['message' => 'Données incomplètes'], 400);
        }

        try {
            $activite = Activite::create($input);
            Response::json($activite, 201);
        } catch (Exception $e) {
            Response::json(['message' => 'Erreur lors de la création', 'error' => $e->getMessage()], 500);
        }
    }

    public function update($id) {
        AuthMiddleware::handle();
        $input = json_decode(file_get_contents('php://input'), true);
        
        try {
            $activite = Activite::update((int)$id, $input);
            if (!$activite) {
                Response::json(['message' => 'Activité non trouvée'], 404);
            }
            Response::json($activite);
        } catch (Exception $e) {
            Response::json(['message' => 'Erreur lors de la mise à jour', 'error' => $e->getMessage()], 500);
        }
    }

    public function remove($id) {
        AuthMiddleware::handle();
        if (Activite::delete((int)$id)) {
            Response::json(['message' => 'Activité supprimée avec succès']);
        } else {
            Response::json(['message' => 'Erreur lors de la suppression'], 500);
        }
    }
}
