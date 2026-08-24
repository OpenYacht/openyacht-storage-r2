<?php

declare(strict_types=1);

namespace OpenYacht\StorageR2;

/**
 * Connection settings under the OpenYacht menu — same declarative
 * field-schema pattern as core's Settings: one array drives registration,
 * rendering, defaults, and sanitisation. Native WP admin styling.
 */
final class SettingsPage
{
    private const PAGE = 'openyacht-r2';

    public function register(): void
    {
        // Priority 30: after core's menu (20) so ours lands below Settings.
        add_action('admin_menu', [$this, 'addPage'], 30);
        add_action('admin_init', [$this, 'registerSettings']);
        add_action('admin_post_openyacht_r2_test', [$this, 'handleConnectionTest']);
        add_action('admin_post_openyacht_r2_migrate', [$this, 'handleMigrate']);
    }

    /**
     * @return array<string, array{label: string, type: 'text'|'password', default: string, description?: string}>
     */
    public function fields(): array
    {
        return [
            'account_id' => [
                'label' => __('Account ID', 'openyacht-storage-r2'),
                'type' => 'text',
                'default' => '',
                'description' => __('The 32-character Cloudflare account ID from the R2 dashboard — it forms the API endpoint <account>.r2.cloudflarestorage.com.', 'openyacht-storage-r2'),
            ],
            'bucket' => [
                'label' => __('Bucket', 'openyacht-storage-r2'),
                'type' => 'text',
                'default' => '',
            ],
            'access_key_id' => [
                'label' => __('Access key ID', 'openyacht-storage-r2'),
                'type' => 'text',
                'default' => '',
                'description' => __('From an R2 API token scoped to Object Read & Write on this one bucket — not an account-wide token.', 'openyacht-storage-r2'),
            ],
            'secret_access_key' => [
                'label' => __('Secret access key', 'openyacht-storage-r2'),
                'type' => 'password',
                'default' => '',
                'description' => __('Stored in the WordPress options table; anyone with database access can read it, which is one more reason to scope the token to this bucket.', 'openyacht-storage-r2'),
            ],
            'public_base_url' => [
                'label' => __('Public base URL', 'openyacht-storage-r2'),
                'type' => 'text',
                'default' => '',
                'description' => __('Where visitors load the images from: the bucket\'s public development URL (https://pub-….r2.dev) or a custom domain connected to the bucket. R2 does not serve public traffic from the API endpoint.', 'openyacht-storage-r2'),
            ],
            'prefix' => [
                'label' => __('Key prefix', 'openyacht-storage-r2'),
                'type' => 'text',
                'default' => 'openyacht',
                'description' => __('Optional folder inside the bucket. Leave the default unless the bucket is shared with other content.', 'openyacht-storage-r2'),
            ],
        ];
    }

    public function addPage(): void
    {
        add_submenu_page(
            'openyacht-partners',
            __('R2 Storage', 'openyacht-storage-r2'),
            __('R2 Storage', 'openyacht-storage-r2'),
            'manage_options',
            self::PAGE,
            [$this, 'renderPage'],
        );
    }

    public function registerSettings(): void
    {
        // The Settings API saves via update_option, which would create a
        // missing option with default autoload — make sure it exists with
        // autoload off first (no-op when activation already created it).
        add_option(Options::OPTION, [], '', false);

        register_setting(self::PAGE, Options::OPTION, [
            'type' => 'array',
            'sanitize_callback' => [$this, 'sanitize'],
        ]);

        add_settings_section(self::PAGE . '_connection', __('Cloudflare R2 connection', 'openyacht-storage-r2'), '__return_null', self::PAGE);

        foreach ($this->fields() as $key => $field) {
            add_settings_field(
                $key,
                $field['label'],
                function () use ($key, $field): void {
                    $this->renderField($key, $field);
                },
                self::PAGE,
                self::PAGE . '_connection',
                ['label_for' => Options::OPTION . '_' . $key],
            );
        }
    }

    /**
     * @param mixed $input
     * @return array<string, string>
     */
    public function sanitize($input): array
    {
        $input = is_array($input) ? $input : [];
        $clean = [];

        foreach ($this->fields() as $key => $field) {
            $clean[$key] = isset($input[$key]) && is_scalar($input[$key])
                ? sanitize_text_field((string) $input[$key])
                : $field['default'];
        }

        // The S3 API endpoint only answers signed requests — saved as the
        // public base URL it renders every image broken. Refuse it.
        if ($clean['public_base_url'] !== '' && Options::isApiEndpoint($clean['public_base_url'])) {
            $stored = get_option(Options::OPTION, []);
            $clean['public_base_url'] = is_array($stored) && isset($stored['public_base_url']) && is_scalar($stored['public_base_url'])
                ? (string) $stored['public_base_url']
                : '';
            add_settings_error(
                'openyacht_r2',
                'api-endpoint-as-public-url',
                __('The public base URL was not saved: r2.cloudflarestorage.com is the private API endpoint and cannot serve images to visitors. Enable the bucket\'s public development URL (https://pub-….r2.dev) or connect a custom domain, and enter that instead.', 'openyacht-storage-r2'),
            );
        }

        return $clean;
    }

