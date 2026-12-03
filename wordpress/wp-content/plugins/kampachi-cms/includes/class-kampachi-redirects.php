<?php

declare(strict_types=1);

namespace Kampachi\CMS;

use Kampachi_Landings;
use WP;

if (! defined('ABSPATH')) {
    exit;
}

final class Redirects
{
    private const MENU = 'kampachi-redirects';
    private const OPTION = 'kampachi_redirect_rules';
    private const DEFAULTS = [
        'index.html' => '/',
        'aboutus.html' => '/#about',
        'promotions.html' => '/' . Kampachi_Landings::OFFERS_PATH . '/',
        'promotions' => '/' . Kampachi_Landings::OFFERS_PATH . '/',
        'locations.html' => '/outlets/',
        'locations' => '/outlets/',
        'catering.html' => '/' . Kampachi_Landings::CATERING_PATH . '/',
        'press.html' => '/' . Press::PAGE_SLUG . '/',
        'careers.html' => '/careers/',
        'contactus.html' => '/contact-us/',
        'contactus' => '/contact-us/',
        'privacypolicy.html' => '/privacy-policy/',
    ];

    public static function boot(): void
    {
        add_action('admin_menu', [self::class, 'registerMenu'], 60);
        add_action('admin_post_kc_save_redirect', [self::class, 'save']);
        add_action('admin_post_kc_delete_redirect', [self::class, 'delete']);
        add_action('template_redirect', [self::class, 'redirect'], 8);
    }

    public static function registerMenu(): void
    {
        add_submenu_page(
            'kampachi-master-settings',
            __('Redirects', 'kampachi-cms'),
            __('Redirects', 'kampachi-cms'),
            'manage_options',
            self::MENU,
            [self::class, 'render']
        );
    }

    public static function render(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to manage redirects.', 'kampachi-cms'));
        }

        $rules = self::rules();
        $edit = self::source(self::input($_GET, 'edit'));
        $editing = $edit !== null && isset($rules[$edit]);
        $status = self::input($_GET, 'status');
        $message = match ($status) {
            'saved' => __('Redirect saved.', 'kampachi-cms'),
            'deleted' => __('Redirect removed.', 'kampachi-cms'),
            'invalid' => __('Enter a valid old path and a destination on this website.', 'kampachi-cms'),
            'duplicate' => __('A redirect already exists for that old path. Edit the existing rule.', 'kampachi-cms'),
            'loop' => __('This rule would create a redirect loop. Choose a different destination.', 'kampachi-cms'),
            'failed' => __('The redirect could not be saved. Refresh the list and try again.', 'kampachi-cms'),
            default => '',
        };
        $notice = in_array($status, ['saved', 'deleted'], true) ? 'notice-success' : 'notice-error';
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Kampachi Redirects', 'kampachi-cms'); ?></h1>
            <?php if ($message !== '') : ?>
                <div class="notice <?php echo esc_attr($notice); ?>"><p><?php echo esc_html($message); ?></p></div>
            <?php endif; ?>
            <p><?php esc_html_e('Send an old URL to a new page on this website with a permanent (301) redirect. You can paste a path or a full Kampachi URL.', 'kampachi-cms'); ?></p>
            <h2><?php echo esc_html($editing ? __('Edit redirect', 'kampachi-cms') : __('Add a redirect', 'kampachi-cms')); ?></h2>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="kc_save_redirect">
                <?php wp_nonce_field('kc_save_redirect'); ?>
                <?php if ($editing) : ?>
                    <input type="hidden" name="original" value="<?php echo esc_attr('/' . $edit); ?>">
                <?php endif; ?>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="kc-redirect-source"><?php esc_html_e('Old URL', 'kampachi-cms'); ?></label></th>
                        <td><input class="regular-text" id="kc-redirect-source" name="source" required placeholder="/press.html" value="<?php echo esc_attr($editing ? '/' . $edit : ''); ?>"></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="kc-redirect-target"><?php esc_html_e('Destination URL', 'kampachi-cms'); ?></label></th>
                        <td><input class="regular-text" id="kc-redirect-target" name="target" required placeholder="/press-media/" value="<?php echo esc_attr($editing ? $rules[$edit] : ''); ?>"></td>
                    </tr>
                </table>
                <?php submit_button($editing ? __('Save redirect', 'kampachi-cms') : __('Add redirect', 'kampachi-cms')); ?>
                <?php if ($editing) : ?>
                    <p><a href="<?php echo esc_url(self::adminUrl()); ?>"><?php esc_html_e('Cancel editing', 'kampachi-cms'); ?></a></p>
                <?php endif; ?>
            </form>

