<?php

declare(strict_types=1);

namespace Kampachi\CMS;

use Kampachi_Master_Settings;
use WP_HTML_Tag_Processor;
use WP_Post;
use WP_Query;

if (! defined('ABSPATH')) {
    exit;
}

final class PostLanguageList
{
    private const FILTER = 'kc_list_language';
    private const COLUMN = 'kc_post_languages';
    private const SOURCE_META = '_kc_translation_of';
    private const LANGUAGE_META = '_kc_language';

    /** @var array<int, array<string, string>> */
    private static array $editLinks = [];

    /** @param string[] $postTypes */
    public static function boot(array $postTypes): void
    {
        if (! is_admin()) {
            return;
        }

        foreach ($postTypes as $postType) {
            add_filter("manage_edit-{$postType}_columns", [self::class, 'columns']);
            add_action("manage_{$postType}_posts_custom_column", [self::class, 'renderColumn'], 10, 2);
            add_filter("views_edit-{$postType}", [self::class, 'statusViews']);
        }

        add_action('load-edit.php', static function () use ($postTypes): void {
            if (in_array(get_current_screen()?->post_type, $postTypes, true)) {
                add_action('pre_get_posts', [self::class, 'filterPosts']);
                add_action('restrict_manage_posts', [self::class, 'renderFilter'], 10, 2);
            }
        });
    }

    private static function selectedLanguage(): string
    {
        $value = $_GET[self::FILTER] ?? '';
        $language = is_string($value) ? sanitize_key(wp_unslash($value)) : '';

        return $language === 'all' || isset(Kampachi_Master_Settings::languages()[$language]) ? $language : 'en';
    }

    public static function filterPosts(WP_Query $query): void
    {
        if (! $query->is_main_query()) {
            return;
        }

        $language = self::selectedLanguage();
        if ($language === 'all') {
            return;
        }

        $languageClause = ['key' => self::LANGUAGE_META, 'value' => $language];
        if ($language === 'en') {
            $languageClause = [
                'relation' => 'AND',
                [
                    'relation' => 'OR',
                    ['key' => self::SOURCE_META, 'compare' => 'NOT EXISTS'],
                    ['key' => self::SOURCE_META, 'value' => ['', '0'], 'compare' => 'IN'],
                ],
                [
                    'relation' => 'OR',
                    ['key' => self::LANGUAGE_META, 'compare' => 'NOT EXISTS'],
                    ['key' => self::LANGUAGE_META, 'value' => ['', 'en'], 'compare' => 'IN'],
                ],
            ];
        }

        $existing = $query->get('meta_query');
        $query->set(
            'meta_query',
            is_array($existing) && $existing !== [] ? ['relation' => 'AND', $existing, $languageClause] : [$languageClause]
        );
    }

    public static function statusViews(array $views): array
    {
        $language = self::selectedLanguage();
        foreach ($views as $key => $view) {
            $link = new WP_HTML_Tag_Processor($view);
            if ($link->next_tag('a') && is_string($url = $link->get_attribute('href'))) {
                $link->set_attribute('href', add_query_arg(self::FILTER, $language, $url));
                $views[$key] = $link->get_updated_html();
            }
            if ($language !== 'all') {
                // WordPress status counts cover all languages. Pagination already uses the filtered query.
                $views[$key] = preg_replace('~\s*<span class="count">[^<]*</span>~', '', $views[$key]);
            }
        }

        return $views;
    }

    public static function renderFilter(string $postType, string $position): void
    {
        if ($position !== 'top') {
            return;
        }

        $current = self::selectedLanguage();
        $options = Kampachi_Master_Settings::languages() + ['all' => __('All languages', 'kampachi-cms')];
        echo '<label class="screen-reader-text" for="' . esc_attr(self::FILTER) . '">';
        echo esc_html__('Filter by language', 'kampachi-cms') . '</label>';
        echo '<select name="' . esc_attr(self::FILTER) . '" id="' . esc_attr(self::FILTER) . '">';
        foreach ($options as $code => $label) {
            echo '<option value="' . esc_attr($code) . '"' . selected($current, $code, false) . '>';
            echo esc_html($label) . '</option>';
        }
        echo '</select>';
    }

    public static function columns(array $columns): array
    {
        $columns[self::COLUMN] = __('Languages', 'kampachi-cms');

        return $columns;
    }

    public static function renderColumn(string $column, int $postId): void
    {
        if ($column !== self::COLUMN) {
            return;
        }

        $post = get_post($postId);
        if (! $post instanceof WP_Post) {
            return;
        }

        $languages = Kampachi_Master_Settings::languages();
        $sourceId = absint(get_post_meta($postId, self::SOURCE_META, true));
        $language = (string) get_post_meta($postId, self::LANGUAGE_META, true);
        if ($language === '' && $sourceId === 0) {
            $language = 'en';
        }

        $label = $languages[$language] ?? ($language ?: __('Translation', 'kampachi-cms'));
        echo '<strong>' . esc_html($label) . '</strong>';

        if ($sourceId > 0) {
            $url = get_edit_post_link($sourceId, 'raw');
            if ($url) {
                echo '<br><a href="' . esc_url($url) . '">' . esc_html__('Edit English', 'kampachi-cms') . '</a>';
            }
        } elseif ($language === 'en' && count($languages) > 1) {
            self::loadEditLinks($post);
            foreach (array_intersect_key($languages, self::$editLinks[$postId]) as $code => $name) {
                echo '<br><a href="' . esc_url(self::$editLinks[$postId][$code]) . '">' . esc_html($name) . '</a>';
            }
        }
    }

    private static function loadEditLinks(WP_Post $post): void
    {
        if (isset(self::$editLinks[$post->ID])) {
            return;
        }

        $sources = [$post->ID];
        foreach ($GLOBALS['wp_query']->posts ?? [] as $row) {
            if ($row instanceof WP_Post && $row->post_type === $post->post_type
                && ! get_post_meta($row->ID, self::SOURCE_META, true)) {
                $sources[] = $row->ID;
            }
        }
        $sources = array_unique($sources);
        foreach ($sources as $id) {
            self::$editLinks[$id] = [];
        }

        $translations = get_posts([
            'post_type' => $post->post_type,
            'post_status' => ['publish', 'draft', 'pending', 'private', 'future'],
            'numberposts' => -1,
            'update_post_term_cache' => false,
            'meta_query' => [
                ['key' => self::SOURCE_META, 'value' => $sources, 'compare' => 'IN'],
            ],
        ]);

        foreach ($translations as $translation) {
            $id = absint(get_post_meta($translation->ID, self::SOURCE_META, true));
            $code = (string) get_post_meta($translation->ID, self::LANGUAGE_META, true);
            $url = get_edit_post_link($translation->ID, 'raw');
            if ($url && $code !== 'en' && isset(self::$editLinks[$id]) && ! isset(self::$editLinks[$id][$code])) {
                self::$editLinks[$id][$code] = $url;
            }
        }
    }
}
