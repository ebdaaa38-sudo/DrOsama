<?php

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

get_header();
?>
<?php while (have_posts()): the_post(); ?>
    <?php
    $raw_content = (string) get_post_field('post_content', get_the_ID());
    $has_clinic_shortcode = str_contains($raw_content, '[clinic_');
    ?>
    <?php if ($has_clinic_shortcode): ?>
        <?php the_content(); ?>
    <?php else: ?>
        <section class="cms-section">
            <div class="cms-container cms-container-narrow">
                <article id="post-<?php the_ID(); ?>" <?php post_class('cms-card cms-card-lg'); ?>>
                    <h1 class="cms-section-title"><?php the_title(); ?></h1>
                    <div class="cms-section-lead">
                        <?php the_content(); ?>
                    </div>
                </article>
            </div>
        </section>
    <?php endif; ?>
<?php endwhile; ?>
<?php
get_footer();
