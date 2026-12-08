<?php

declare(strict_types=1);

// The bundle is tested inside a Catlyn project: find its root by walking up to vendor/autoload.php.
$root = getenv('CATLYN_PROJECT_ROOT') ?: null;
for ($dir = __DIR__; !$root && $dir !== dirname($dir); $dir = dirname($dir)) {
    if (is_file($dir . '/vendor/autoload.php') && is_dir($dir . '/config')) {
        $root = $dir;
    }
}
if (!$root) {
    fwrite(STDERR, "Run the tests from a Catlyn project that requires this bundle (or set CATLYN_PROJECT_ROOT).\n");
    exit(1);
}

define('CATLYN_PROJECT_ROOT', $root);
foreach (['APP_ENV' => 'test', 'CATLYN_SKIP_DOTENV_FILE' => true] as $name => $value) {
    putenv("$name=$value");
    $_ENV[$name] = $_SERVER[$name] = $value;
}

$loader = require $root . '/vendor/autoload.php';
$loader->addPsr4('Vezo\\CatlynWorkspaceBundle\\Tests\\', __DIR__ . '/');

\Catlyn\Bootstrap::setProjectRoot();
\Catlyn\Bootstrap::bootstrap();
