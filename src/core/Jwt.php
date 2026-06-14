<?php

/**
 * ===============================================================
 * Jwt - Gestion des JSON Web Tokens (JWT)
 * ===============================================================
 *
 * Cette classe permet de créer (encoder) et de vérifier (décoder)
 * des tokens JWT en utilisant l'algorithme HMAC-SHA256 (HS256).
 *
 * Un token JWT est composé de 3 parties séparées par des points :
 *   1. En-tête (header)     → algorithme et type
 *   2. Payload              → données utilisateur (sub, role, exp...)
 *   3. Signature            → vérification de l'intégrité
 *
 * Utilisation :
 *   $token  = Jwt::encoder(['sub' => 1, 'role' => 'admin'], $secret);
 *   $payload = Jwt::decoder($token, $secret);
 * ===============================================================
 */

class Jwt
{
    // ---------------------------------------------------------------
    // Encodage/décodage base64 URL-safe
    // ---------------------------------------------------------------

    /**
     * Encode une chaîne binaire en base64 adapté aux URL.
     *
     * Le base64 standard utilise +, / et = qui ne sont pas
     * URL-safe. Cette méthode les remplace par -, _ et supprime
     * le padding (=).
     *
     * @param  string $données Données binaires à encoder
     * @return string          Encodé base64 URL-safe
     */
    private static function base64UrlEncoder(string $données): string
    {
        return rtrim(strtr(base64_encode($données), '+/', '-_'), '=');
    }

    /**
     * Décode une chaîne base64 URL-safe en données binaires.
     *
     * Effectue l'opération inverse de base64UrlEncoder().
     *
     * @param  string $données Chaîne base64 URL-safe
     * @return string          Données binaires décodées
     *
     * @throws Exception Si l'encodage est invalide
     */
    private static function base64UrlDecoder(string $données): string
    {
        $décodé = base64_decode(strtr($données, '-_', '+/'), true);
        if ($décodé === false) {
            throw new Exception('Encodage JWT invalide');
        }
        return $décodé;
    }

    // ---------------------------------------------------------------
    // Création de token
    // ---------------------------------------------------------------

    /**
     * Crée un token JWT signé avec HMAC-SHA256.
     *
     * Le payload doit contenir au minimum les champs suivants :
     * - 'sub' : identifiant unique de l'utilisateur
     * - 'role' : rôle de l'utilisateur
     * - 'exp' : timestamp d'expiration (optionnel, ajouté par l'appelant)
     * - 'iat' : timestamp de création (optionnel, ajouté par l'appelant)
     *
     * @param  array  $payload Données à embarquer dans le token
     * @param  string $secret  Clé secrète partagée pour la signature HMAC
     *
     * @return string Token JWT complet (3 parties séparées par des points)
     *
     * Exemple :
     *   $token = Jwt::encoder([
     *       'sub'  => 42,
     *       'role' => 'admin',
     *       'exp'  => time() + 28800,
     *   ], $secret);
     */
    public static function encoder(array $payload, string $secret): string
    {
        // --- 1. En-tête : algorithme HS256, type JWT ---
        $entête = ['alg' => 'HS256', 'typ' => 'JWT'];
        $entêteEncodé = self::base64UrlEncoder(json_encode($entête));

        // --- 2. Payload : les données utilisateur encodées ---
        $payloadEncodé = self::base64UrlEncoder(json_encode($payload));

        // --- 3. Signature : HMAC-SHA256 de "entête.payload" ---
        $signature = hash_hmac('sha256', $entêteEncodé . '.' . $payloadEncodé, $secret, true);
        $signatureEncodé = self::base64UrlEncoder($signature);

        // --- 4. Assemblage final ---
        return $entêteEncodé . '.' . $payloadEncodé . '.' . $signatureEncodé;
    }

    // ---------------------------------------------------------------
    // Vérification de token
    // ---------------------------------------------------------------

    /**
     * Vérifie la validité d'un token JWT et retourne son payload.
     *
     * Cette méthode effectue 3 vérifications :
     *   1. Format : le token doit avoir exactement 3 parties
     *   2. Algorithme : doit être HS256 (refuse tout autre algo)
     *   3. Signature : doit correspondre à la clé secrète
     *   4. Expiration : si 'exp' est présent, il ne doit pas être dépassé
     *
     * @param  string $jwt    Token JWT à vérifier et décoder
     * @param  string $secret Clé secrète ayant servi à signer
     *
     * @return array          Payload décodé (sub, role, etc.)
     *
     * @throws Exception      Si le token est invalide, falsifié ou expiré
     *
     * Exemple :
     *   try {
     *       $payload = Jwt::decoder($token, $secret);
     *       $userId = $payload['sub'];
     *   } catch (Exception $e) {
     *       // Token invalide ou expiré
     *   }
     */
    public static function decoder(string $jwt, string $secret): array
    {
        // --- 1. Vérifier le format (3 parties) ---
        $parties = explode('.', $jwt);
        if (count($parties) !== 3) {
            throw new Exception('Format de token invalide');
        }

        [$entêteEncodé, $payloadEncodé, $signatureEncodé] = $parties;

        // --- 2. Vérifier l'en-tête (algorithme HS256) ---
        $entête = json_decode(self::base64UrlDecoder($entêteEncodé), true);
        if (!is_array($entête) || ($entête['alg'] ?? '') !== 'HS256') {
            throw new Exception('Algorithme JWT invalide ou non autorisé');
        }

        // --- 3. Vérifier la signature (protection contre la falsification) ---
        $signatureAttendue = self::base64UrlEncoder(
            hash_hmac('sha256', $entêteEncodé . '.' . $payloadEncodé, $secret, true)
        );

        // hash_equals() compare en temps constant (protection timing attack)
        if (!hash_equals($signatureAttendue, $signatureEncodé)) {
            throw new Exception('Signature JWT invalide (token falsifié)');
        }

        // --- 4. Décoder le payload ---
        $payload = json_decode(self::base64UrlDecoder($payloadEncodé), true);
        if (!is_array($payload) || !isset($payload['sub'])) {
            throw new Exception('Payload JWT invalide (sub manquant)');
        }

        // --- 5. Vérifier l'expiration ---
        if (isset($payload['exp']) && time() > $payload['exp']) {
            throw new Exception('Token JWT expiré');
        }

        return $payload;
    }
}
