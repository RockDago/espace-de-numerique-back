<?php

/**
 * ===============================================================
 * Router - Routeur HTTP simple avec support des middlewares
 * ===============================================================
 *
 * Ce routeur permet de :
 * - Définir des routes avec les méthodes HTTP standard
 *   (GET, POST, PUT, PATCH, DELETE)
 * - Extraire les paramètres dynamiques d'URL ({id}, {keyword}, etc.)
 * - Chaîner des middlewares par route ou globalement
 * - Dispatcher la requête vers le bon contrôleur automatiquement
 *
 * Principe de fonctionnement :
 *
 *   1. Les routes sont enregistrées dans $this->routes avec
 *      leur méthode HTTP, leur pattern d'URL et leur handler.
 *   2. À chaque requête, le routeur parcourt la liste des routes
 *      et vérifie si l'URI correspond via une expression régulière.
 *   3. Les paramètres {id} dans l'URL sont extraits et injectés
 *      dans l'objet Request via setParametres().
 *   4. Les middlewares sont exécutés avant le contrôleur.
 *   5. Si aucune route ne correspond, une réponse 404 est renvoyée.
 *
 * Utilisation dans public/index.php :
 *
 *   $routeur = new Router();
 *   $routeur->get('/api/profils', [UtilisateurController::class, 'getAll']);
 *   $routeur->post('/api/profils/{id}/image', [..., 'uploadImage'], [$middleware]);
 *   $routeur->dispatcher(new Request());
 * ===============================================================
 */

class Router
{
    /** @var string|null Préfixe de chemin de base (sous-dossier web) */
    private static ?string $cheminBase = null;

    /**
     * Détecte et retourne le préfixe de chemin de base.
     *
     * Quand l'API est dans un sous-dossier (ex: /Espace-de-Travail-Numerique/backend/public/),
     * REQUEST_URI contient le chemin complet alors que les routes sont définies
     * sans ce préfixe. Cette méthode détecte la partie à ignorer.
     */
    private static function cheminBase(): string
    {
        if (self::$cheminBase !== null) {
            return self::$cheminBase;
        }

        $script = $_SERVER['SCRIPT_NAME'] ?? '';
        $prefix = dirname($script);
        $prefix = str_replace('\\', '/', $prefix);
        $prefix = rtrim($prefix, '/');

        self::$cheminBase = $prefix;
        return self::$cheminBase;
    }

    /**
     * Liste des routes enregistrées.
     *
     * Chaque entrée contient :
     * - 'methode'     → Méthode HTTP en majuscules (GET, POST, etc.)
     * - 'chemin'      → Pattern d'URL (ex: /api/profils/{id})
     * - 'handler'     → Callable ou [Classe, méthode] du contrôleur
     * - 'middlewares' → Tableau de callables à exécuter avant le handler
     *
     * @var array<int, array{methode: string, chemin: string, handler: callable|array, middlewares: array}>
     */
    private array $routes = [];

    /**
     * Middlewares applicables à toutes les routes (exécutés en premier).
     *
     * Utile pour l'authentification globale, le logging, etc.
     *
     * @var array<int, callable>
     */
    private array $middlewaresGlobaux = [];

    // ---------------------------------------------------------------
    // Gestion des middlewares globaux
    // ---------------------------------------------------------------

    /**
     * Ajoute un middleware exécuté sur toutes les routes,
     * avant les middlewares spécifiques de chaque route.
     *
     * Un middleware global reçoit l'objet Request en paramètre.
     * S'il retourne un tableau (ex: données utilisateur), celui-ci
     * est fusionné dans les paramètres de la requête sous la clé
     * '_utilisateur'.
     *
     * @param callable $middleware Fonction de signature :
     *                             function(Request $req): array|null
     *
     * Exemple :
     *   $routeur->middlewareGlobal(function(Request $req) {
     *       return AuthMiddleware::vérifier($req);
     *   });
     */
    public function middlewareGlobal(callable $middleware): void
    {
        $this->middlewaresGlobaux[] = $middleware;
    }

