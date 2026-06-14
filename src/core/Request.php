<?php

/**
 * ===============================================================
 * Request - Représentation de la requête HTTP entrante
 * ===============================================================
 *
 * Cette classe encapsule toutes les données de la requête HTTP
 * entrante : méthode, URI, paramètres JSON, formulaire, fichiers,
 * en-têtes, token d'authentification, etc.
 *
 * Elle sert d'interface unique pour les contrôleurs afin d'éviter
 * d'accéder directement aux variables superglobales ($_GET, $_POST,
 * $_SERVER, $_FILES, etc.).
 *
 * Utilisation typique dans un contrôleur :
 *
 *   public function create(Request $req): void {
 *       $donnees = $req->corps();           // JSON body
 *       $fichier = $req->fichier('image');  // Upload
 *       $userId  = $req->param('id');       // Paramètre d'URL
 *       $token   = $req->token();           // Bearer token
 *   }
 * ===============================================================
 */

class Request
{
    /** @var array Corps de la requête décodée (tableau associatif issu du JSON) */
    private array $corps;

    /** @var array Paramètres extraits de l'URL (ex: {id}, {keyword}) */
    private array $parametres = [];

    /**
     * Constructeur : décode automatiquement le corps JSON
     * de la requête au moment de l'instanciation.
     */
    public function __construct()
    {
        $this->corps = $this->decoderCorps();
    }

    // ---------------------------------------------------------------
    // Informations de base
    // ---------------------------------------------------------------

    /**
     * Retourne la méthode HTTP utilisée (GET, POST, PUT, DELETE, PATCH...).
     *
     * @return string
     */
    public function methode(): string
    {
        return $_SERVER['REQUEST_METHOD'];
    }

    /**
     * Retourne l'URI demandée, sans les paramètres de query string.
     * Exemple : "/api/profils/42"
     *
     * @return string
     */
    public function uri(): string
    {
        $uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/';
        return $uri;
    }

    /**
     * Vérifie si la méthode HTTP de la requête correspond à celle donnée.
     * La comparaison est insensible à la casse.
     *
     * @param  string $methode Méthode à tester (ex: 'GET', 'post')
     * @return bool
     */
    public function est(string $methode): bool
    {
        return strtoupper($methode) === strtoupper($this->methode());
    }

    // ---------------------------------------------------------------
    // Corps de la requête (données JSON)
    // ---------------------------------------------------------------

    /**
     * Retourne l'intégralité du corps JSON décodé en tableau associatif.
     *
     * @return array Tableau associatif des données JSON
     *
     * Exemple :
     *   $data = $req->corps();
     *   $nom  = $data['nom'] ?? '';
     */
    public function corps(): array
    {
        return $this->corps;
    }

    /**
     * Récupère une valeur spécifique du corps JSON.
     *
     * @param  string $cle     Clé à récupérer dans le JSON
     * @param  mixed  $defaut  Valeur par défaut si la clé n'existe pas
     * @return mixed           Valeur trouvée ou $defaut
     *
     * Exemple :
     *   $nom = $req->input('nom', 'Inconnu');
     */
    public function input(string $cle, mixed $defaut = null): mixed
    {
        return $this->corps[$cle] ?? $defaut;
    }

    // ---------------------------------------------------------------
    // Paramètres GET (query string)
    // ---------------------------------------------------------------

    /**
     * Retourne tous les paramètres de la query string (?key=value).
     *
     * @return array
     */
    public function query(): array
    {
        return $_GET;
    }

    /**
     * Récupère un paramètre GET spécifique.
     *
     * @param  string $cle     Nom du paramètre
     * @param  mixed  $defaut  Valeur par défaut
     * @return mixed
     */
    public function get(string $cle, mixed $defaut = null): mixed
    {
        return $_GET[$cle] ?? $defaut;
    }

    // ---------------------------------------------------------------
    // Fichiers uploadés
    // ---------------------------------------------------------------

    /**
     * Retourne tous les fichiers uploadés ($_FILES).
     *
     * @return array
     */
    public function fichiers(): array
    {
        return $_FILES;
    }

    /**
     * Récupère un fichier uploadé spécifique.
     *
     * @param  string   $cle Nom du champ file
     * @return array|null     Tableau du fichier (name, type, tmp_name, error, size) ou null
     *
     * Exemple :
     *   $fichier = $req->fichier('avatar');
     *   if ($fichier && $fichier['error'] === UPLOAD_ERR_OK) {
     *       $tmp = $fichier['tmp_name'];
     *   }
     */
    public function fichier(string $cle): ?array
    {
        return isset($_FILES[$cle]) && is_array($_FILES[$cle]) ? $_FILES[$cle] : null;
    }

