<?php
/**
 * Configuration de l'application.
 *
 * Ordre de priorité pour chaque paramètre :
 *   1. variable d'environnement (ex. définie par Apache : SetEnv DB_HOST 10.0.0.30)
 *   2. fichier config.local.php (non versionné, voir config.local.php.example)
 *   3. valeur par défaut ci-dessous
 */

$local = is_file(__DIR__ . '/config.local.php') ? require __DIR__ . '/config.local.php' : [];

$param = static function (string $nom, string $defaut) use ($local): string {
    $env = getenv($nom);
    if ($env !== false && $env !== '') {
        return $env;
    }
    return (string) ($local[$nom] ?? $defaut);
};

// --- Base de données MySQL / MariaDB ---
$DB_HOST = $param('DB_HOST', 'localhost');
$DB_PORT = $param('DB_PORT', '3306');
$DB_NAME = $param('DB_NAME', 'webapp_ha');
$DB_USER = $param('DB_USER', 'webapp');
$DB_PASS = $param('DB_PASS', 'webapp_password');

// --- Stockage des images ---
// En production, l'application est dans /var/www/html et le partage NFS est
// monté sur /var/www/html/images : __DIR__ . '/images' pointe donc au bon
// endroit en local comme sur les VM Web.
$IMAGES_DIR = $param('IMAGES_DIR', __DIR__ . '/images');
$IMAGES_URL = $param('IMAGES_URL', 'images');

/**
 * Retourne une connexion PDO (une seule par requête HTTP).
 * Le timeout court évite de bloquer Apache si le serveur MySQL est tombé.
 */
function db(): PDO
{
    global $DB_HOST, $DB_PORT, $DB_NAME, $DB_USER, $DB_PASS;
    static $pdo = null;

    if ($pdo === null) {
        $dsn = "mysql:host={$DB_HOST};port={$DB_PORT};dbname={$DB_NAME};charset=utf8mb4";
        $pdo = new PDO($dsn, $DB_USER, $DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_TIMEOUT            => 3,
        ]);
    }
    return $pdo;
}

/** Nom court de la machine qui sert la page (web1, web2...). */
function nom_serveur(): string
{
    return gethostname() ?: ($_SERVER['SERVER_NAME'] ?? 'inconnu');
}