    // ---------------------------------------------------------------
    // Enregistrement des routes
    // ---------------------------------------------------------------

    /**
     * Ajoute une route à la liste interne.
     *
     * C'est la méthode de base utilisée par get(), post(), put(),
     * patch() et delete(). Elle stocke la route avec ses métadonnées
     * pour le dispatch ultérieur.
     *
     * @param string          $methode     Méthode HTTP (GET, POST, PUT, DELETE, PATCH)
     * @param string          $chemin      Pattern d'URL (ex: /api/profils/{id})
     * @param callable|array  $handler     Fonction ou [Classe, méthode] du contrôleur
     * @param array           $middlewares Liste de middlewares (callables) pour cette route
     *
     * Exemple :
     *   $routeur->ajouter('GET', '/api/profils', [$ctrl, 'getAll']);
     */
    public function ajouter(
        string $methode,
        string $chemin,
        callable|array $handler,
        array $middlewares = []
    ): void {
        $this->routes[] = [
            'methode'     => strtoupper($methode),
            'chemin'      => $chemin,
            'handler'     => $handler,
            'middlewares' => $middlewares,
        ];
    }

    // ---------------------------------------------------------------
    // Méthodes de confort pour chaque méthode HTTP
    // ---------------------------------------------------------------

    /**
     * Enregistre une route GET (lecture de ressources).
     *
     * @param string          $chemin      Pattern d'URL
     * @param callable|array  $handler     Contrôleur à exécuter
     * @param array           $middlewares Middlewares optionnels
     */
    public function get(string $chemin, callable|array $handler, array $middlewares = []): void
    {
        $this->ajouter('GET', $chemin, $handler, $middlewares);
    }

    /**
     * Enregistre une route POST (création de ressources ou login).
     *
     * @param string          $chemin      Pattern d'URL
     * @param callable|array  $handler     Contrôleur à exécuter
     * @param array           $middlewares Middlewares optionnels
     */
    public function post(string $chemin, callable|array $handler, array $middlewares = []): void
    {
        $this->ajouter('POST', $chemin, $handler, $middlewares);
    }

    /**
     * Enregistre une route PUT (mise à jour complète d'une ressource).
     *
     * @param string          $chemin      Pattern d'URL
     * @param callable|array  $handler     Contrôleur à exécuter
     * @param array           $middlewares Middlewares optionnels
     */
    public function put(string $chemin, callable|array $handler, array $middlewares = []): void
    {
        $this->ajouter('PUT', $chemin, $handler, $middlewares);
    }

    /**
     * Enregistre une route PATCH (mise à jour partielle d'une ressource).
     *
     * @param string          $chemin      Pattern d'URL
     * @param callable|array  $handler     Contrôleur à exécuter
     * @param array           $middlewares Middlewares optionnels
     */
    public function patch(string $chemin, callable|array $handler, array $middlewares = []): void
    {
        $this->ajouter('PATCH', $chemin, $handler, $middlewares);
    }

    /**
     * Enregistre une route DELETE (suppression d'une ressource).
     *
     * @param string          $chemin      Pattern d'URL
     * @param callable|array  $handler     Contrôleur à exécuter
     * @param array           $middlewares Middlewares optionnels
     */
    public function delete(string $chemin, callable|array $handler, array $middlewares = []): void
    {
        $this->ajouter('DELETE', $chemin, $handler, $middlewares);
    }

    // ---------------------------------------------------------------
    // Dispatch de la requête
    // ---------------------------------------------------------------

