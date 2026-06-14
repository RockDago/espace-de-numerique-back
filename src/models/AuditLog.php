<?php

/**
 * ---------------------------------------------------------------
 * AuditLog - Journalisation des actions utilisateur
 * ---------------------------------------------------------------
 *
 * Enregistre les actions importantes effectuées par les utilisateurs
 * (connexion, création, modification, suppression) dans la table
 * `audit_logs` pour le suivi et la traçabilité.
 */

class AuditLog
{
    /**
     * Enregistre une action dans le journal d'audit.
     *
     * @param  array|null $utilisateur Utilisateur ayant effectué l'action
     * @param  string     $action      Nom de l'action (ex: 'profil_create', 'login_superadmin')
     * @param  string|null $typeEntité Type d'entité concernée (ex: 'profil', 'activite', 'direction')
     * @param  mixed      $idEntité    ID de l'entité concernée
     * @param  array      $metadata    Données supplémentaires (JSON)
     */
    public static function journaliser(
        ?array $utilisateur,
        string $action,
        ?string $typeEntité = null,
        mixed $idEntité = null,
        array $metadata = []
    ): void {
        try {
            // Ne rien faire si la table n'existe pas
            if (!Schema::tableExists('audit_logs')) {
                return;
            }

            Database::insert(
                "INSERT INTO audit_logs (user_id, direction_id, action, entity_type, entity_id, metadata, ip_address)
                 VALUES (?, ?, ?, ?, ?, ?, ?)",
                [
                    $utilisateur['id'] ?? null,
                    $utilisateur['direction_id'] ?? null,
                    $action,
                    $typeEntité,
                    $idEntité,
                    json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    $_SERVER['REMOTE_ADDR'] ?? null,
                ]
            );
        } catch (Throwable $exception) {
            // Ne pas bloquer l'application si l'audit échoue
            error_log('Échec de la journalisation : ' . $exception->getMessage());
        }
    }

    // ---------------------------------------------------------------
    // Alias anglais pour compatibilité ascendante
    // ---------------------------------------------------------------

    public static function log(?array $u, string $a, ?string $t = null, $id = null, array $m = [])
    {
        return self::journaliser($u, $a, $t, $id, $m);
    }
}
