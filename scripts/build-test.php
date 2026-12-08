<?php
/**
 * Test build: runs the full production build, then exports a tagged ZIP.
 * Run via: composer run build:test -- <tag>
 *
 * Produces ../report-viewer-for-power-bi-<tag>.zip with version {version}-<tag>.
 * This is a single script rather than a composer script array because Composer
 * appends extra arguments to every step, which would pass the tag to npm and composer.
 */

$root = dirname( __DIR__ );
$tag  = $argv[1] ?? '';

if ( $tag === '' ) {
    echo "Usage: composer run build:test -- <tag>   (e.g. tooltip-debug)\n";
    exit( 1 );
}

$steps = [
    'composer install --no-dev --no-interaction',
    'cd react-app && npm ci && npm run build',
    'php scripts/export.php ' . escapeshellarg( $tag ),
];

chdir( $root );
foreach ( $steps as $step ) {
    echo "> {$step}\n";
    passthru( $step, $code );
    if ( $code !== 0 ) {
        echo "ERROR: step failed (exit {$code}): {$step}\n";
        exit( $code );
    }
}