    // ---------------------------------------------------------------
    // Paramètres de route (extraits par le Router)
    // ---------------------------------------------------------------

    /**
     * Définit les paramètres extraits de l'URL par le routeur.
     *
     * Ces paramètres correspondent aux parties dynamiques de l'URL
     * définies dans les routes : /api/profils/{id} → ['id' => 42]
     *
     * @param array $params Tableau associatif des paramètres
     */
    public function setParametres(array $params): void
    {
        $this->parametres = $params;
    }

    /**
     * Récupère un paramètre de route spécifique.
     *
     * @param  string $cle     Nom du paramètre (id, keyword, etc.)
     * @param  mixed  $defaut  Valeur par défaut
     * @return mixed           Valeur du paramètre
     *
     * Exemple :
     *   $id = (int) $req->param('id');
     */
    public function param(string $cle, mixed $defaut = null): mixed
    {
        return $this->parametres[$cle] ?? $defaut;
    }

    /**
     * Retourne tous les paramètres de route.
     *
     * @return array
     */
    public function parametres(): array
    {
        return $this->parametres;
    }

    // ---------------------------------------------------------------
    // En-têtes HTTP (Headers)
    // ---------------------------------------------------------------

    /**
     * Récupère la valeur d'un en-tête HTTP spécifique.
     * La recherche est insensible à la casse.
     *
     * @param  string $nom Nom de l'en-tête (ex: 'authorization', 'content-type')
     * @return string      Valeur de l'en-tête ou chaîne vide
     */
    public function entete(string $nom): string
    {
        $nom = strtolower($nom);
        $entetes = $this->entetes();
        return $entetes[$nom] ?? '';
    }

    /**
     * Récupère tous les en-têtes HTTP de la requête.
     *
     * Fonctionne sur :
     * - Apache (via getallheaders())
     * - Nginx / CLI (via $_SERVER['HTTP_*'])
     * - Environnements avec REDIRECT_HTTP_AUTHORIZATION
     *
     * @return array Tableau associatif [nom-entete => valeur]
     */
    public function entetes(): array
    {
        $entetes = [];

        // Méthode 1 : getallheaders() (Apache/FPM)
        if (function_exists('getallheaders')) {
            $entetes = array_change_key_case(getallheaders(), CASE_LOWER);
        }

        // Méthode 2 : depuis $_SERVER (autres SAPI)
        foreach ($_SERVER as $cle => $valeur) {
            if (str_starts_with($cle, 'HTTP_')) {
                $nomEntete = strtolower(str_replace('_', '-', substr($cle, 5)));
                $entetes[$nomEntete] = $valeur;
            }
        }

        // Méthode 3 : cas particuliers (Authorization souvent perdu dans les réécritures)
        foreach (['HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION', 'Authorization'] as $source) {
            if (empty($entetes['authorization']) && !empty($_SERVER[$source])) {
                $entetes['authorization'] = $_SERVER[$source];
            }
        }

        return $entetes;
    }

    /**
     * Extrait le token JWT de l'en-tête Authorization: Bearer.
     *
     * Format attendu : "Authorization: Bearer <token>"
     *
     * @return string Le token JWT, ou chaîne vide si absent/malformé
     */
    public function token(): string
    {
        $auth = $this->entete('authorization');
        if ($auth === '' || stripos($auth, 'Bearer ') !== 0) {
            return '';
        }

        return trim(substr($auth, 7));
    }

    // ---------------------------------------------------------------
    // Informations du client
    // ---------------------------------------------------------------

    /**
     * Retourne l'adresse IP du client.
     *
     * Supporte les proxy/load balancers via X-Forwarded-For et X-Real-IP.
     * L'ordre de priorité est le suivant :
     *   1. HTTP_X_FORWARDED_FOR (première IP si chaîne)
     *   2. HTTP_X_REAL_IP
     *   3. HTTP_CLIENT_IP
     *   4. REMOTE_ADDR (direct)
     *
     * @return string Adresse IPv4/IPv6
     */
    public function ip(): string
    {
        $sources = ['HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'HTTP_CLIENT_IP'];
        foreach ($sources as $source) {
            $ip = $_SERVER[$source] ?? '';
            if ($ip !== '') {
                // X-Forwarded-For peut contenir une liste : "client, proxy1, proxy2"
                $ip = trim(explode(',', $ip)[0]);
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $ip;
                }
            }
        }

        return $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    }

    // ---------------------------------------------------------------
    // Méthodes privées
    // ---------------------------------------------------------------

    /**
     * Décode le corps brut de la requête (php://input) en tableau associatif.
     * Le corps doit être au format JSON.
     *
     * @return array Tableau associatif, ou [] si corps vide ou non-JSON
     */
    private function decoderCorps(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw === false || $raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }
}
