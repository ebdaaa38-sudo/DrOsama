<?php

declare(strict_types=1);

/**
 * Presentation override for [clinic_language_switcher].
 */

if (!defined('ABSPATH')) {
    exit;
}

$ctx        = isset($cms_ctx) && is_array($cms_ctx) ? $cms_ctx : [];
$target     = ($ctx['target'] ?? 'en') === 'ar' ? 'ar' : 'en';
$switch_url = (string) ($ctx['switch_url'] ?? elgebaly_clinic_lang_switch_url($target));
$label      = (string) ($ctx['label'] ?? ($target === 'ar' ? 'العربية' : 'English'));
?>
<a class="cms-lang-pill" href="<?php echo esc_url($switch_url); ?>" hreflang="<?php echo esc_attr($target === 'ar' ? 'ar-EG' : 'en'); ?>">
    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
        <circle cx="12" cy="12" r="10"></circle>
        <path d="M2 12h20"></path>
        <path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"></path>
    </svg>
    <span><?php echo esc_html($label); ?></span>
</a>
