<?php

declare(strict_types=1);

namespace Kampachi\CMS;

use Kampachi_Landings;
use WP_Error;
use WP_Post;

if (! defined('ABSPATH')) {
    exit;
}

final class LandingFaq
{
    private const META_KEY = '_kc_landing_faq';

    private const PAGE_SLUGS = [
        Kampachi_Landings::OFFERS_SLUG,
        Kampachi_Landings::SAKE_PATH,
        Kampachi_Landings::CATERING_PATH,
        'outlets',
        '47in27',
        'careers',
        'about-us',
        'contact-us',
        Press::PAGE_SLUG,
        Awards::PAGE_SLUG,
    ];

    public static function boot(): void
    {
        foreach (['page', Kampachi_Landings::POST_TYPE] as $postType) {
            add_action('add_meta_boxes_' . $postType, [self::class, 'registerBox']);
            add_action('save_post_' . $postType, [self::class, 'saveBox'], 10, 2);
        }
    }

    private static function supports(WP_Post $post): bool
    {
        return in_array($post->post_type, ['page', Kampachi_Landings::POST_TYPE], true)
            && absint($post->post_parent) === 0
            && in_array(Kampachi_Landings::source_slug($post), self::PAGE_SLUGS, true);
    }

    public static function registerBox(WP_Post $post): void
    {
        if (self::supports($post)) {
            add_meta_box('kc-landing-faq', 'FAQ', [self::class, 'renderBox'], $post->post_type, 'normal');
        }
    }

    public static function renderBox(WP_Post $post): void
    {
        wp_nonce_field('kc_landing_faq_' . $post->ID, 'kc_landing_faq_nonce');
        self::renderFields(self::forPost($post->ID));
    }

    public static function saveBox(int $postId, WP_Post $post): void
    {
        $nonce = $_POST['kc_landing_faq_nonce'] ?? null;
        if (
            ! is_string($nonce)
            || ! wp_verify_nonce(wp_unslash($nonce), 'kc_landing_faq_' . $postId)
            || wp_is_post_revision($postId)
            || wp_is_post_autosave($postId)
            || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)
        ) {
            return;
        }

