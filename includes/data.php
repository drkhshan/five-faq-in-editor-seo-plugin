<?php
namespace IranSEO\FiveFAQ;

if (!defined('ABSPATH')) { exit; }

function defaults() {
    return [
        'style' => 'standard', 'first' => '1', 'title' => 'پرسش‌های متداول', 'accent' => '',
        'radius' => '12', 'gap' => '12', 'schema' => 'auto', 'provider' => 'local',
        'groq_model' => 'llama-3.3-70b-versatile', 'openai_model' => 'gpt-4o-mini',
        'gemini_model' => 'gemini-2.5-flash', 'ollama_model' => 'qwen2.5:7b',
        'external_model' => '', 'external_url' => '',
    ];
}

function settings() {
    return wp_parse_args((array) get_option('five_faq_settings', []), defaults());
}

function styles() {
    return ['simple' => 'ساده · مینیمال', 'standard' => 'استاندارد · آکاردئونی', 'professional' => 'حرفه‌ای · کارت‌بندی'];
}

function post_types() {
    return array_values(array_filter(['post', 'page', 'product'], 'post_type_exists'));
}

function taxonomies() {
    return array_values(get_taxonomies(['public' => true, 'show_ui' => true], 'names'));
}

function valid_entity($kind, $id) {
    if (!$id) { return false; }
    if ('post' === $kind) {
        $item = get_post($id);
        return $item && in_array($item->post_type, post_types(), true);
    }
    if ('term' === $kind) {
        $item = get_term($id);
        return $item instanceof \WP_Term && in_array($item->taxonomy, taxonomies(), true);
    }
    return false;
}

function editable($kind, $id) {
    return valid_entity($kind, $id) && current_user_can('term' === $kind ? 'edit_term' : 'edit_post', $id);
}

function meta($kind, $id, $key) {
    if (!$id) { return ''; }
    return 'term' === $kind ? get_term_meta($id, $key, true) : get_post_meta($id, $key, true);
}

function set_meta($kind, $id, $key, $value) {
    return 'term' === $kind ? update_term_meta($id, $key, wp_slash($value)) : update_post_meta($id, $key, wp_slash($value));
}

function allowed_html() {
    return [
        'a' => ['href' => true, 'title' => true], 'p' => [], 'br' => [], 'ul' => [], 'ol' => [], 'li' => [],
        'strong' => [], 'b' => [], 'em' => [], 'i' => [], 'blockquote' => [], 'code' => [],
    ];
}

function plain($value) {
    $value = html_entity_decode(wp_strip_all_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim(preg_replace('/[\s\p{Z}\x{200B}-\x{200D}\x{FEFF}]+/u', ' ', $value) ?? '');
}

function question_key($value) {
    $value = plain($value);
    $value = strtr($value, ['ي' => 'ی', 'ى' => 'ی', 'ك' => 'ک']);
    $value = trim(preg_replace('/[\p{P}\p{M}]+/u', '', $value) ?? '');
    return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
}

function clean_rows($rows, $complete = false) {
    if (!is_array($rows)) { return []; }
    $result = [];
    $seen = [];
    foreach ($rows as $row) {
        if (!is_array($row)) { continue; }
        $q = isset($row['question']) && is_string($row['question']) ? sanitize_text_field($row['question']) : '';
        $a = isset($row['answer']) && is_string($row['answer']) ? trim(wp_kses($row['answer'], allowed_html())) : '';
        $key = question_key($q);
        $ready = '' !== $key && '' !== plain($a);
        if ((!$ready && $complete) || ('' === $q && '' === $a)) { continue; }
        $entry = ['question' => $q, 'answer' => $a];
        if ('' !== $key && isset($seen[$key])) {
            $index = $seen[$key];
            if ($ready && '' === plain($result[$index]['answer'])) { $result[$index] = $entry; }
            continue;
        }
        if ('' !== $key) { $seen[$key] = count($result); }
        $result[] = $entry;
    }
    return $result;
}

function entity_config($kind, $id) {
    $stored = (array) meta($kind, $id, '_five_faq_display');
    return wp_parse_args($stored, [
        'placement' => '1' === (string) meta($kind, $id, '_show_faq') ? 'auto' : 'manual',
        'style' => 'inherit', 'first' => 'inherit', 'schema' => 'inherit', 'title' => '',
    ]);
}

function one_of($value, $allowed, $fallback) {
    return is_string($value) && in_array($value, $allowed, true) ? $value : $fallback;
}

function library() {
    $items = get_option('five_faq_library', []);
    return is_array($items) ? $items : [];
}

function string_field($value) {
    return is_string($value) ? trim($value) : '';
}