    /**
     * @param array{label: string, type: 'text'|'password', default: string, description?: string} $field
     */
    private function renderField(string $key, array $field): void
    {
        $stored = get_option(Options::OPTION, []);
        $stored = is_array($stored) ? $stored : [];
        $value = isset($stored[$key]) && is_scalar($stored[$key]) ? (string) $stored[$key] : $field['default'];

        printf(
            '<input type="%s" class="regular-text" id="%s" name="%s" value="%s" autocomplete="off">',
            esc_attr($field['type']),
            esc_attr(Options::OPTION . '_' . $key),
            esc_attr(Options::OPTION . '[' . $key . ']'),
            esc_attr($value),
        );

        if (isset($field['description'])) {
            printf('<p class="description">%s</p>', wp_kses($field['description'], ['code' => []]));
        }
    }

    public function renderPage(): void
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        echo '<div class="wrap"><h1>' . esc_html__('OpenYacht — R2 Storage', 'openyacht-storage-r2') . '</h1>';

        // Pages outside the Settings parent menu don't get options.php's
        // automatic "Settings saved." — surface it ourselves.
        if (! empty($_GET['settings-updated'])) {
            add_settings_error('openyacht_r2', 'saved', __('Settings saved.', 'openyacht-storage-r2'), 'success');
        }

        settings_errors('openyacht_r2');

        $result = get_transient($this->testTransient());

        if (is_array($result)) {
            delete_transient($this->testTransient());
            printf(
                '<div class="notice %s inline"><p>%s</p></div>',
                $result['ok'] ? 'notice-success' : 'notice-error',
                esc_html((string) $result['message']),
            );
        }

        echo '<form action="options.php" method="post">';
        settings_fields(self::PAGE);
        do_settings_sections(self::PAGE);
        submit_button();
        echo '</form>';

