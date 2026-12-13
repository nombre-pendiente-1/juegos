<?php
/**
 * Render the Hero block.
 *
 * @package JanssenBase
 */

defined('ABSPATH') || exit;

$media_id = absint($attributes['mediaId'] ?? 0);
$media_url = (string) ($attributes['mediaUrl'] ?? '');
$media_alt = (string) ($attributes['mediaAlt'] ?? '');
$media_position = ($attributes['mediaPosition'] ?? 'right') === 'left' ? 'left' : 'right';
$eyebrow = trim((string) ($attributes['eyebrow'] ?? ''));
$heading = trim((string) ($attributes['heading'] ?? ''));
$heading_level = ($attributes['headingLevel'] ?? 1) === 2 ? 2 : 1;
$content = trim((string) ($attributes['content'] ?? ''));
$link_text = trim((string) ($attributes['linkText'] ?? ''));
$link_url = (string) ($attributes['linkUrl'] ?? '');
$wrapper_attributes = get_block_wrapper_attributes([
	'class' => 'is-media-' . $media_position,
]);
?>
<section <?php echo $wrapper_attributes; ?>>
	<div class="wp-block-janssen-base-hero__copy">
		<?php if ($eyebrow !== '') : ?>
			<p class="wp-block-janssen-base-hero__eyebrow"><?php echo wp_kses_post($eyebrow); ?></p>
		<?php endif; ?>

		<?php if ($heading !== '') : ?>
			<h<?php echo $heading_level; ?> class="wp-block-janssen-base-hero__heading"><?php echo wp_kses_post($heading); ?></h<?php echo $heading_level; ?>>
		<?php endif; ?>

		<?php if ($content !== '') : ?>
			<p class="wp-block-janssen-base-hero__content"><?php echo wp_kses_post($content); ?></p>
		<?php endif; ?>

		<?php if ($link_text !== '' && $link_url !== '') : ?>
			<a class="wp-block-janssen-base-hero__link wp-element-button" href="<?php echo esc_url($link_url); ?>"><?php echo esc_html($link_text); ?></a>
		<?php endif; ?>
	</div>

	<div class="wp-block-janssen-base-hero__media">
		<?php
		if ($media_id > 0) {
			$image_attributes = [
				'class' => 'wp-block-janssen-base-hero__image',
			];

			if ($media_alt !== '') {
				$image_attributes['alt'] = $media_alt;
			}

			echo wp_get_attachment_image($media_id, 'large', false, $image_attributes);
		} elseif ($media_url !== '') {
			?>
			<img class="wp-block-janssen-base-hero__image" src="<?php echo esc_url($media_url); ?>" alt="<?php echo esc_attr($media_alt); ?>">
			<?php
		}
		?>
	</div>
</section>
