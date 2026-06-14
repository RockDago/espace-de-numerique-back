<?php

/**
 * ===============================================================
 * RateLimiter - Limitation du débit des requêtes
 * ===============================================================
 *
 * Système simple de limitation de débit basé sur fichier.
 * Stocke les tentatives dans storage/rate-limit/ avec une durée
 * de conservation automatique (nettoyage à l'écriture).
 *
 * Utilisation :
 *
 *   // Vérifier avant traitement
 *   $limiter = new RateLimiter('login', 5, 900);  // 5 tentatives / 15 min
 *   if ($limiter->aAtteintLaLimite('192.168.1.1')) {
 *       Response::erreur('Trop de tentatives. Réessayez dans 15 minutes.', 429);
 *   }
 *   $limiter->enregistrer('192.168.1.1');
 *
 *   // Vérifier et enregistrer en une seule étape (après échec)
 *   if ($limiter->tropDeTentatives('192.168.1.1')) {
 *       Response::erreur('Trop de tentatives.', 429);
 *   }
 *
 * Les fichiers expirés (> durée de la fenêtre * 2) sont automatiquement
 * nettoyés à chaque nouvelle écriture.
 *
 * @version 1.0.0
 * ===============================================================
 */

class RateLimiter
{
    /** @var string Répertoire de stockage des fichiers de taux */
    private string $répertoire;

    /** @var string Identifiant de l'action limitée (ex: 'login', 'api') */
    private string $action;

    /** @var int Nombre maximum de tentatives autorisées dans la fenêtre */
    private int $maxTentatives;

    /** @var int Durée de la fenêtre en secondes */
    private int $fenêtre;

    /**
     * @param string $action       Nom de l'action à limiter (ex: 'login')
     * @param int    $maxTentatives Nombre max de tentatives (défaut: 5)
     * @param int    $fenêtre       Fenêtre en secondes (défaut: 900 = 15 min)
     */
    public function __construct(
        string $action = 'default',
        int $maxTentatives = 5,
        int $fenêtre = 900
    ) {
        $this->action = $action;
        $this->maxTentatives = $maxTentatives;
        $this->fenêtre = $fenêtre;
        $this->répertoire = dirname(__DIR__, 2) . '/storage/rate-limit';

        // Créer le répertoire s'il n'existe pas
        if (!is_dir($this->répertoire)) {
            @mkdir($this->répertoire, 0750, true);
        }
    }

    /**
     * Génère le chemin du fichier pour une clé donnée (ex: IP).
     */
    private function chemin(string $clé): string
    {
        $hash = hash('sha256', $this->action . '|' . $clé);
        return $this->répertoire . '/' . $hash . '.tmp';
    }

    /**
     * Vérifie si la limite est atteinte sans enregistrer de tentative.
     *
     * @param  string $clé Identifiant (adresse IP, matricule, etc.)
     * @return bool  true si la limite est atteinte
     */
    public function aAtteintLaLimite(string $clé): bool
    {
        $fichier = $this->chemin($clé);

        if (!is_file($fichier)) {
            return false;
        }

        $contenu = @file_get_contents($fichier);
        if ($contenu === false) {
            return false;
        }

        $données = json_decode($contenu, true);
        if (!is_array($données) || empty($données['tentatives'])) {
            return false;
        }

        // Nettoyer les tentatives expirées
        $seuil = time() - $this->fenêtre;
        $récentes = array_values(array_filter(
            $données['tentatives'],
            static fn(int $timestamp): bool => $timestamp >= $seuil
        ));

        return count($récentes) >= $this->maxTentatives;
    }

    /**
     * Vérifie si l'utilisateur a dépassé la limite (appel complet).
     * Enregistre une tentative si la limite n'est pas atteinte.
     *
     * @param  string $clé Identifiant (adresse IP)
     * @return bool  true si la limite est atteinte (trop de tentatives)
     */
    public function tropDeTentatives(string $clé): bool
    {
        if ($this->aAtteintLaLimite($clé)) {
            return true;
        }

        $this->enregistrer($clé);
        return false;
    }

    /**
     * Enregistre une nouvelle tentative.
     *
     * @param string $clé Identifiant (adresse IP)
     */
    public function enregistrer(string $clé): void
    {
        $fichier = $this->chemin($clé);
        $données = ['tentatives' => []];

        // Charger les tentatives existantes
        if (is_file($fichier)) {
            $contenu = @file_get_contents($fichier);
            if ($contenu !== false) {
                $existantes = json_decode($contenu, true);
                if (is_array($existantes) && isset($existantes['tentatives'])) {
                    $données['tentatives'] = $existantes['tentatives'];
                }
            }
        }

        // Ajouter la tentative actuelle
        $données['tentatives'][] = time();

        // Nettoyer les anciennes tentatives (expirées)
        $seuil = time() - $this->fenêtre;
        $données['tentatives'] = array_values(array_filter(
            $données['tentatives'],
            static fn(int $timestamp): bool => $timestamp >= $seuil
        ));

        @file_put_contents($fichier, json_encode($données), LOCK_EX);

        // Nettoyage périodique (1 fois sur 10) : supprimer les fichiers expirés
        if (random_int(1, 10) === 1) {
            $this->nettoyer();
        }
    }

    /**
     * Supprime les fichiers de tentatives expirés (plus de 2 fenêtres).
     */
    private function nettoyer(): void
    {
        $fichiers = glob($this->répertoire . '/*.tmp');
        if ($fichiers === false) {
            return;
        }

        $seuil = time() - ($this->fenêtre * 2);

        foreach ($fichiers as $fichier) {
            if (is_file($fichier) && filemtime($fichier) < $seuil) {
                @unlink($fichier);
            }
        }
    }

    /**
     * Réinitialise le compteur de tentatives pour une clé.
     *
     * @param string $clé Identifiant (adresse IP)
     */
    public function réinitialiser(string $clé): void
    {
        $fichier = $this->chemin($clé);
        if (is_file($fichier)) {
            @unlink($fichier);
        }
    }

    // ---------------------------------------------------------------
    // Alias anglais pour compatibilité
    // ---------------------------------------------------------------

    public function isLimited(string $key): bool { return $this->aAtteintLaLimite($key); }
    public function isRateLimited(string $key): bool { return $this->tropDeTentatives($key); }
    public function hit(string $key): void { $this->enregistrer($key); }
    public function reset(string $key): void { $this->réinitialiser($key); }
}
