<?php

/**
 * Plugin Name: OpenYacht Storage: Cloudflare R2
 * Plugin URI: https://openyacht.org
 * Description: Stores OpenYacht's cached partner media in a Cloudflare R2 bucket instead of the uploads folder. Requires the OpenYacht plugin.
 * Version: 0.1.0
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * Requires Plugins: openyacht
 * Author: OpenYacht
 * Author URI: https://openyacht.org
 * License: AGPL-3.0-only
 * License URI: https://www.gnu.org/licenses/agpl-3.0.html
 * Text Domain: openyacht-storage-r2
 * Update URI: https://github.com/OpenYacht/openyacht-storage-r2
 */

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

define('OPENYACHT_R2_FILE', __FILE__);

// No Composer at runtime — the plugin has no runtime dependencies.
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'OpenYacht\\StorageR2\\')) {
        $relative = substr($class, strlen('OpenYacht\\StorageR2\\'));
        require __DIR__ . '/src/' . str_replace('\\', '/', $relative) . '.php';
    }
});

// The filter only ever fires from the core plugin, so nothing here can
// fatal when OpenYacht is absent — the admin notice below covers that case.
add_filter('openyacht_storage_drivers', static function (array $drivers): array {
    $drivers['r2'] = [
        'label' => __('Cloudflare R2', 'openyacht-storage-r2'),
        'factory' => static fn (): \OpenYacht\Media\Storage => new \OpenYacht\StorageR2\R2Storage(\OpenYacht\StorageR2\Options::load()),
    ];

    return $drivers;
});

// Self-hosted updates run regardless of whether the core plugin is active —
// an update may be exactly what a broken pairing needs.
(new \OpenYacht\StorageR2\Updates())->register();

add_action('plugins_loaded', static function (): void {
    if (! class_exists(\OpenYacht\Plugin::class)) {
        add_action('admin_notices', static function (): void {
            echo '<div class="notice notice-error"><p>';
            echo esc_html__('OpenYacht Storage: Cloudflare R2 does nothing without the OpenYacht plugin — activate it or deactivate this add-on.', 'openyacht-storage-r2');
            echo '</p></div>';
        });

        return;
    }

    if (is_admin()) {
        (new \OpenYacht\StorageR2\SettingsPage())->register();
    }
});

register_activation_hook(__FILE__, static function (): void {
    // Project rule: no plugin option is ever autoloaded.
    add_option(\OpenYacht\StorageR2\Options::OPTION, [], '', false);
    wp_set_option_autoload(\OpenYacht\StorageR2\Options::OPTION, false);
});
