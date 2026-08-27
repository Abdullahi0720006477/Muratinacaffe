<?php
/**
 * Router for the PHP built-in server (desktop launcher).
 * Blocks direct access to sensitive paths that .htaccess would normally
 * protect under Apache, then lets the server handle everything else.
 */
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/';

if (preg_match('#^/(config|database|includes|launcher)(/|$)#i', $path)
    || preg_match('#^/uploads/.*\.php#i', $path)
    || preg_match('#\.(sql|md|log|ini|htaccess|gitignore)$#i', $path)) {
    http_response_code(403);
    exit('Forbidden');
}

return false; // serve the request normally
