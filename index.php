<?php
/**
 * Page principale : carrousel plein écran alimenté par la table `images`.
 */
require __DIR__ . '/config.php';

$serveur = nom_serveur();
$images  = [];
$erreur  = null;

try {
    $lignes = db()
        ->query('SELECT id, nom_fichier, texte FROM images ORDER BY ordre_affichage, id')
        ->fetchAll();

    // On n'affiche que les images réellement présentes sur le stockage (NFS).
    // basename() empêche un nom de fichier en base de sortir du dossier.
    foreach ($lignes as $ligne) {
        $fichier = basename($ligne['nom_fichier']);
        if (is_file($IMAGES_DIR . '/' . $fichier)) {
            $images[] = [
                'id'    => (int) $ligne['id'],
                'url'   => $IMAGES_URL . '/' . rawurlencode($fichier),
                'texte' => $ligne['texte'],
            ];
        }
    }
} catch (PDOException $e) {
    // Détail technique dans le journal Apache, message neutre à l'écran.
    error_log('[webapp] Connexion MySQL impossible : ' . $e->getMessage());
    $erreur = 'Base de données indisponible.';
    http_response_code(503);
}

$h = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Application Web HA — <?= $h($serveur) ?></title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <main id="slide" class="slide" aria-live="polite">
        <header class="haut">
            <h1 id="texte" class="texte">
                <?= $h($erreur ?? ($images[0]['texte'] ?? 'Aucune image à afficher')) ?>
            </h1>
            <p id="heure" class="heure"></p>
        </header>

        <?php if (count($images) > 1): ?>
            <button type="button" class="nav nav-prec" id="precedent" aria-label="Image précédente">&#8249;</button>
            <button type="button" class="nav nav-suiv" id="suivant" aria-label="Image suivante">&#8250;</button>
        <?php endif; ?>
    </main>

    <footer class="badge" title="Serveur Web ayant servi cette page">
        Servi par <strong><?= $h($serveur) ?></strong>
        <?php if (!empty($_SERVER['SERVER_ADDR'])): ?>
            · <?= $h($_SERVER['SERVER_ADDR']) ?>
        <?php endif; ?>
    </footer>

    <!-- Données transmises au JavaScript (encodage JSON sûr dans du HTML) -->
    <script id="donnees-images" type="application/json"><?=
        json_encode($images, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE)
    ?></script>
    <script src="script.js"></script>
</body>
</html>