    /**
     * Analyse la requête HTTP entrante, trouve la route correspondante,
     * exécute les middlewares (globaux puis spécifiques), puis appelle
     * le contrôleur.
     *
     * Algorithme :
     *   1. Récupérer la méthode HTTP et l'URI depuis l'objet Request
     *   2. Normaliser l'URI (supprimer 'public/' si présent)
     *   3. Parcourir toutes les routes enregistrées
     *   4. Pour chaque route, vérifier la méthode puis le pattern
     *   5. Extraire les paramètres dynamiques ({id}, etc.) de l'URL
     *   6. Exécuter les middlewares dans l'ordre
     *   7. Exécuter le handler (contrôleur)
     *   8. Si aucune route ne correspond → réponse 404 JSON
     *
     * @param Request $requête L'objet requête à dispatcher
     *
     * @return void
     */
    public function dispatcher(Request $requête): void
    {
        $methode = $requête->methode();
        $uri     = $requête->uri();

        // Supprimer le préfixe du chemin de base (sous-dossier web)
        // Ex: /Espace-de-Travail-Numerique/backend/public/api/login → /api/login
        $uri = $this->normaliserUri($uri);

        foreach ($this->routes as $route) {
            // --- Étape 1 : Vérifier la méthode HTTP ---
            if ($route['methode'] !== $methode) {
                continue;
            }

            // --- Étape 2 : Vérifier le chemin avec une regex ---
            $pattern = $this->cheminVersPattern($route['chemin']);

            if (!preg_match($pattern, $uri, $matches)) {
                continue;
            }

            // --- Étape 3 : Extraire les paramètres dynamiques ---
            array_shift($matches); // Supprimer le match complet (index 0)
            $paramêtres = $this->extraireParamêtres($route['chemin'], $matches);
            $requête->setParametres($paramêtres);

            // --- Étape 4 : Exécuter les middlewares globaux ---
            foreach ($this->middlewaresGlobaux as $mw) {
                $résultat = $mw($requête);

                // Si le middleware retourne un tableau (ex: infos utilisateur),
                // on le stocke dans les paramètres de la requête
                if (is_array($résultat)) {
                    $requête->setParametres(array_merge(
                        $requête->parametres(),
                        ['_utilisateur' => $résultat]
                    ));
                }
            }

            // --- Étape 5 : Exécuter les middlewares de la route ---
            foreach ($route['middlewares'] as $mw) {
                $mw($requête);
            }

            // --- Étape 6 : Exécuter le contrôleur ---
            $this->exécuterHandler($route['handler'], $requête);
            return;
        }

        // --- Aucune route trouvée : réponse 404 ---
        Response::json(['message' => 'Route non trouvée'], 404);
    }

    // ---------------------------------------------------------------
    // Méthodes privées - Normalisation d'URI
    // ---------------------------------------------------------------

    /**
     * Normalise l'URI en supprimant le préfixe de sous-dossier web.
     *
     * Quand l'application est dans un sous-dossier du serveur web
     * (ex: http://localhost/Espace-de-Travail-Numerique/backend/public/),
     * $_SERVER['REQUEST_URI'] retourne le chemin complet. Cette méthode
     * supprime la partie qui correspond au dossier de l'application
     * pour ne garder que la route relative (ex: /api/profils).
     *
     * Exemples :
     *   '/Espace-de-Travail-Numerique/backend/public/api/profils' → '/api/profils'
     *   '/api/profils' → '/api/profils'
     *   '/public/api/profils' → '/api/profils'
     *
     * @param  string $uri L'URI brute depuis la requête
     * @return string      L'URI normalisée (toujours commençant par /)
     */
    private function normaliserUri(string $uri): string
    {
        // 1. Supprimer le préfixe de sous-dossier web (SCRIPT_NAME - index.php)
        $cheminBase = self::cheminBase();
        if ($cheminBase !== '' && $cheminBase !== '/') {
            if (str_starts_with($uri, $cheminBase)) {
                $uri = substr($uri, strlen($cheminBase));
            }
        }

        // 2. Si l'URI contient 'public' en premier segment, on le supprime
        // (utile quand le built-in server PHP est utilisé)
        $parties = explode('/', trim($uri, '/'));
        if (isset($parties[0]) && $parties[0] === 'public') {
            array_shift($parties);
            $uri = '/' . implode('/', $parties);
        }

        return $uri === '' || $uri === '/' ? '/' : rtrim($uri, '/');
    }

