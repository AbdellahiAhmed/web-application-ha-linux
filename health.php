<?php
/**
 * Health-check pour HAProxy (option httpchk GET /health.php).
 * Volontairement sans accès à la base ni inclusion de config.php :
 * il vérifie seulement qu'Apache + PHP répondent sur ce serveur.
 */
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
http_response_code(200);
echo 'OK';
