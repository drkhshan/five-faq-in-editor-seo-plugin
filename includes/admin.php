<?php
namespace IranSEO\FiveFAQ;

if (!defined('ABSPATH')) { exit; }

const OPTION = 'five_faq_settings';
const SETTINGS_PAGE = 'five-faq';

function admin_menu() {
    add_options_page('Five FAQ', 'تنظیمات Five FAQ', 'manage_options', SETTINGS_PAGE, __NAMESPACE__ . '\\settings_page');
}
add_action('admin_menu', __NAMESPACE__ . '\\admin_menu');

function admin_init() {
    register_setting('five_faq_settings_group', OPTION, ['type' => 'array', 'sanitize_callback' => __NAMESPACE__ . '\\save_settings']);
    foreach (taxonomies() as $taxonomy) {
        add_action($taxonomy . '_add_form_fields', __NAMESPACE__ . '\\term_add');
        add_action($taxonomy . '_edit_form_fields', __NAMESPACE__ . '\\term_edit');
    }
}
add_action('admin_init', __NAMESPACE__ . '\\admin_init');
add_action('add_meta_boxes', __NAMESPACE__ . '\\add_meta_boxes');
add_action('save_post', __NAMESPACE__ . '\\save_post_editor');
add_action('created_term', __NAMESPACE__ . '\\save_term_editor', 10, 3);
add_action('edited_term', __NAMESPACE__ . '\\save_term_editor', 10, 3);
add_action('admin_enqueue_scripts', __NAMESPACE__ . '\\admin_assets');
add_action('wp_ajax_five_faq_copy', __NAMESPACE__ . '\\ajax_copy');
add_action('wp_ajax_five_faq_library', __NAMESPACE__ . '\\ajax_library');
add_filter('plugin_action_links_' . plugin_basename(FILE), static function ($links) {
    array_unshift($links, '<a href="' . esc_url(admin_url('options-general.php?page=' . SETTINGS_PAGE)) . '">تنظیمات</a>');
    return $links;
});

function admin_assets($hook) {
    $screen = get_current_screen();
    if (!$screen) { return; }
    $is_settings = 'settings_page_' . SETTINGS_PAGE === $hook;
    $is_editor = in_array($hook, ['post.php', 'post-new.php'], true) && in_array($screen->post_type, post_types(), true);
    $is_term = in_array($hook, ['edit-tags.php', 'term.php'], true) && in_array($screen->taxonomy, taxonomies(), true);
    if (!$is_settings && !$is_editor && !$is_term) { return; }
    wp_enqueue_style('five-faq-admin', plugins_url('assets/admin.css', FILE), [], VERSION);
    wp_enqueue_style('five-faq-public', plugins_url('assets/public.css', FILE), [], VERSION);
    wp_enqueue_script('five-faq-admin', plugins_url('assets/admin.js', FILE), ['jquery'], VERSION, true);
    wp_localize_script('five-faq-admin', 'fiveFaqAdmin', [
        'ajax' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce('five_faq_ajax'),
    ]);
}

function add_meta_boxes() {
    add_meta_box('five_faq_editor', 'پرسش‌های متداول | Five FAQ', __NAMESPACE__ . '\\post_editor', post_types(), 'normal', 'high');
}

function post_editor($post) { editor('post', $post->ID, (string) $post->ID); }
function term_add($taxonomy) {
    echo '<div class="form-field">';
    editor('term', 0, $taxonomy);
    echo '</div>';
}
function term_edit($term) {
    echo '<tr class="form-field"><th scope="row">پرسش‌های متداول</th><td>';
    editor('term', $term->term_id, $term->taxonomy);
    echo '</td></tr>';
}

function select_options($options, $active) {
    foreach ($options as $value => $label) {
        printf('<option value="%s" %s>%s</option>', esc_attr($value), selected((string) $active, (string) $value, false), esc_html($label));
    }
}