            <h2><?php esc_html_e('Current redirects', 'kampachi-cms'); ?></h2>
            <table class="widefat striped">
                <thead><tr>
                    <th scope="col"><?php esc_html_e('Old URL', 'kampachi-cms'); ?></th>
                    <th scope="col"><?php esc_html_e('Destination URL', 'kampachi-cms'); ?></th>
                    <th scope="col"><?php esc_html_e('Actions', 'kampachi-cms'); ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ($rules as $source => $target) : ?>
                    <tr>
                        <td><code><?php echo esc_html('/' . $source); ?></code></td>
                        <td><code><?php echo esc_html($target); ?></code></td>
                        <td>
                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                <a class="button button-small" href="<?php echo esc_url(add_query_arg('edit', rawurlencode('/' . $source), self::adminUrl())); ?>"><?php esc_html_e('Edit', 'kampachi-cms'); ?></a>
                                <input type="hidden" name="action" value="kc_delete_redirect">
                                <input type="hidden" name="source" value="<?php echo esc_attr('/' . $source); ?>">
                                <input type="hidden" name="_wpnonce" value="<?php echo esc_attr(wp_create_nonce('kc_delete_redirect_' . $source)); ?>">
                                <button class="button button-small" type="submit"><?php esc_html_e('Remove', 'kampachi-cms'); ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($rules === []) : ?>
                    <tr><td colspan="3"><?php esc_html_e('No redirects have been added.', 'kampachi-cms'); ?></td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    public static function save(): void
    {
        self::authorize('kc_save_redirect');
        $source = self::source(self::input($_POST, 'source'));
        $target = self::path(self::input($_POST, 'target'));
        $original = self::source(self::input($_POST, 'original'));
        if ($source === null || $target === null) {
            self::finish('invalid');
        }

        $rules = self::rules();
        if (isset($rules[$source]) && $source !== $original) {
            self::finish('duplicate');
        }
        if ($original !== null) {
            unset($rules[$original]);
        }
        $rules[$source] = $target;
        if (self::createsLoop($source, $rules)) {
            self::finish('loop');
        }

        update_option(self::OPTION, $rules);
        self::finish(self::rules() === $rules ? 'saved' : 'failed');
    }

    public static function delete(): void
    {
        $source = self::source(self::input($_POST, 'source'));
        self::authorize('kc_delete_redirect_' . $source);
        if ($source === null) {
            self::finish('invalid');
        }

        $rules = self::rules();
        unset($rules[$source]);
        update_option(self::OPTION, $rules);
        self::finish(isset(self::rules()[$source]) ? 'failed' : 'deleted');
    }

    public static function redirect(): void
    {
        global $wp;

        if (! $wp instanceof WP || is_preview() || ! in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true)) {
            return;
        }

        $target = self::rules()[trim($wp->request, '/')] ?? '';
        if ($target === '') {
            return;
        }

        $query = wp_parse_url(wp_unslash($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_QUERY);
        if (is_string($query) && $query !== '') {
            [$destination, $fragment] = array_pad(explode('#', $target, 2), 2, '');
            [$path, $configured] = array_pad(explode('?', $destination, 2), 2, '');
            $target = $path . '?' . $query . ($configured !== '' ? '&' . $configured : '')
                . ($fragment !== '' ? '#' . $fragment : '');
        }

        if (wp_safe_redirect(home_url($target), 301)) {
            exit;
        }
    }

    private static function authorize(string $action): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to manage redirects.', 'kampachi-cms'), '', ['response' => 403]);
        }
        check_admin_referer($action);
    }

    private static function finish(string $status): never
    {
        wp_safe_redirect(add_query_arg('status', $status, self::adminUrl()));
        exit;
    }

    private static function adminUrl(): string
    {
        return admin_url('admin.php?page=' . self::MENU);
    }

    private static function input(array $input, string $key): string
    {
        return is_string($input[$key] ?? null) ? trim(wp_unslash($input[$key])) : '';
    }

    private static function rules(): array
    {
        $rules = get_option(self::OPTION, self::DEFAULTS);
        return is_array($rules) ? $rules : self::DEFAULTS;
    }

    private static function source(string $value): ?string
    {
        $path = self::path($value);
        return $path === null ? null : trim((string) wp_parse_url($path, PHP_URL_PATH), '/');
    }

    private static function path(string $value): ?string
    {
        if ($value === '' || str_contains($value, '\\') || preg_match('/[\x00-\x20\x7f]/', $value)) {
            return null;
        }
        $parts = wp_parse_url($value);
        if (! is_array($parts) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }
        if (isset($parts['scheme']) || isset($parts['host'])) {
            $home = wp_parse_url(home_url('/'));
            $host = preg_replace('/^www\./i', '', $parts['host'] ?? '');
            $siteHost = preg_replace('/^www\./i', '', $home['host'] ?? '');
            if (! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
                || $host === '' || strcasecmp($host, $siteHost) !== 0
            ) {
                return null;
            }
            $prefix = rtrim($home['path'] ?? '', '/');
            $path = $parts['path'] ?? '/';
            if ($prefix !== '' && $path !== $prefix && ! str_starts_with($path, $prefix . '/')) {
                return null;
            }
            $parts['path'] = substr($path, strlen($prefix));
        }

        $path = '/' . ltrim($parts['path'] ?? '', '/');
        if (preg_match('~(?:^|/)\.{1,2}(?:/|$)~', rawurldecode($path))) {
            return null;
        }

        return $path . (isset($parts['query']) ? '?' . $parts['query'] : '')
            . (isset($parts['fragment']) ? '#' . $parts['fragment'] : '');
    }

    private static function createsLoop(string $source, array $rules): bool
    {
        $visited = [];
        while ($source !== null && isset($rules[$source])) {
            if (isset($visited[$source])) {
                return true;
            }
            $visited[$source] = true;
            $source = self::source($rules[$source]);
        }

        return false;
    }
}
