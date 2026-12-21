<?php
/**
 * Enregistre l'affichage d'une image dans la table `logs`.
 * Appelé en POST par script.js avec le champ image_id.
 * Réponses : 204 (enregistré), 400 (id invalide), 405 (mauvaise méthode), 503 (BD en panne).
 */
require __DIR__ . '/config.php';

header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}

$imageId = filter_input(INPUT_POST, 'image_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$imageId) {
    http_response_code(400);
    exit;
}

try {
    // INSERT ... SELECT : la ligne n'est créée que si l'image existe vraiment.
    $requete = db()->prepare(
        'INSERT INTO logs (image_id, serveur_web) SELECT id, ? FROM images WHERE id = ?'
    );
    $requete->execute([nom_serveur(), $imageId]);

    http_response_code($requete->rowCount() === 1 ? 204 : 400);
} catch (PDOException $e) {
    error_log('[webapp] Échec du log d\'affichage : ' . $e->getMessage());
    http_response_code(503);
}
