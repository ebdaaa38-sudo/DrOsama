<?php

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

get_header();
?>
<section class="cms-section">
    <div class="cms-container cms-container-narrow">
        <?php if (have_posts()): ?>
            <div class="cms-stack">
                <?php while (have_posts()): the_post(); ?>
                    <article id="post-<?php the_ID(); ?>" <?php post_class('cms-card cms-card-lg'); ?>>
                        <h1 class="cms-section-title"><?php the_title(); ?></h1>
                        <div class="cms-section-lead">
                            <?php the_content(); ?>
                        </div>
                    </article>
                <?php endwhile; ?>
            </div>
        <?php else: ?>
            <div class="cms-card cms-card-lg">
                <h1 class="cms-section-title"><?php echo esc_html(elgebaly_clinic_tr('لا يوجد محتوى حالياً', 'No content found')); ?></h1>
                <p class="cms-section-lead"><?php echo esc_html(elgebaly_clinic_tr('يمكنك العودة إلى الصفحة الرئيسية للعيادة.', 'Return to the clinic homepage.')); ?></p>
                <p style="margin-top:20px;">
                    <a class="cms-btn cms-btn-primary" href="<?php echo esc_url(elgebaly_clinic_page_url('home')); ?>">
                        <?php echo esc_html(elgebaly_clinic_tr('العودة للرئيسية', 'Back to Home')); ?>
                    </a>
                </p>
            </div>
        <?php endif; ?>
    </div>
</section>
<?php
get_footer();
