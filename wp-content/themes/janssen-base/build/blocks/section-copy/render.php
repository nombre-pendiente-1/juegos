<?php
/**
 * Render the Section Copy block.
 *
 * @package JanssenBase
 */

defined('ABSPATH') || exit;

$eyebrow = trim((string) ($attributes['eyebrow'] ?? ''));
$heading = trim((string) ($attributes['heading'] ?? ''));
$content = trim((string) ($attributes['content'] ?? ''));
?>
<section <?php echo get_block_wrapper_attributes(); ?>>
	<?php if ($eyebrow !== '') : ?>
		<p class="wp-block-janssen-base-section-copy__eyebrow"><?php echo wp_kses_post($eyebrow); ?></p>
	<?php endif; ?>

	<?php if ($heading !== '') : ?>
		<h2 class="wp-block-janssen-base-section-copy__heading"><?php echo wp_kses_post($heading); ?></h2>
	<?php endif; ?>

	<?php if ($content !== '') : ?>
		<p class="wp-block-janssen-base-section-copy__content"><?php echo wp_kses_post($content); ?></p>
	<?php endif; ?>
</section>
