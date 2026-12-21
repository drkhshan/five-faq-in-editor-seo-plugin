<?php
/**
 * Plugin Name: Five FAQ in Editor
 * Plugin URI: https://iranseo.top
 * Description: مدیریت پرسش‌های متداول، نمایش و طرحوارهٔ اختیاری برای محتوا و آرشیو؛ همراه با تولید پیشنهادی با هوش مصنوعی.
 * Version: 2.0.1
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: Mehdi Derakhshan (مهدی درخشان)
 * Author URI: https://iranseo.top
 * License: GPL-2.0-or-later
 * Text Domain: five-faq-in-editor
 */

namespace IranSEO\FiveFAQ;

if (!defined('ABSPATH')) { exit; }

const VERSION = '2.0.1';
const FILE = __FILE__;

register_activation_hook(FILE, static function () {
    add_option('five_faq_settings', [], '', false);
});

require_once __DIR__ . '/includes/data.php';
require_once __DIR__ . '/includes/display.php';
if (is_admin()) {
    require_once __DIR__ . '/includes/admin.php';
    require_once __DIR__ . '/includes/ai.php';
}
