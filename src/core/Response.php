<?php

/**
 * ===============================================================
 * Response - Envoi des réponses HTTP au format JSON
 * ===============================================================
 *
 * Cette classe utilitaire standardise toutes les réponses HTTP
 * de l'API. Chaque réponse est un JSON avec le code HTTP approprié.
 *
 * Utilisation :
 *
 *   // Succès
 *   Response::succès(['data' => $valeur]);
 *   Response::créée(['id' => 1, ...]);        // 201 Created
 *
 *   // Erreurs
 *   Response::erreur('Message', 400);
 *   Response::nonTrouvé('Utilisateur introuvable');
 *   Response::accèsRefusé('Vous n\'avez pas les droits');
 *   Response::validationErreur('Champ requis');
 *   Response::nonAuthentifié('Token expiré');
 *   Response::conflit('Cette ressource existe déjà');
 *   Response::erreurServeur('Erreur interne');
 *
 * Toutes les méthodes utilisent le type de retour "never" car
 * elles terminent immédiatement l'exécution du script (exit).
 * ===============================================================
 */

class Response
{
    /**
     * Envoie une réponse JSON avec un code HTTP personnalisé.
     *
     * Il s'agit de la méthode de base utilisée par toutes les
     * autres méthodes de cette classe. Elle encode les données
     * en JSON, définit le code de statut HTTP et termine le script.
     *
     * @param array $data   Tableau associatif à convertir en JSON
     * @param int   $status Code HTTP (200, 201, 400, 401, 403, 404, 409, 422, 500)
     *
     * @return never        Termine toujours l'exécution
     */
    public static function json(array $data, int $status = 200): never
    {
        http_response_code($status);
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /**
     * Réponse 200 : Succès (retourne les données demandées).
     *
     * @param array $data Données à retourner au client
     *
     * @return never
     */
    public static function succès(array $data = []): never
    {
        self::json($data, 200);
    }

    /**
     * Réponse 201 : Ressource créée avec succès.
     * Utilisée après un INSERT réussi.
     *
     * @param array $data Données de la ressource créée
     *
     * @return never
     */
    public static function créée(array $data = []): never
    {
        self::json($data, 201);
    }

    /**
     * Réponse d'erreur avec code HTTP personnalisé.
     *
     * @param string $message Description lisible de l'erreur
     * @param int    $status  Code HTTP (défaut: 400)
     * @param array  $extra   Données additionnelles optionnelles
     *
     * @return never
     */
    public static function erreur(string $message, int $status = 400, array $extra = []): never
    {
        $data = array_merge(['message' => $message], $extra);
        self::json($data, $status);
    }

    /**
     * Réponse 401 : Authentification requise ou token invalide.
     *
     * @param string $message Message d'erreur personnalisé
     *
     * @return never
     */
    public static function nonAuthentifié(string $message = 'Token manquant ou invalide'): never
    {
        self::erreur($message, 401);
    }

    /**
     * Réponse 403 : Accès refusé (rôle insuffisant ou compte désactivé).
     *
     * @param string $message Message d'erreur personnalisé
     *
     * @return never
     */
    public static function accèsRefusé(string $message = 'Accès refusé'): never
    {
        self::erreur($message, 403);
    }

    /**
     * Réponse 404 : Ressource non trouvée.
     *
     * @param string $message Message d'erreur personnalisé
     *
     * @return never
     */
    public static function nonTrouvé(string $message = 'Ressource non trouvée'): never
    {
        self::erreur($message, 404);
    }

    /**
     * Réponse 409 : Conflit (ressource en double, état incompatible).
     *
     * @param string $message Message d'erreur personnalisé
     *
     * @return never
     */
    public static function conflit(string $message = 'Conflit'): never
    {
        self::erreur($message, 409);
    }

    /**
     * Réponse 422 : Données invalides (échec de validation).
     *
     * @param string $message Description de l'erreur de validation
     *
     * @return never
     */
    public static function validationErreur(string $message = 'Données invalides'): never
    {
        self::erreur($message, 422);
    }

    /**
     * Réponse 500 : Erreur interne du serveur.
     * Utilisée en cas d'exception non gérée.
     *
     * @param string $message Message d'erreur (caché en production)
     *
     * @return never
     */
    public static function erreurServeur(string $message = 'Erreur interne du serveur'): never
    {
        self::erreur($message, 500);
    }
}