        echo '<hr style="margin:2em 0;">';
        echo '<h2>' . esc_html__('Connection test', 'openyacht-storage-r2') . '</h2>';
        echo '<p class="description" style="max-width:640px;">' . esc_html__('Writes, checks, and deletes a small probe object using the saved settings, so a typo surfaces here instead of during the next media sync. Save the settings first.', 'openyacht-storage-r2') . '</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="openyacht_r2_test">';
        wp_nonce_field('openyacht_r2_test');
        submit_button(__('Test connection', 'openyacht-storage-r2'), 'secondary', '', false);
        echo '</form>';
        $this->renderMigration();
        echo '</div>';
    }

    private function renderMigration(): void
    {
        echo '<hr style="margin:2em 0;">';
        echo '<h2>' . esc_html__('Move existing images', 'openyacht-storage-r2') . '</h2>';
        echo '<p class="description" style="max-width:640px;">' . esc_html__('Copies every cached image between the uploads folder and the bucket. Nothing in the database changes and nothing is deleted from the source — image URLs always follow the Media storage setting in OpenYacht → Settings. Already-copied files are skipped, so an interrupted run can simply be run again. For very large libraries prefer "wp openyacht media migrate" on the command line.', 'openyacht-storage-r2') . '</p>';

        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:flex;gap:16px;align-items:center;flex-wrap:wrap;margin-top:8px;">';
        echo '<input type="hidden" name="action" value="openyacht_r2_migrate">';
        wp_nonce_field('openyacht_r2_migrate');
        submit_button(__('Copy local images to R2', 'openyacht-storage-r2'), 'secondary', 'direction_to_r2', false);
        submit_button(__('Copy R2 images to local', 'openyacht-storage-r2'), 'secondary', 'direction_to_local', false);
        echo '<label><input type="checkbox" name="switch" value="1" checked> ' . esc_html__('serve from the destination once the copy is clean', 'openyacht-storage-r2') . '</label>';
        echo '</form>';
    }

    public function handleMigrate(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to manage these settings.', 'openyacht-storage-r2'));
        }

        check_admin_referer('openyacht_r2_migrate');

        if (! class_exists(\OpenYacht\Media\Migrator::class)) {
            $this->finishMigrate(['ok' => false, 'message' => __('The installed OpenYacht plugin is too old to migrate media from here — update it, or use "wp openyacht media migrate".', 'openyacht-storage-r2')]);
        }

        $toLocal = isset($_POST['direction_to_local']);
        [$fromName, $toName] = $toLocal ? ['r2', 'local'] : ['local', 'r2'];

        try {
            if (function_exists('set_time_limit')) {
                @set_time_limit(0);
            }

            $migrator = new \OpenYacht\Media\Migrator(\OpenYacht\Services::copies(), \OpenYacht\Services::copyMedia());
            $result = $migrator->migrate(
                \OpenYacht\Media\StorageFactory::makeFor($fromName),
                \OpenYacht\Media\StorageFactory::makeFor($toName),
            );

            $clean = $result['failures'] === [];
            $switched = false;

            if ($clean && ! empty($_POST['switch'])) {
                $settings = get_option(\OpenYacht\Admin\Settings::OPTION, []);
                $settings = is_array($settings) ? $settings : [];

                if (($settings['storage_driver'] ?? 'local') !== $toName) {
                    $settings['storage_driver'] = $toName;
                    update_option(\OpenYacht\Admin\Settings::OPTION, $settings, false);
                    $switched = true;
                }
            }

            $message = sprintf(
                /* translators: 1: copied count, 2: source driver, 3: target driver, 4: skipped count, 5: failed count. */
                __('Copied %1$d file(s) %2$s → %3$s; %4$d already present; %5$d failed.', 'openyacht-storage-r2'),
                $result['copied'],
                $fromName,
                $toName,
                $result['skipped'],
                count($result['failures']),
            );

            if ($switched) {
                $message .= ' ' . sprintf(
                    /* translators: %s: target driver name. */
                    __('Media storage now serves from %s.', 'openyacht-storage-r2'),
                    $toName,
                );
            }

            if ($clean && $result['copied'] + $result['skipped'] > 0) {
                $message .= ' ' . sprintf(
                    /* translators: 1: source driver name, 2: cleanup CLI command. */
                    __('The originals still exist in %1$s — this screen never deletes anything. Once everything renders correctly, remove them with: %2$s', 'openyacht-storage-r2'),
                    $fromName,
                    "wp openyacht media migrate --from={$fromName} --to={$toName} --delete-source",
                );
            } elseif (! $clean) {
                $firstFailure = array_key_first($result['failures']);
                $message .= ' ' . sprintf(
                    /* translators: 1: failing file path, 2: its error message. */
                    __('Nothing was switched — run again to retry the failures (first: %1$s — %2$s).', 'openyacht-storage-r2'),
                    (string) $firstFailure,
                    $result['failures'][$firstFailure],
                );
            }

            $this->finishMigrate(['ok' => $clean, 'message' => $message]);
        } catch (\Throwable $exception) {
            $this->finishMigrate(['ok' => false, 'message' => $exception->getMessage()]);
        }
    }

    /**
     * @param array{ok: bool, message: string} $result
     */
    private function finishMigrate(array $result): void
    {
        set_transient($this->testTransient(), $result, 300);
        wp_safe_redirect(add_query_arg(['page' => self::PAGE], admin_url('admin.php')));
        exit;
    }

    public function handleConnectionTest(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to manage these settings.', 'openyacht-storage-r2'));
        }

        check_admin_referer('openyacht_r2_test');

        try {
            $storage = new R2Storage(Options::load());
            $probeBody = 'OpenYacht R2 connection test';
            $probe = 'connection-test/probe-' . wp_generate_password(8, false) . '.txt';
            $storage->write($probe, $probeBody);

            if (! $storage->exists($probe)) {
                throw new \RuntimeException(__('The probe object was written but a follow-up check could not find it.', 'openyacht-storage-r2'));
            }

            // The API credentials working says nothing about visitors being
            // able to load images — fetch the probe through the public base
            // URL, unauthenticated, exactly as a browser would.
            $publicUrl = $storage->url($probe);
            $response = wp_remote_get($publicUrl, ['timeout' => 15]);
            $publicOk = ! is_wp_error($response)
                && wp_remote_retrieve_response_code($response) === 200
                && wp_remote_retrieve_body($response) === $probeBody;

            $storage->delete($probe);

            if (! $publicOk) {
                throw new \RuntimeException(sprintf(
                    /* translators: 1: probe object public URL. */
                    __('The bucket connection works, but the public base URL does not serve the probe object (%1$s). Check that the bucket\'s public development URL is enabled (or the custom domain is connected) and that the URL is entered exactly — images will render broken until it resolves.', 'openyacht-storage-r2'),
                    $publicUrl,
                ));
            }

            $result = ['ok' => true, 'message' => __('Success: wrote a probe object, fetched it through the public base URL like a visitor would, and removed it. The connection is fully working.', 'openyacht-storage-r2')];
        } catch (\Throwable $exception) {
            $result = ['ok' => false, 'message' => $exception->getMessage()];
        }

        set_transient($this->testTransient(), $result, 300);
        wp_safe_redirect(add_query_arg(['page' => self::PAGE], admin_url('admin.php')));
        exit;
    }

    private function testTransient(): string
    {
        return 'openyacht_r2_test_' . get_current_user_id();
    }
}
