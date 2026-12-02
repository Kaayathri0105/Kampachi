<?php

declare(strict_types=1);

use Kampachi\CMS\LandingFaq;

if (! defined('ABSPATH') || ! class_exists(LandingFaq::class)) {
    return;
}

$settings = $args['settings'] ?? LandingFaq::forPost($args['pageId'] ?? get_queried_object_id());
$items = LandingFaq::visibleItems($settings);

if ($items === []) {
    return;
}
?>
<section class="kc-landing-faq" aria-labelledby="kc-landing-faq-heading">
    <div class="kc-landing-inner">
        <h2 id="kc-landing-faq-heading"><?php esc_html_e('Frequently Asked Questions', 'kampachi-native'); ?></h2>
        <?php foreach ($items as $item) : ?>
            <details>
                <summary><?php echo esc_html($item['question']); ?></summary>
                <p><?php echo esc_html($item['answer']); ?></p>
            </details>
        <?php endforeach; ?>
    </div>
</section>
