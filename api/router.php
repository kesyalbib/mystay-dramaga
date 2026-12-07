<?php
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$file = __DIR__ . '/..' . ($uri === '/' ? '/index.php' : $uri);

if (file_exists($file) && pathinfo($file, PATHINFO_EXTENSION) === 'php') {
    chdir(dirname($file));
    require $file;
} else {
    http_response_code(404);
    echo "404 Not Found";
}