<?php
/**
 * Export script: builds a minimal distributable ZIP.
 * Run via: composer run build
 *         or directly: php scripts/export.php [tag]
 *
 * The ZIP will contain only what WordPress needs (no node_modules, no src/).
 *
 * An optional tag marks a test build: the ZIP is named report-viewer-for-power-bi-{tag}.zip
 * and the plugin version becomes {version}-{tag}, so the build is identifiable in WP admin.
 * The folder inside the ZIP keeps the plugin slug, so uploading it replaces the installed plugin.
 */

$root      = dirname( __DIR__ );
$dist_dir  = $root . '/react-app/dist';
$slug      = 'report-viewer-for-power-bi';
$tag       = $argv[1] ?? '';

if ( $tag !== '' && ! preg_match( '/^[a-z0-9][a-z0-9.-]*$/i', $tag ) ) {
    echo "ERROR: Tag may only contain letters, numbers, dots and dashes.\n";
    exit( 1 );
}

$zip_name  = $tag === '' ? "{$slug}.zip" : "{$slug}-{$tag}.zip";
$zip_path  = dirname( $root ) . '/' . $zip_name;  // one level above plugin root

if ( ! is_dir( $dist_dir ) ) {
    echo "ERROR: react-app/dist not found. Run `composer run build:react` first.\n";
    exit( 1 );
}

// Files/dirs to include (relative to plugin root)
$include = [
    'report-viewer-for-power-bi.php',
    'uninstall.php',
    'readme.txt',
    'composer.json',
    'includes/',
    'vendor/',
    'react-app/dist/',
];

// Remove old zip
if ( file_exists( $zip_path ) ) {
    unlink( $zip_path );
}

$zip = new ZipArchive();
if ( $zip->open( $zip_path, ZipArchive::CREATE ) !== true ) {
    echo "ERROR: Cannot create zip at {$zip_path}\n";
    exit( 1 );
}

foreach ( $include as $item ) {
    $full = $root . '/' . $item;

    if ( is_file( $full ) ) {
        // Force dev mode off in the main plugin file so the ZIP always ships production-ready.
        if ( $item === 'report-viewer-for-power-bi.php' ) {
            $contents = file_get_contents( $full );
            $contents = preg_replace(
                "/define\(\s*'RVPBI_DEV_MODE'\s*,\s*(true|false)\s*\)/",
                "define( 'RVPBI_DEV_MODE', false )",
                $contents
            );
            // Test builds: suffix the version so they're identifiable and bust asset caches.
            if ( $tag !== '' ) {
                $contents = preg_replace( '/^(\s*\*\s*Version:\s*)(\S+)/m', '${1}${2}-' . $tag, $contents );
                $contents = preg_replace( "/(define\(\s*'RVPBI_VERSION'\s*,\s*')([^']+)/", '${1}${2}-' . $tag, $contents );
            }
            $zip->addFromString( $slug . '/' . $item, $contents );
        } else {
            $zip->addFile( $full, $slug . '/' . $item );
        }
        echo "  + {$item}\n";
    } elseif ( is_dir( $full ) ) {
        add_dir_to_zip( $zip, $full, $root, $slug );
    } else {
        echo "  WARNING: {$item} not found, skipping.\n";
    }
}

$zip->close();
echo "\nZIP created: {$zip_path}\n";

// ---------------------------------------------------------------------------

function add_dir_to_zip( ZipArchive $zip, string $dir, string $root, string $slug ): void {
    // Dirs to always skip (.vite removed — it contains manifest.json which production needs)
    $skip = [ 'node_modules', '.git' ];

    $iter = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
        RecursiveIteratorIterator::SELF_FIRST
    );

    foreach ( $iter as $file ) {
        // Normalize to forward slashes so ZIP entries are cross-platform
        $pathname       = str_replace( '\\', '/', $file->getPathname() );
        $root_norm      = str_replace( '\\', '/', $root );
        $relative       = ltrim( str_replace( $root_norm, '', $pathname ), '/' );

        // Skip unwanted directories
        foreach ( $skip as $s ) {
            if ( strpos( $relative, '/' . $s . '/' ) !== false
                 || substr( $relative, -( strlen( $s ) + 1 ) ) === '/' . $s ) {
                continue 2;
            }
        }

        if ( $file->isDir() ) {
            $zip->addEmptyDir( $slug . '/' . $relative );
        } else {
            $zip->addFile( $file->getPathname(), $slug . '/' . $relative );
            echo "  + {$relative}\n";
        }
    }
}
