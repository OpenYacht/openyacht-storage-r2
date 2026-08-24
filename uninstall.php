<?php

declare(strict_types=1);

if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Bucket contents are left alone — they may be the live media store for a
// site that is merely swapping plugins. Only the connection settings go.
delete_option('openyacht_r2_settings');
