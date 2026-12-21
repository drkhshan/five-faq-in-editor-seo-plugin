<?php
namespace IranSEO\FiveFAQ;

if (!defined('ABSPATH')) { exit; }

function enqueue_public() {
    wp_enqueue_style('five-faq-public', plugins_url('assets/public.css', FILE), [], VERSION);
}
add_action('wp_enqueue_scripts', __NAMESPACE__ . '\\enqueue_public');

final class Display {
    private static $rendered = [];
    private static $questions = [];
    private static $other_schema = false;

    public static function register() {
        add_shortcode('five_faq', [self::class, 'shortcode']);
        add_filter('render_block_core/html', [self::class, 'standalone_shortcode']);
        add_filter('widget_custom_html_content', [self::class, 'standalone_shortcode']);
        add_filter('the_content', [self::class, 'post_content'], 25);
        add_action('woocommerce_after_single_product_summary', [self::class, 'product'], 24);
        add_filter('get_the_archive_description', [self::class, 'archive'], 30);
        add_action('woocommerce_archive_description', [self::class, 'product_archive'], 30);
        add_filter('wpseo_schema_graph', [self::class, 'observe_graph'], PHP_INT_MAX);
        add_filter('rank_math/json_ld', [self::class, 'observe_graph'], PHP_INT_MAX);
        add_action('wp_footer', [self::class, 'schema'], PHP_INT_MAX);
    }

    private static function public_request() {
        return !is_admin() && !is_feed() && !(defined('REST_REQUEST') && REST_REQUEST);
    }

    private static function term_context() {
        return is_category() || is_tag() || is_tax();
    }

    public static function shortcode($attributes) {
        if (!self::public_request()) { return ''; }
        $attributes = shortcode_atts(['id' => '', 'term_id' => ''], $attributes, 'five_faq');
        if ('' !== $attributes['term_id']) { return self::render('term', absint($attributes['term_id']), true); }
        if ('' !== $attributes['id']) { return self::render('post', absint($attributes['id']), true); }
        if (self::term_context() && !in_the_loop()) { return self::render('term', get_queried_object_id(), true); }
        return self::render('post', get_the_ID() ?: (is_singular() ? get_queried_object_id() : 0), true);
    }

    public static function standalone_shortcode($html) {
        // Enable this shortcode when it is the entire HTML block/widget; never run arbitrary shortcodes in raw HTML.
        $candidate = trim($html);
        if (1 !== preg_match('/\A' . get_shortcode_regex(['five_faq']) . '\z/s', $candidate, $match) || !empty($match[5])) { return $html; }
        return do_shortcode($candidate);
    }

    public static function post_content($content) {
        if (!self::public_request() || !is_singular(post_types()) || !is_main_query() || !in_the_loop()) { return $content; }
        $id = get_the_ID();
        if ((int) $id !== get_queried_object_id() || has_shortcode($content, 'five_faq')) { return $content; }
        return $content . self::render('post', $id);
    }

    public static function product() {
        if (self::public_request() && is_singular('product')) { echo self::render('post', get_queried_object_id()); }
    }

    public static function archive($description) {
        if (!self::public_request() || !self::term_context() || !is_main_query() || !did_action('wp_head') || doing_action('wp_head')) { return $description; }
        return $description . self::render('term', get_queried_object_id());
    }

    public static function product_archive() {
        if (self::public_request() && is_tax()) { echo self::render('term', get_queried_object_id()); }
    }

    private static function can_show($kind, $id, $explicit) {
        if (!valid_entity($kind, $id)) { return false; }
        if ('post' === $kind) {
            if (post_password_required($id)) { return false; }
            if (!is_post_publicly_viewable($id) && !(is_preview() && (int) $id === get_queried_object_id() && current_user_can('edit_post', $id))) {
                return false;
            }
        }
        $placement = entity_config($kind, $id)['placement'];
        return 'off' !== $placement && ($explicit || 'auto' === $placement);
    }

