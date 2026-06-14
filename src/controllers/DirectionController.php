<?php

/**
 * ---------------------------------------------------------------
 * DirectionController - Direction de l'utilisateur connecté
 * ---------------------------------------------------------------
 *
 * Retourne la direction rattachée à l'utilisateur connecté.
 * Utilisé par le frontend pour afficher les informations
 * de la direction courante.
 */

class DirectionController
{
    /**
     * Retourne la direction de l'utilisateur connecté.
     *
     * GET /api/directions/current
     */
    public function current(Request $req): void
    {
        $connecté = AuthMiddleware::vérifier($req);

        if (empty($connecté['direction_id'])) {
            Response::succès(['direction' => null]);
        }

        $direction = Direction::trouver((int) $connecté['direction_id']);
        Response::succès(['direction' => $direction]);
    }
}
