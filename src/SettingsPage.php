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
        echo '</form></div>';
    }

    public function handleConnectionTest(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to manage these settings.', 'openyacht-storage-r2'));
        }

        check_admin_referer('openyacht_r2_test');

        try {
            $storage = new R2Storage(Options::load());
            $probe = 'connection-test/probe-' . wp_generate_password(8, false) . '.txt';
            $storage->write($probe, 'OpenYacht R2 connection test');

            if (! $storage->exists($probe)) {
                throw new \RuntimeException(__('The probe object was written but a follow-up check could not find it.', 'openyacht-storage-r2'));
            }

            $storage->delete($probe);
            $result = ['ok' => true, 'message' => sprintf(
                /* translators: 1: probe object URL. */
                __('Success: wrote and removed a probe object. Its public URL would have been %1$s — open a real object at a URL like that to confirm the public base URL too.', 'openyacht-storage-r2'),
                $storage->url($probe),
            )];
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