function editor($kind, $id, $scope) {
    $config = entity_config($kind, $id);
    $saved = (int) meta($kind, $id, '_five_faq_modified');
    $provider = settings()['provider'];
    $providers = providers();
    $external = !in_array($provider, ['local', 'ollama'], true);
    $shortcode = $id ? ('term' === $kind ? '[five_faq term_id="' . $id . '"]' : '[five_faq id="' . $id . '"]') : '[five_faq]';
    $rows_json = wp_json_encode(clean_rows(meta($kind, $id, '_faqs')), JSON_UNESCAPED_UNICODE | JSON_HEX_AMP | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT);
    ?>
    <div class="ff-admin" dir="rtl" data-ff-editor data-kind="<?php echo esc_attr($kind); ?>" data-id="<?php echo esc_attr($id); ?>">
        <?php wp_nonce_field('five_faq_save_' . $kind . '_' . $scope, 'five_faq_nonce', false); ?>
        <input type="hidden" name="five_faq_rows" data-ff-payload value="<?php echo esc_attr($rows_json ?: '[]'); ?>">
        <header class="ff-hero"><div><span class="ff-kicker">FIVE FAQ · WORKSPACE</span><h2>مدیریت پرسش‌های متداول</h2><p>پرسش‌ها را اضافه و مرتب کنید؛ تغییرات با ذخیرهٔ همین صفحه اعمال می‌شوند.</p></div><span class="ff-chip" data-ff-count>۰ سؤال آماده</span></header>
        <noscript><p>برای ویرایش ردیف‌ها جاوااسکریپت را فعال کنید.</p></noscript>
        <div class="ff-panel ff-editor-ui" hidden>
            <div class="ff-grid">
                <label class="ff-label">محل نمایش<select name="five_faq_placement"><?php select_options(['manual' => 'فقط با شورت‌کد', 'auto' => 'خودکار در همین صفحه', 'off' => 'عدم نمایش'], $config['placement']); ?></select></label>
                <label class="ff-label">مدل طراحی<select name="five_faq_style"><?php select_options(['inherit' => 'از تنظیمات عمومی'] + styles(), $config['style']); ?></select></label>
                <label class="ff-label">باز بودن سؤال اول<select name="five_faq_first"><?php select_options(['inherit' => 'از تنظیمات عمومی', '1' => 'باز', '0' => 'بسته'], $config['first']); ?></select></label>
                <label class="ff-label">طرحوارهٔ این منبع<select name="five_faq_schema"><?php select_options(['inherit' => 'از تنظیمات عمومی', 'off' => 'خاموش'], $config['schema']); ?></select></label>
                <label class="ff-label">عنوان بخش (اختیاری)<input type="text" name="five_faq_title" value="<?php echo esc_attr($config['title']); ?>" placeholder="پرسش‌های متداول"></label>
                <div class="ff-label">شورت‌کد این منبع<code class="ff-code" dir="ltr"><?php echo esc_html($shortcode); ?></code></div>
            </div>
            <details class="ff-toolbox">
                <summary>هوش مصنوعی · <?php echo esc_html($providers[$provider] ?? $providers['local']); ?></summary>
                <div class="ff-tool-body">
                <?php if ($id) : ?>
                    <p>پیشنهادها از محتوای ذخیره‌شده و سؤال‌های فعلی ساخته می‌شوند. خروجی را پیش از انتشار بازبینی کنید.</p>
                    <?php if ($external || 'ollama' === $provider) : ?><label class="ff-consent"><input type="checkbox" data-ff-consent> اجازه می‌دهم بخش‌هایی از این محتوا و سؤال‌های فعلی به سرویس انتخاب‌شده ارسال شود.</label><?php endif; ?>
                    <div class="ff-inline"><label class="ff-label ff-short">تعداد پیشنهاد<input type="number" min="1" max="20" value="5" data-ff-ai-count></label><button type="button" class="button button-secondary" data-ff-action="generate">ساخت سؤال پیشنهادی</button></div>
                <?php else : ?><p>برای استفاده از تولیدگر، ابتدا دسته یا برچسب را ایجاد کنید و سپس صفحهٔ ویرایش آن را باز کنید.</p><?php endif; ?>
                </div>
            </details>
            <details class="ff-toolbox">
                <summary>کتابخانه، کپی و ورود/خروج داده</summary>
                <div class="ff-tool-body">
                    <div class="ff-inline"><label class="ff-label">الگوی کتابخانه<select data-ff-library><option value="">انتخاب الگو</option><?php foreach (library() as $key => $item) : ?><option value="<?php echo esc_attr($key); ?>"><?php echo esc_html($item['name']); ?></option><?php endforeach; ?></select></label><button type="button" class="button" data-ff-action="library-load">افزودن به فهرست</button></div>
                    <?php if (current_user_can('manage_options')) : ?><div class="ff-inline"><label class="ff-label">نام الگوی تازه<input type="text" data-ff-template-name maxlength="100"></label><button type="button" class="button" data-ff-action="library-save">ذخیرهٔ سؤالات فعلی به‌عنوان الگو</button></div><?php endif; ?>
                    <div class="ff-inline"><label class="ff-label">نوع منبع<select data-ff-copy-kind><option value="post">نوشته، برگه یا محصول</option><option value="term">دسته، برچسب یا رده‌بندی</option></select></label><label class="ff-label ff-short">شناسهٔ منبع<input type="number" min="1" data-ff-copy-id></label><button type="button" class="button" data-ff-action="copy">کپی سؤال‌ها</button></div>
                    <div class="ff-inline"><button type="button" class="button" data-ff-action="import">درون‌ریزی JSON / CSV</button><input type="file" accept=".json,.csv" data-ff-file hidden><button type="button" class="button" data-ff-action="export">دانلود پشتیبان JSON</button></div>
                    <small>ستون‌های CSV: <code dir="ltr">question,answer</code> · درون‌ریزی سؤال‌ها را اضافه می‌کند؛ موارد تکراری اضافه نمی‌شوند.</small>
                </div>
            </details>
            <div class="ff-inline ff-toolbar"><label class="ff-label ff-search">جست‌وجو در سؤال و پاسخ<input type="search" data-ff-search placeholder="عبارت موردنظر…" autocomplete="off"></label><button type="button" class="button button-primary" data-ff-action="add">+ افزودن سؤال جدید</button></div>
            <p data-ff-message class="ff-message" role="status" aria-live="polite" hidden></p>
            <p data-ff-empty class="ff-empty" hidden></p>
            <div data-ff-list class="ff-list"></div>
            <footer class="ff-footnote"><span>برای مرتب‌سازی، دستگیره را بکشید یا از دکمه‌های بالا/پایین استفاده کنید.</span><span><?php echo $saved ? esc_html('آخرین ویرایش: ' . wp_date(get_option('date_format') . ' · ' . get_option('time_format'), $saved)) : 'هنوز تغییری ذخیره نشده است.'; ?></span></footer>
        </div>
    </div>
    <?php
}