    private static function render($kind, $id, $explicit = false) {
        if (!self::can_show($kind, $id, $explicit)) { return ''; }
        $key = $kind . ':' . $id;
        if ((!$explicit && isset(self::$rendered[$key])) || ('auto' === (self::$rendered[$key] ?? '') && $explicit)) { return ''; }
        $rows = clean_rows(meta($kind, $id, '_faqs'), true);
        if (!$rows) { return ''; }
        self::$rendered[$key] = $explicit ? 'shortcode' : 'auto';
        $settings = settings();
        $config = entity_config($kind, $id);
        $style = one_of($config['style'], array_keys(styles()), one_of($settings['style'], array_keys(styles()), 'standard'));
        $first = '1' === one_of($config['first'], ['0', '1'], $settings['first']);
        $title = (string) ($config['title'] ?: $settings['title']);
        $accent = sanitize_hex_color($settings['accent']);
        $variables = '--ff-faq-radius:' . max(0, min(30, (int) $settings['radius'])) . 'px;--ff-faq-gap:' . max(0, min(40, (int) $settings['gap'])) . 'px';
        if ($accent) { $variables .= ';--ff-faq-accent:' . $accent; }
        $title_id = wp_unique_id('ff-faq-title-');
        ob_start();
        ?>
        <section class="ff-faq ff-faq--<?php echo esc_attr($style); ?>" style="<?php echo esc_attr($variables); ?>" aria-labelledby="<?php echo esc_attr($title_id); ?>">
            <h2 class="ff-faq__title" id="<?php echo esc_attr($title_id); ?>"><?php echo esc_html($title); ?></h2>
            <div class="ff-faq__items">
                <?php foreach ($rows as $index => $row) :
                    $answer = wp_kses(wpautop($row['answer']), allowed_html());
                    if ('auto' === $settings['schema'] && 'off' !== $config['schema'] && !is_preview() && ('post' !== $kind || '' === get_post($id)->post_password)) {
                        $q_key = question_key($row['question']);
                        if (!isset(self::$questions[$q_key])) {
                            self::$questions[$q_key] = [
                                '@type' => 'Question', 'name' => $row['question'],
                                'acceptedAnswer' => ['@type' => 'Answer', 'text' => $answer],
                            ];
                        }
                    }
                    if ('simple' === $style) : ?>
                        <div class="ff-faq__item"><h3 class="ff-faq__question"><?php echo esc_html($row['question']); ?></h3><div class="ff-faq__answer"><?php echo $answer; ?></div></div>
                    <?php else : ?>
                        <details class="ff-faq__item"<?php echo $first && 0 === $index ? ' open' : ''; ?>>
                            <summary class="ff-faq__question"><span><?php echo esc_html($row['question']); ?></span><span class="ff-faq__toggle" aria-hidden="true"></span></summary>
                            <div class="ff-faq__answer"><?php echo $answer; ?></div>
                        </details>
                    <?php endif;
                endforeach; ?>
            </div>
        </section>
        <?php
        return ob_get_clean();
    }

    private static function has_faq_type($graph) {
        if (is_object($graph)) { $graph = get_object_vars($graph); }
        if (!is_array($graph)) { return false; }
        foreach ((array) ($graph['@type'] ?? []) as $type) {
            if (in_array($type, ['FAQPage', 'https://schema.org/FAQPage', 'http://schema.org/FAQPage'], true)) { return true; }
        }
        foreach ($graph as $node) {
            if ((is_array($node) || is_object($node)) && self::has_faq_type($node)) { return true; }
        }
        return false;
    }

    public static function observe_graph($graph) {
        self::$other_schema = self::$other_schema || self::has_faq_type($graph);
        return $graph;
    }

    public static function schema() {
        if (!self::public_request() || is_404() || !self::$questions || self::$other_schema || !apply_filters('five_faq_output_schema', true)) { return; }
        $json = wp_json_encode([
            '@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_values(self::$questions),
        ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        if ($json) { echo "\n" . '<script type="application/ld+json" id="five-faq-schema">' . $json . '</script>' . "\n"; }
    }
}

Display::register();