    // ---------------------------------------------------------------
    // Méthodes privées - Transformation des patterns
    // ---------------------------------------------------------------

    /**
     * Convertit un chemin contenant des paramètres {id} en
     * expression régulière exploitable par preg_match().
     *
     * Chaque paramètre {nom} est transformé en un groupe
     * nommé (?P<nom>[^/]+) qui capture tout caractère sauf '/'.
     *
     * @param  string $chemin Le pattern d'URL (ex: /api/profils/{id})
     * @return string         L'expression régulière (ex: #^/api/profils/(?P<id>[^/]+)$#)
     *
     * Exemple :
     *   '/api/profils/{id}'           → '#^/api/profils/(?P<id>[^/]+)$#'
     *   '/api/activites/search/{keyword}' → '#^/api/activites/search/(?P<keyword>[^/]+)$#'
     */
    private function cheminVersPattern(string $chemin): string
    {
        // Échapper les slashes et remplacer {param} par un groupe capturant nommé
        $pattern = preg_replace('/\{([a-zA-Z_]+)\}/', '(?P<$1>[^/]+)', $chemin);
        return '#^' . $pattern . '$#';
    }

    // ---------------------------------------------------------------
    // Méthodes privées - Extraction des paramètres
    // ---------------------------------------------------------------

    /**
     * Extrait les paramètres nommés depuis les matches retournés
     * par preg_match() sur le pattern de la route.
     *
     * Fonctionnement :
     *   1. On recherche tous les {noms} dans le chemin original
     *   2. Pour chaque nom trouvé, on récupère la valeur correspondante
     *      dans le tableau $matches (qui contient les groupes capturés)
     *
     * @param  string $chemin  Le pattern d'URL original (ex: /api/profils/{id})
     * @param  array  $matches Les résultats de preg_match (groupes capturés)
     * @return array           Tableau associatif [nom => valeur]
     *
     * Exemple :
     *   chemin: '/api/profils/{id}'
     *   matches: ['42']
     *   → ['id' => '42']
     */
    private function extraireParamêtres(string $chemin, array $matches): array
    {
        $paramêtres = [];

        // Extraire les noms des paramètres depuis le pattern du chemin
        preg_match_all('/\{([a-zA-Z_]+)\}/', $chemin, $noms);

        foreach ($noms[1] as $index => $nom) {
            // $matches[$index] correspond à la valeur capturée pour ce groupe
            $paramêtres[$nom] = $matches[$index] ?? null;
        }

        return $paramêtres;
    }

    // ---------------------------------------------------------------
    // Méthodes privées - Exécution du handler
    // ---------------------------------------------------------------

    /**
     * Exécute le handler (contrôleur) de la route.
     *
     * Deux formes possibles :
     *
     * 1. Tableau [Classe::class, 'méthode'] :
     *    On instancie la classe et on appelle la méthode
     *    avec l'objet Request en paramètre.
     *    Exemple : [UtilisateurController::class, 'getAll']
     *
     * 2. Fonction anonyme (callable) :
     *    On l'appelle directement avec l'objet Request.
     *    Exemple : function(Request $req) { ... }
     *
     * @param callable|array $handler  Le handler à exécuter
     * @param Request        $requête  L'objet Request à passer au handler
     *
     * @return void
     */
    private function exécuterHandler(callable|array $handler, Request $requête): void
    {
        if (is_array($handler)) {
            // Format [Classe::class, 'méthode'] — instanciation automatique
            [$classe, $méthode] = $handler;
            $contrôleur = new $classe();
            $contrôleur->$méthode($requête);
        } else {
            // Callable direct (fonction anonyme)
            $handler($requête);
        }
    }
}