        self::savePost($post);
    }

    /** @return array{visible?: bool, items?: list<array{question: string, answer: string}>} */
    public static function forPost(int $postId): array
    {
        $post = $postId > 0 ? get_post($postId) : null;
        if (! $post instanceof WP_Post || ! self::supports($post)) {
            return [];
        }

        $settings = get_post_meta($postId, self::META_KEY, true);

        return is_array($settings) ? self::sanitize($settings) : [];
    }

    public static function savePost(WP_Post $post): void
    {
        if (! self::supports($post) || ! current_user_can('edit_post', $post->ID)) {
            return;
        }

        $settings = self::submission();
        if ($settings !== null) {
            update_post_meta($post->ID, self::META_KEY, wp_slash($settings));
        }
    }

    /** @return array{visible: bool, items: list<array{question: string, answer: string}>}|null */
    public static function submission(): ?array
    {
        $fields = $_POST['kc_landing_faq'] ?? null;
        if (! is_array($fields) || ($fields['submitted'] ?? '') !== '1') {
            return null;
        }

        return self::sanitize(wp_unslash($fields));
    }

    /** @return array{visible: bool, items: list<array{question: string, answer: string}>} */
    private static function sanitize(array $fields): array
    {
        $items = [];
        foreach (is_array($fields['items'] ?? null) ? $fields['items'] : [] as $row) {
            if (! is_array($row)) {
                continue;
            }

            $question = $row['question'] ?? null;
            $answer = $row['answer'] ?? null;
            $question = is_string($question) ? sanitize_text_field($question) : '';
            $answer = is_string($answer) ? sanitize_textarea_field($answer) : '';

            if ($question !== '' || $answer !== '') {
                $items[] = ['question' => $question, 'answer' => $answer];
            }
        }

        return ['visible' => in_array($fields['visible'] ?? null, [true, '1'], true), 'items' => $items];
    }

    /** @return list<array{question: string, answer: string}> */
    public static function visibleItems(array $settings): array
    {
        if (($settings['visible'] ?? null) !== true) {
            return [];
        }

        return array_values(array_filter(
            self::sanitize($settings)['items'],
            static fn (array $row): bool => $row['question'] !== '' && $row['answer'] !== ''
        ));
    }

    /**
     * @param callable(list<string>): (list<string>|WP_Error) $translate
     * @return array<string, mixed>|WP_Error
     */
    public static function translate(array $settings, callable $translate): array|WP_Error
    {
        if ($settings === []) {
            return [];
        }

        $settings = self::sanitize($settings);
        $texts = [];
        $locations = [];
        foreach ($settings['items'] as $index => $row) {
            foreach ($row as $field => $text) {
                if ($text !== '') {
                    $texts[] = $text;
                    $locations[] = [$index, $field];
                }
            }
        }

        $offset = 0;
        foreach (array_chunk($texts, 20) as $chunk) {
            $translated = $translate($chunk);
            if (is_wp_error($translated)) {
                return $translated;
            }
            if (count($translated) !== count($chunk)) {
                return new WP_Error('kc_faq_translation', 'Translation result is missing an FAQ field.');
            }
            foreach ($translated as $text) {
                [$index, $field] = $locations[$offset++];
                $settings['items'][$index][$field] = $text;
            }
        }

        return self::sanitize($settings);
    }

    public static function savePostTranslation(int $postId, array $settings): void
    {
        $current = self::forPost($postId);
        $settings['visible'] = $current['visible'] ?? $settings['visible'];
        update_post_meta($postId, self::META_KEY, wp_slash($settings));
    }

    public static function renderPanel(
        array $settings,
        string $class = 'kc-panel',
        string $id = 'kc-section-faq'
    ): void {
        echo '<section id="' . esc_attr($id) . '" class="' . esc_attr($class) . '"><h2>'
            . esc_html__('FAQ', 'kampachi-cms') . '</h2>';
        self::renderFields($settings);
        echo '</section>';
    }

    private static function renderFields(array $settings): void
    {
        $script = dirname(__DIR__) . '/assets/landing-faq-admin.js';
        wp_enqueue_script(
            'kampachi-landing-faq-admin',
            plugins_url('../assets/landing-faq-admin.js', __FILE__),
            [],
            (string) filemtime($script),
            true
        );
        $settings = self::sanitize($settings);
        ?>
        <div data-kc-faq-editor data-next-index="<?php echo esc_attr((string) count($settings['items'])); ?>">
            <p><label>
                <input type="checkbox" name="kc_landing_faq[visible]" value="1"
                    <?php checked($settings['visible']); ?>>
                <?php esc_html_e('Show FAQ on this landing page', 'kampachi-cms'); ?>
            </label></p>
            <p class="description">
                <?php esc_html_e('Only entries with both a question and an answer appear on the website.', 'kampachi-cms'); ?>
            </p>
            <div data-kc-faq-items>
                <?php foreach ($settings['items'] as $index => $row) : ?>
                    <?php self::renderRow((string) $index, $row); ?>
                <?php endforeach; ?>
            </div>
            <p><button type="button" class="button" data-kc-faq-add>
                <?php esc_html_e('Add question', 'kampachi-cms'); ?>
            </button></p>
            <template data-kc-faq-template>
                <?php self::renderRow('__index__', ['question' => '', 'answer' => '']); ?>
            </template>
            <input type="hidden" name="kc_landing_faq[submitted]" value="1">
        </div>
        <?php
    }

    /** @param array{question: string, answer: string} $row */
    private static function renderRow(string $index, array $row): void
    {
        $name = 'kc_landing_faq[items][' . $index . ']';
        ?>
        <div data-kc-faq-row>
            <hr>
            <p><label>
                <strong><?php esc_html_e('Question', 'kampachi-cms'); ?></strong>
                <input class="large-text" type="text" name="<?php echo esc_attr($name . '[question]'); ?>"
                    value="<?php echo esc_attr($row['question']); ?>">
            </label></p>
            <p><label>
                <strong><?php esc_html_e('Answer', 'kampachi-cms'); ?></strong>
                <textarea class="large-text" rows="3" name="<?php echo esc_attr($name . '[answer]'); ?>"><?php echo esc_textarea($row['answer']); ?></textarea>
            </label></p>
            <p><button class="button" type="button" data-kc-faq-remove>
                <?php esc_html_e('Remove question', 'kampachi-cms'); ?>
            </button></p>
        </div>
        <?php
    }
}