function save_post_editor($id) {
    if ((defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || wp_is_post_revision($id) || wp_is_post_autosave($id)) { return; }
    save_editor('post', $id, (string) $id);
}

function save_term_editor($id, $tt_id, $taxonomy) {
    if (in_array($taxonomy, taxonomies(), true)) { save_editor('term', $id, $taxonomy); }
}

function submitted($key) {
    return isset($_POST[$key]) && is_string($_POST[$key]) ? wp_unslash($_POST[$key]) : '';
}

function save_editor($kind, $id, $scope) {
    $nonce = submitted('five_faq_nonce');
    if (!$nonce || !wp_verify_nonce($nonce, 'five_faq_save_' . $kind . '_' . $scope) || !editable($kind, $id)) { return; }
    $payload = submitted('five_faq_rows');
    if (0 !== strpos(ltrim($payload), '[')) { return; }
    $rows = json_decode($payload, true);
    if (!is_array($rows) || json_last_error() !== JSON_ERROR_NONE) { return; }
    $rows = clean_rows($rows);
    $prev = entity_config($kind, $id);
    $config = [
        'placement' => one_of(submitted('five_faq_placement'), ['manual', 'auto', 'off'], $prev['placement']),
        'style' => one_of(submitted('five_faq_style'), array_merge(['inherit'], array_keys(styles())), $prev['style']),
        'first' => one_of(submitted('five_faq_first'), ['inherit', '0', '1'], $prev['first']),
        'schema' => one_of(submitted('five_faq_schema'), ['inherit', 'off'], $prev['schema']),
        'title' => isset($_POST['five_faq_title']) ? sanitize_text_field(submitted('five_faq_title')) : $prev['title'],
    ];
    $last_rows = clean_rows(meta($kind, $id, '_faqs'));
    if ($config === $prev && $rows === $last_rows) { return; }
    set_meta($kind, $id, '_faqs', $rows);
    set_meta($kind, $id, '_five_faq_display', $config);
    set_meta($kind, $id, '_show_faq', 'auto' === $config['placement'] ? '1' : '0');
    set_meta($kind, $id, '_five_faq_modified', time());
}

function admin_fail($message, $status = 400) { wp_send_json_error(['message' => $message], $status); }
function ajax_guard() {
    if (!check_ajax_referer('five_faq_ajax', 'nonce', false)) { admin_fail('نشست ویرایش منقضی شده است. صفحه را تازه کنید.', 403); }
}

function ajax_copy() {
    ajax_guard();
    $kind = submitted('kind');
    $id = absint(submitted('id'));
    if (!editable($kind, $id)) { admin_fail('منبع پیدا نشد یا دسترسی ویرایش آن را ندارید.', 403); }
    wp_send_json_success(['rows' => clean_rows(meta($kind, $id, '_faqs'), true)]);
}

function ajax_library() {
    ajax_guard();
    $action = submitted('mode');
    $items = library();
    if ('load' === $action) {
        $id = absint(submitted('entity'));
        if (!editable(submitted('kind'), $id) && !current_user_can('edit_posts') && !current_user_can('edit_pages') && !current_user_can('edit_products') && !current_user_can('manage_categories')) { admin_fail('دسترسی کافی نیست.', 403); }
        $key = sanitize_key(submitted('key'));
        if (!isset($items[$key])) { admin_fail('الگو پیدا نشد.', 404); }
        wp_send_json_success(['rows' => clean_rows($items[$key]['rows'], true)]);
    }
    if (!current_user_can('manage_options')) { admin_fail('مدیریت الگوها فقط برای مدیر سایت فعال است.', 403); }
    if ('save' === $action) {
        $name = sanitize_text_field(submitted('name'));
        $rows = clean_rows(json_decode(submitted('rows'), true), true);
        if (!$name || !$rows) { admin_fail('نام الگو و حداقل یک پرسش و پاسخ کامل لازم است.'); }
        $key = wp_generate_uuid4();
        $items[$key] = ['name' => $name, 'rows' => $rows];
        update_option('five_faq_library', $items, false);
        wp_send_json_success(['key' => $key, 'name' => $name, 'size' => count($rows)]);
    }
    if ('delete' === $action) {
        unset($items[sanitize_key(submitted('key'))]);
        update_option('five_faq_library', $items, false);
        wp_send_json_success();
    }
    admin_fail('درخواست نامعتبر است.');
}

function save_settings($raw) {
    $old = settings();
    if (!current_user_can('manage_options') || !is_array($raw)) { return $old; }
    $clean = defaults();
    $clean['style'] = one_of($raw['style'] ?? '', array_keys(styles()), $clean['style']);
    $clean['first'] = one_of($raw['first'] ?? '', ['0', '1'], $clean['first']);
    $clean['schema'] = one_of($raw['schema'] ?? '', ['auto', 'off'], $clean['schema']);
    $clean['provider'] = one_of($raw['provider'] ?? '', array_keys(providers()), 'local');
    $clean['title'] = sanitize_text_field($raw['title'] ?? '') ?: $clean['title'];
    $clean['accent'] = sanitize_hex_color(string_field($raw['accent'] ?? '')) ?: '';
    $clean['radius'] = (string) min(30, max(0, (int) string_field($raw['radius'] ?? '12')));
    $clean['gap'] = (string) min(40, max(0, (int) string_field($raw['gap'] ?? '12')));
    foreach (['groq', 'openai', 'gemini', 'ollama', 'external'] as $name) {
        $field = $name . '_model';
        $model = string_field($raw[$field] ?? '');
        if (preg_match('~^[a-zA-Z0-9._:/-]{1,160}$~D', $model)) { $clean[$field] = $model; }
        if ('ollama' === $name) { continue; }
        $key_field = $name . '_key';
        $key = string_field($raw[$key_field] ?? '');
        if (empty($raw[$key_field . '_remove'])) {
            $clean[$key_field] = preg_match('/^[!-~]{1,1024}$/D', $key) ? $key : ($old[$key_field] ?? '');
        }
    }
    $url = string_field($raw['external_url'] ?? '');
    if ($url && !external_endpoint($url)) {
        add_settings_error(OPTION, 'unsafe_url', 'نشانی External API باید HTTPS عمومی و بدون Query، Fragment یا اطلاعات ورود باشد.');
        $clean['external_url'] = $old['external_url'];
    } else {
        $clean['external_url'] = $url;
    }
    return $clean;
}

function field_name($name) { return OPTION . '[' . $name . ']'; }

function settings_page() {
    if (!current_user_can('manage_options')) { return; }
    $opt = settings();
    ?>
    <div class="wrap ff-admin ff-settings" dir="rtl">
        <h1>تنظیمات Five FAQ</h1>
        <?php settings_errors(OPTION); ?>
        <header class="ff-hero"><div><span class="ff-kicker">FIVE FAQ · CONTROL PANEL</span><h2>مرکز تنظیمات پرسش‌های متداول</h2><p>طراحی، داده‌های ساختاریافته و ارائه‌دهندهٔ هوش مصنوعی را از اینجا تنظیم کنید.</p></div><a class="ff-chip" href="https://iranseo.top" target="_blank" rel="noopener noreferrer">مهدی درخشان</a></header>
        <nav class="ff-nav" aria-label="بخش‌های تنظیمات"><a href="#ff-design">نمایش</a><a href="#ff-schema">طرحواره</a><a href="#ff-ai">هوش مصنوعی</a><a href="#ff-library">کتابخانه</a></nav>
        <form action="options.php" method="post" autocomplete="off" data-ff-settings>
            <?php settings_fields('five_faq_settings_group'); ?>
            <section class="ff-panel" id="ff-design"><h2>طراحی نمایش</h2>
                <div class="ff-grid">
                    <label class="ff-label">استایل پیش‌فرض<select name="<?php echo esc_attr(field_name('style')); ?>" data-ff-preview-style><?php select_options(styles(), $opt['style']); ?></select></label>
                    <label class="ff-label">عنوان پیش‌فرض<input type="text" name="<?php echo esc_attr(field_name('title')); ?>" value="<?php echo esc_attr($opt['title']); ?>" data-ff-preview-title></label>
                    <label class="ff-label">سؤال اول در آکاردئون<select name="<?php echo esc_attr(field_name('first')); ?>" data-ff-preview-first><?php select_options(['1' => 'باز', '0' => 'بسته'], $opt['first']); ?></select></label>
                    <label class="ff-label">رنگ تأکیدی (خالی = رنگ متن قالب)<input type="text" dir="ltr" name="<?php echo esc_attr(field_name('accent')); ?>" placeholder="#3858e9" value="<?php echo esc_attr($opt['accent']); ?>" data-ff-preview-accent></label>
                    <label class="ff-label">گردی گوشه‌ها (px)<input type="number" min="0" max="30" name="<?php echo esc_attr(field_name('radius')); ?>" value="<?php echo esc_attr($opt['radius']); ?>" data-ff-preview-radius></label>
                    <label class="ff-label">فاصلهٔ سؤالات (px)<input type="number" min="0" max="40" name="<?php echo esc_attr(field_name('gap')); ?>" value="<?php echo esc_attr($opt['gap']); ?>" data-ff-preview-gap></label>
                </div>
                <div data-ff-preview class="ff-preview" aria-label="پیش‌نمایش طراحی"></div>
            </section>
            <section class="ff-panel" id="ff-schema"><h2>طرحوارهٔ FAQPage</h2><label class="ff-label">خروجی JSON-LD<select name="<?php echo esc_attr(field_name('schema')); ?>"><?php select_options(['auto' => 'فعال با کنترل تداخل', 'off' => 'خاموش در کل سایت'], $opt['schema']); ?></select></label><p>افزونه فقط پرسش‌های نمایش‌داده‌شده را وارد طرحواره می‌کند. اگر FAQPage در گراف قابل‌تشخیص Yoast یا Rank Math وجود داشته باشد، خروجی افزونه متوقف می‌شود. برای طرحواره‌های دستی یا سایر افزونه‌ها، خروجی را در همین بخش یا برای منبع مربوط خاموش کنید. این قابلیت تضمینی برای نمایش نتیجهٔ غنی در گوگل نیست.</p></section>
            <section class="ff-panel" id="ff-ai"><h2>ارائه‌دهندهٔ هوش مصنوعی</h2><p>سرویس فقط با درخواست ویرایشگر فراخوانی می‌شود. کلیدها به مرورگر فرستاده نمی‌شوند و در صورت تنظیم در <code>wp-config.php</code>، همان مقدار اولویت دارد.</p>
                <label class="ff-label">موتور فعال<select name="<?php echo esc_attr(field_name('provider')); ?>" data-ff-provider><?php select_options(providers(), $opt['provider']); ?></select></label>
                <div class="ff-provider" data-ff-provider-panel="local"><h3>تولیدگر داخلی</h3><p>بدون API و بدون اینترنت. متن موجود و عنوان بخش‌ها را به پیشنهادهای اولیه تبدیل می‌کند و اطلاعات جدیدی از بیرون اضافه نمی‌کند.</p></div>
                <?php foreach (['groq', 'openai', 'gemini', 'ollama', 'external'] as $provider) : ?>
                    <div class="ff-provider" data-ff-provider-panel="<?php echo esc_attr($provider); ?>">
                        <h3><?php echo esc_html(providers()[$provider]); ?></h3>
                        <div class="ff-grid">
                            <label class="ff-label">شناسهٔ مدل<input type="text" dir="ltr" name="<?php echo esc_attr(field_name($provider . '_model')); ?>" value="<?php echo esc_attr($opt[$provider . '_model']); ?>"></label>
                            <?php if ('ollama' !== $provider) : $key = $provider . '_key'; ?>
                                <label class="ff-label">کلید API<input type="password" dir="ltr" autocomplete="new-password" name="<?php echo esc_attr(field_name($key)); ?>" placeholder="<?php echo esc_attr(api_key($provider) ? 'تنظیم شده؛ برای حفظ آن خالی بگذارید' : ('external' === $provider ? 'اختیاری، بسته به سرویس' : 'کلید را وارد کنید')); ?>"></label>
                                <?php if (!empty($opt[$key])) : ?><label class="ff-consent"><input type="checkbox" name="<?php echo esc_attr(field_name($key . '_remove')); ?>" value="1"> حذف کلید ذخیره‌شده</label><?php endif; ?>
                            <?php endif; ?>
                            <?php if ('external' === $provider) : ?><label class="ff-label ff-span">نشانی HTTPS سازگار با Chat Completions<input type="url" dir="ltr" placeholder="https://example.com/v1/chat/completions" name="<?php echo esc_attr(field_name('external_url')); ?>" value="<?php echo esc_attr($opt['external_url']); ?>"></label><?php endif; ?>
                        </div>
                        <?php if ('groq' === $provider) : ?><p><a href="https://console.groq.com/keys" target="_blank" rel="noopener noreferrer">مدیریت کلیدهای API در Groq Console</a></p><?php endif; ?>
                        <?php if ('ollama' === $provider) : ?><p>نشانی پیش‌فرض: <code dir="ltr">http://127.0.0.1:11434</code> · برای تغییر سرور، ثابت <code>FIVE_FAQ_OLLAMA_URL</code> را در <code>wp-config.php</code> تعریف کنید. مدل باید از قبل روی سرور Ollama نصب شده باشد.</p><?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </section>
            <?php submit_button('ذخیرهٔ تنظیمات'); ?>
        </form>
        <section class="ff-panel" id="ff-library" data-ff-manage-library><h2>کتابخانهٔ الگوها</h2><p>برای ساخت الگو، از بخش «کتابخانه، کپی و ورود/خروج داده» در ویرایشگر FAQ استفاده کنید. حذف الگو روی سؤال‌هایی که قبلاً کپی شده‌اند اثر ندارد.</p>
            <p data-ff-library-message role="status"></p>
            <ul class="ff-library-list"><?php foreach (library() as $key => $item) : ?><li><span><?php echo esc_html($item['name'] . ' · ' . count($item['rows']) . ' سؤال'); ?></span><button type="button" class="button" data-ff-delete-template="<?php echo esc_attr($key); ?>">حذف الگو</button></li><?php endforeach; ?></ul>
        </section>
    </div>
    <?php
}
