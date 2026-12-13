<?php
/**
 * Block registration.
 *
 * @package JanssenBase
 */

declare(strict_types=1);

namespace Janssen\Base;

defined('ABSPATH') || exit;

/**
 * Register every built block from its metadata contract.
 */
function register_blocks(): void
{
    $metadata_files = glob(get_template_directory() . '/build/blocks/*/block.json') ?: [];

    foreach ($metadata_files as $metadata_file) {
        register_block_type(dirname($metadata_file));
    }
}
add_action('init', __NAMESPACE__ . '\\register_blocks');
